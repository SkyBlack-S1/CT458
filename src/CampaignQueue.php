<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Transactional queue state only. No provider transport exists in this class. */
final class CampaignQueue
{
    public function __construct(private PDO $db)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function enqueue(string $campaignId, int $userId): void
    {
        self::id($campaignId);
        if ($userId <= 0) throw new InvalidArgumentException('Người thực hiện không hợp lệ.');
        $this->db->beginTransaction();
        try {
            $campaign = $this->query('SELECT status, total_ready FROM cusc_am_campaign WHERE id = ? FOR UPDATE',
                [$campaignId])->fetch(PDO::FETCH_ASSOC);
            if (!$campaign || $campaign['status'] !== 'DRAFT' || (int) $campaign['total_ready'] < 1) {
                throw new InvalidArgumentException('Chiến dịch không phải bản nháp có người nhận hợp lệ.');
            }
            $now = self::now();
            $this->query("UPDATE cusc_am_recipient SET status = 'PENDING' WHERE campaign_id = ? AND status = 'READY'", [$campaignId]);
            $this->query("UPDATE cusc_am_campaign SET status = 'QUEUED', updated_at = ? WHERE id = ?", [$now, $campaignId]);
            $this->event($campaignId, null, null, $userId, 'CAMPAIGN_QUEUED', ['status' => 'QUEUED'], $now);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function pause(string $campaignId, int $userId): void
    {
        $this->changeCampaign($campaignId, $userId, 'QUEUED', 'PAUSED', 'CAMPAIGN_PAUSED');
    }

    public function resume(string $campaignId, int $userId): void
    {
        $this->changeCampaign($campaignId, $userId, 'PAUSED', 'QUEUED', 'CAMPAIGN_RESUMED');
    }

    public function cancelPending(string $campaignId, int $userId): void
    {
        self::id($campaignId);
        if ($userId <= 0) throw new InvalidArgumentException('Người thực hiện không hợp lệ.');
        $this->db->beginTransaction();
        try {
            $current = $this->query('SELECT status FROM cusc_am_campaign WHERE id = ? FOR UPDATE',
                [$campaignId])->fetchColumn();
            if (!in_array($current, ['QUEUED', 'PAUSED'], true)) {
                throw new InvalidArgumentException('Chiến dịch không thể hủy ở trạng thái hiện tại.');
            }
            $now = self::now();
            $pending = $this->query("SELECT id, contact_id FROM cusc_am_recipient
                WHERE campaign_id = ? AND status = 'PENDING' FOR UPDATE", [$campaignId])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pending as $job) {
                $this->query("UPDATE cusc_am_recipient SET status = 'CANCELLED', responded_at = ? WHERE id = ?",
                    [$now, $job['id']]);
                $this->event($campaignId, (int) $job['id'], (int) $job['contact_id'], $userId,
                    'JOB_CANCELLED', ['status' => 'CANCELLED'], $now);
            }
            $processing = (int) $this->query("SELECT COUNT(*) FROM cusc_am_recipient
                WHERE campaign_id = ? AND status = 'PROCESSING'", [$campaignId])->fetchColumn();
            $status = $processing ? 'CANCELLING' : 'CANCELLED';
            $this->query('UPDATE cusc_am_campaign SET status = ?, updated_at = ? WHERE id = ?',
                [$status, $now, $campaignId]);
            $this->event($campaignId, null, null, $userId, 'CAMPAIGN_CANCEL_REQUESTED',
                ['status' => $status, 'cancelled_pending' => count($pending)], $now);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function changeCampaign(string $campaignId, int $userId, string $from, string $to,
        string $eventType): void
    {
        self::id($campaignId);
        if ($userId <= 0) throw new InvalidArgumentException('Người thực hiện không hợp lệ.');
        $this->db->beginTransaction();
        try {
            $current = $this->query('SELECT status FROM cusc_am_campaign WHERE id = ? FOR UPDATE',
                [$campaignId])->fetchColumn();
            if ($current !== $from) throw new InvalidArgumentException('Trạng thái chiến dịch đã thay đổi.');
            $now = self::now();
            $this->query('UPDATE cusc_am_campaign SET status = ?, updated_at = ? WHERE id = ?',
                [$to, $now, $campaignId]);
            $this->event($campaignId, null, null, $userId, $eventType, ['status' => $to], $now);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    /** Atomic claim. A worker crash leaves PROCESSING for explicit reconciliation. */
    public function claim(string $campaignId): ?array
    {
        self::id($campaignId);
        $this->db->beginTransaction();
        try {
            $campaign = $this->query('SELECT status, template_id FROM cusc_am_campaign WHERE id = ? FOR UPDATE',
                [$campaignId])->fetch(PDO::FETCH_ASSOC);
            if (!$campaign || $campaign['status'] !== 'QUEUED') {
                throw new InvalidArgumentException('Chiến dịch chưa ở trạng thái chờ xử lý.');
            }
            $job = $this->query("SELECT id, contact_id, contact_name, normalized_phone, template_data
                FROM cusc_am_recipient WHERE campaign_id = ? AND status = 'PENDING'
                ORDER BY id LIMIT 1 FOR UPDATE", [$campaignId])->fetch(PDO::FETCH_ASSOC);
            if (!$job) { $this->db->commit(); return null; }
            $tracking = bin2hex(random_bytes(16));
            $now = self::now();
            $this->query("UPDATE cusc_am_recipient SET status = 'PROCESSING', tracking_id = ?, requested_at = ?
                WHERE id = ? AND status = 'PENDING'", [$tracking, $now, $job['id']]);
            $this->event($campaignId, (int) $job['id'], (int) $job['contact_id'], null,
                'JOB_CLAIMED', ['status' => 'PROCESSING'], $now);
            $this->db->commit();
            return ['recipient_id' => (int) $job['id'], 'campaign_id' => $campaignId,
                'contact_id' => (int) $job['contact_id'], 'contact_name' => $job['contact_name'],
                'normalized_phone' => $job['normalized_phone'], 'template_data' => json_decode($job['template_data'], true),
                'template_id' => $campaign['template_id'], 'tracking_id' => $tracking];
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    /** Records the result supplied by a separate provider adapter. */
    public function complete(int $recipientId, string $trackingId, array $result): void
    {
        $status = $result['status'] ?? null;
        if ($recipientId <= 0 || !is_string($status)
            || !in_array($status, ['MOCK_ACCEPTED', 'MOCK_FAILED', 'API_ACCEPTED', 'API_REJECTED',
                'DELIVERED', 'UNKNOWN_OUTCOME', 'SKIPPED_DUPLICATE', 'SKIPPED_CONFIGURATION'], true)
            || !preg_match('/^[a-f0-9]{32}$/D', $trackingId)) {
            throw new InvalidArgumentException('Kết quả job không hợp lệ.');
        }
        $messageId = $result['message_id'] ?? null;
        $errorCode = $result['error_code'] ?? null;
        if ($messageId !== null && (!is_string($messageId) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $messageId))) {
            throw new InvalidArgumentException('Message ID không hợp lệ.');
        }
        if ($errorCode !== null && (!is_string($errorCode) || !preg_match('/^-?[A-Za-z0-9_]{1,28}$/D', $errorCode))) {
            throw new InvalidArgumentException('Mã lỗi không hợp lệ.');
        }
        $this->db->beginTransaction();
        try {
            $campaignId = $this->query('SELECT campaign_id FROM cusc_am_recipient WHERE id = ?',
                [$recipientId])->fetchColumn();
            if (!is_string($campaignId)) throw new InvalidArgumentException('Không tìm thấy job.');
            $this->query('SELECT id FROM cusc_am_campaign WHERE id = ? FOR UPDATE', [$campaignId])->fetchColumn();
            $row = $this->query('SELECT campaign_id, contact_id, status, tracking_id FROM cusc_am_recipient
                WHERE id = ? FOR UPDATE', [$recipientId])->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['status'] !== 'PROCESSING' || !hash_equals((string) $row['tracking_id'], $trackingId)) {
                throw new InvalidArgumentException('Job đã được xử lý hoặc tracking ID không khớp.');
            }
            $now = self::now();
            $this->query('UPDATE cusc_am_recipient SET status = ?, message_id = ?, error_code = ?, responded_at = ?
                WHERE id = ?', [$status, $messageId, $errorCode, $now, $recipientId]);
            $this->event($row['campaign_id'], $recipientId, (int) $row['contact_id'], null,
                'JOB_RESULT', ['status' => $status, 'error_code' => $errorCode], $now);
            $this->finishIfIdle($row['campaign_id'], $now);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function recordDelivery(int $recipientId, string $messageId, string $status): void
    {
        if ($recipientId <= 0 || !in_array($status, ['PENDING_DELIVERY', 'DELIVERED', 'MESSAGE_NOT_FOUND'], true)
            || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $messageId)) {
            throw new InvalidArgumentException('Kết quả tra cứu giao tin không hợp lệ.');
        }
        $this->db->beginTransaction();
        try {
            $campaignId = $this->query('SELECT campaign_id FROM cusc_am_recipient WHERE id = ?',
                [$recipientId])->fetchColumn();
            if (!is_string($campaignId)) throw new InvalidArgumentException('Không tìm thấy job.');
            $this->query('SELECT id FROM cusc_am_campaign WHERE id = ? FOR UPDATE', [$campaignId])->fetchColumn();
            $row = $this->query('SELECT contact_id, status, message_id FROM cusc_am_recipient
                WHERE id = ? FOR UPDATE', [$recipientId])->fetch(PDO::FETCH_ASSOC);
            if (!$row || !in_array($row['status'], ['API_ACCEPTED', 'PENDING_DELIVERY'], true)
                || !hash_equals((string) $row['message_id'], $messageId)) {
                throw new InvalidArgumentException('Trạng thái hoặc message ID đã thay đổi.');
            }
            if ($row['status'] !== $status) {
                $now = self::now();
                $this->query('UPDATE cusc_am_recipient SET status = ? WHERE id = ?', [$status, $recipientId]);
                $this->event($campaignId, $recipientId, (int) $row['contact_id'], null,
                    'DELIVERY_STATUS', ['status' => $status], $now);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    /** Mark abandoned claims as unknown; never place them back in PENDING automatically. */
    public function recoverStale(string $campaignId, int $olderThanSeconds): int
    {
        self::id($campaignId);
        if ($olderThanSeconds < 1 || $olderThanSeconds > 86400) {
            throw new InvalidArgumentException('Thời gian đối soát không hợp lệ.');
        }
        $threshold = gmdate('Y-m-d H:i:s', time() - $olderThanSeconds) . '.000000';
        $this->db->beginTransaction();
        try {
            $campaign = $this->query('SELECT status FROM cusc_am_campaign WHERE id = ? FOR UPDATE',
                [$campaignId])->fetch(PDO::FETCH_ASSOC);
            if (!$campaign || !in_array($campaign['status'], ['QUEUED', 'PAUSED', 'CANCELLING'], true)) {
                throw new InvalidArgumentException('Chiến dịch chưa ở trạng thái chờ xử lý.');
            }
            $rows = $this->query("SELECT id, contact_id FROM cusc_am_recipient
                WHERE campaign_id = ? AND status = 'PROCESSING' AND requested_at < ? FOR UPDATE",
                [$campaignId, $threshold])->fetchAll(PDO::FETCH_ASSOC);
            $now = self::now();
            foreach ($rows as $row) {
                $this->query("UPDATE cusc_am_recipient SET status = 'UNKNOWN_OUTCOME', responded_at = ? WHERE id = ?",
                    [$now, $row['id']]);
                $this->event($campaignId, (int) $row['id'], (int) $row['contact_id'], null,
                    'JOB_RECOVERY_UNKNOWN', ['status' => 'UNKNOWN_OUTCOME'], $now);
            }
            $this->finishIfIdle($campaignId, $now);
            $this->db->commit();
            return count($rows);
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function finishIfIdle(string $campaignId, string $now): void
    {
        $counts = $this->query("SELECT status, COUNT(*) AS n FROM cusc_am_recipient
            WHERE campaign_id = ? GROUP BY status", [$campaignId])->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($counts['PENDING'] ?? 0) || ($counts['PROCESSING'] ?? 0)) return;
        $campaignStatus = $this->query('SELECT status FROM cusc_am_campaign WHERE id = ?',
            [$campaignId])->fetchColumn();
        $status = $campaignStatus === 'CANCELLING' ? 'CANCELLED'
            : (($counts['UNKNOWN_OUTCOME'] ?? 0) ? 'NEEDS_RECONCILIATION' : 'PROCESSED');
        $this->query('UPDATE cusc_am_campaign SET status = ?, updated_at = ? WHERE id = ?',
            [$status, $now, $campaignId]);
        $this->event($campaignId, null, null, null, 'CAMPAIGN_PROCESSING_ENDED', ['status' => $status], $now);
    }

    private function event(string $campaignId, ?int $recipientId, ?int $contactId, ?int $userId,
        string $type, array $detail, string $now): void
    {
        $this->query('INSERT INTO cusc_am_event
            (campaign_id, recipient_id, contact_id, actor_user_id, event_type, detail_json, occurred_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$campaignId, $recipientId, $contactId, $userId, $type,
                json_encode($detail, JSON_THROW_ON_ERROR), $now]);
    }

    private static function now(): string { return gmdate('Y-m-d H:i:s') . '.000000'; }

    private static function id(string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new InvalidArgumentException('Mã chiến dịch không hợp lệ.');
    }

    private function query(string $sql, array $values): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
