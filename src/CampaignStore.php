<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

require_once __DIR__ . '/ZbsDevelopment.php';
require_once __DIR__ . '/ZbsCrm.php';
require_once __DIR__ . '/CampaignQueue.php';
require_once __DIR__ . '/Admin.php';
require_once __DIR__ . '/PersonalCrm.php';

/** Durable snapshots of a selected CRM audience. Creation never sends a message. */
final class CampaignStore
{
    public function __construct(private PDO $db)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function queue(): CampaignQueue { return new CampaignQueue($this->db); }

    public function database(): PDO { return $this->db; }

    public static function connect(array $database): self
    {
        foreach (['db_server', 'db_name', 'db_username', 'db_password'] as $key) {
            if (!isset($database[$key]) || !is_string($database[$key])) {
                throw new RuntimeException('Thiếu cấu hình database cho chiến dịch.');
            }
        }
        $host = $database['db_server'];
        $name = $database['db_name'];
        // Vtiger stores db_port as ':3306'; PDO needs the numeric port only.
        $portText = ltrim((string) ($database['db_port'] ?? '3306'), ':');
        $port = ctype_digit($portText) ? (int) $portText : 0;
        if (!preg_match('/^[a-zA-Z0-9_.:-]{1,255}$/D', $host)
            || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $name) || $port < 1 || $port > 65535) {
            throw new RuntimeException('Cấu hình database không hợp lệ.');
        }
        $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $database['db_username'], $database['db_password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return new self($pdo);
    }

    public function createDraft(string $name, string $templateId, array $filters, array $contacts,
        array $config, int $userId, ?string $requestId = null): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 150 || $userId <= 0) {
            throw new InvalidArgumentException('Tên chiến dịch hoặc người tạo không hợp lệ.');
        }
        $ids = array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $contacts);
        if (count($ids) !== count(array_unique($ids)) || in_array(0, $ids, true)) {
            throw new InvalidArgumentException('Danh sách Contact bị trùng hoặc không hợp lệ.');
        }
        $filterJson = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($filterJson) > 8192) throw new InvalidArgumentException('Bộ lọc quá dài.');
        if ($requestId !== null && !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            throw new InvalidArgumentException('Mã yêu cầu không hợp lệ.');
        }
        if ($requestId !== null) {
            $previous = $this->requestReplay($requestId, $userId, $name, $templateId, $filterJson, $ids);
            if ($previous !== null) return $previous;
        }
        $plan = ZbsCrm::dryRun($config, $contacts, $templateId);
        $id = $requestId ?? bin2hex(random_bytes(16));
        $now = gmdate('Y-m-d H:i:s') . '.000000';
        $this->db->beginTransaction();
        try {
            $this->statement('INSERT INTO cusc_am_campaign
                (id, created_by, name, channel, template_id, filter_json, status,
                 total_selected, total_ready, total_duplicate, total_ineligible, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $id, $userId, $name, 'ZBS_PHONE', $templateId, $filterJson, 'DRAFT',
                $plan['total'], $plan['counts']['READY'], $plan['counts']['SKIPPED_DUPLICATE'],
                $plan['counts']['NOT_ELIGIBLE'], $now, $now,
            ]);
            $insertRecipient = $this->db->prepare('INSERT INTO cusc_am_recipient
                (campaign_id, contact_id, contact_name, crm_status, phone_original, normalized_phone,
                 dedupe_key, template_data, status, reason, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insertEvent = $this->db->prepare('INSERT INTO cusc_am_event
                (campaign_id, recipient_id, contact_id, actor_user_id, event_type, detail_json, occurred_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($contacts as $index => $contact) {
                $item = $plan['items'][$index];
                $status = $item['status'];
                $phone = (string) ($contact['recipient_phone'] ?? '');
                $normalized = '';
                try {
                    if ($phone !== '') $normalized = ZbsDevelopment::normalizePhone($phone);
                } catch (InvalidArgumentException $ignored) {}
                $templateData = null;
                if ($status === 'READY') {
                    $prepared = ZbsCrm::prepare($config, [$contact], $templateId)[0];
                    $templateData = json_encode($prepared['template_data'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
                $reason = (string) ($item['reason'] ?? '');
                $insertRecipient->execute([$id, $item['id'], (string) ($contact['name'] ?? ''),
                    (string) ($contact['status'] ?? ''), $phone, $normalized,
                    $status === 'READY' ? hash('sha256', $normalized) : null,
                    $templateData, $status, $reason, $now]);
                $recipientId = (int) $this->db->lastInsertId();
                $insertEvent->execute([$id, $recipientId, $item['id'], $userId, 'AUDIENCE_SNAPSHOT',
                    json_encode(['status' => $status, 'reason' => $reason], JSON_THROW_ON_ERROR), $now]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            if ($requestId !== null && $error instanceof PDOException && $error->getCode() === '23000') {
                $previous = $this->requestReplay($id, $userId, $name, $templateId, $filterJson, $ids);
                if ($previous !== null) return $previous;
            }
            throw $error;
        }
        return ['id' => $id, 'status' => 'DRAFT', 'counts' => $plan['counts'],
            'total' => $plan['total'], 'sent' => false, 'request_reused' => false,
            'estimated_cost_vnd' => $plan['estimated_cost_vnd']];
    }

    public function createPersonalDraft(string $name, string $body, array $filters, array $contacts,
        int $userId, ?string $requestId = null, bool $allowStranger = false): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 150 || $userId <= 0) {
            throw new InvalidArgumentException('Tên chiến dịch hoặc người tạo không hợp lệ.');
        }
        $body = AdminDraft::body($body);
        if (!$contacts || count($contacts) > PersonalCrm::MAX_CAMPAIGN_BATCH) {
            throw new InvalidArgumentException('Chiến dịch Zalo cá nhân chỉ nhận từ 1 đến 100 Contact.');
        }
        $ids = array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $contacts);
        if (count($ids) !== count(array_unique($ids)) || in_array(0, $ids, true)) {
            throw new InvalidArgumentException('Danh sách Contact bị trùng hoặc không hợp lệ.');
        }
        $filterJson = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($filterJson) > 8192) throw new InvalidArgumentException('Bộ lọc quá dài.');
        if ($requestId !== null && !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            throw new InvalidArgumentException('Mã yêu cầu không hợp lệ.');
        }
        $templateId = 'personal_custom';
        if ($requestId !== null) {
            $previous = $this->requestReplay($requestId, $userId, $name, $templateId, $filterJson, $ids);
            if ($previous !== null) return $previous;
        }

        $seenPhones = [];
        $planItems = [];
        $counts = ['READY' => 0, 'SKIPPED_DUPLICATE' => 0, 'NOT_ELIGIBLE' => 0];

        foreach ($contacts as $contact) {
            $rawPhone = (string) ($contact['recipient_phone'] ?? $contact['mobile'] ?? $contact['phone'] ?? '');
            $personalized = str_replace('{{full_name}}', (string) ($contact['name'] ?? ''), $body);
            $normalized = '';
            try {
                if ($rawPhone !== '') {
                    $normalized = ZbsDevelopment::normalizePhone($rawPhone);
                }
            } catch (\InvalidArgumentException $e) {}

            if ($normalized === '') {
                $status = 'NOT_ELIGIBLE';
                $reason = 'INVALID_PHONE';
            } elseif (isset($seenPhones[$normalized])) {
                $status = 'SKIPPED_DUPLICATE';
                $reason = 'DUPLICATE_PHONE';
            } elseif (mb_strlen($personalized, 'UTF-8') > 2000) {
                $status = 'NOT_ELIGIBLE';
                $reason = 'INVALID_CONTENT';
            } else {
                $seenPhones[$normalized] = true;
                $status = 'READY';
                $reason = '';
            }

            $counts[$status]++;
            $planItems[] = [
                'id' => (int) $contact['id'],
                'name' => (string) ($contact['name'] ?? ''),
                'status' => (string) ($contact['status'] ?? ''),
                'raw_phone' => $rawPhone,
                'normalized' => $normalized,
                'plan_status' => $status,
                'reason' => $reason
            ];
        }

        $id = $requestId ?? bin2hex(random_bytes(16));
        $now = gmdate('Y-m-d H:i:s') . '.000000';
        $this->db->beginTransaction();
        try {
            $this->statement('INSERT INTO cusc_am_campaign
                (id, created_by, name, channel, template_id, filter_json, status,
                 total_selected, total_ready, total_duplicate, total_ineligible, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $id, $userId, $name, 'ZALO_PERSONAL', $templateId, $filterJson, 'DRAFT',
                count($contacts), $counts['READY'], $counts['SKIPPED_DUPLICATE'],
                $counts['NOT_ELIGIBLE'], $now, $now,
            ]);

            $insertRecipient = $this->db->prepare('INSERT INTO cusc_am_recipient
                (campaign_id, contact_id, contact_name, crm_status, phone_original, normalized_phone,
                 dedupe_key, template_data, status, reason, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insertEvent = $this->db->prepare('INSERT INTO cusc_am_event
                (campaign_id, recipient_id, contact_id, actor_user_id, event_type, detail_json, occurred_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)');

            foreach ($planItems as $item) {
                $status = $item['plan_status'];
                $personalized = str_replace('{{full_name}}', $item['name'], $body);
                $templateData = $status === 'READY' ? json_encode([
                    'body' => $personalized,
                    'allow_stranger' => $allowStranger
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;

                $insertRecipient->execute([
                    $id, $item['id'], $item['name'], $item['status'],
                    $item['raw_phone'], $item['normalized'],
                    $status === 'READY' ? hash('sha256', $item['normalized']) : null,
                    $templateData, $status, $item['reason'], $now
                ]);
                $recipientId = (int) $this->db->lastInsertId();
                $insertEvent->execute([
                    $id, $recipientId, $item['id'], $userId, 'AUDIENCE_SNAPSHOT',
                    json_encode(['status' => $status, 'reason' => $item['reason']], JSON_THROW_ON_ERROR), $now
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            if ($requestId !== null && $error instanceof PDOException && $error->getCode() === '23000') {
                $previous = $this->requestReplay($id, $userId, $name, $templateId, $filterJson, $ids);
                if ($previous !== null) return $previous;
            }
            throw $error;
        }

        return [
            'id' => $id,
            'status' => 'DRAFT',
            'channel' => 'ZALO_PERSONAL',
            'counts' => $counts,
            'total' => count($contacts),
            'sent' => false,
            'request_reused' => false
        ];
    }

    private function requestReplay(string $id, int $userId, string $name, string $templateId,
        string $filterJson, array $ids): ?array
    {
        $row = $this->statement('SELECT created_by, name, template_id, filter_json, status,
            total_selected, total_ready, total_duplicate, total_ineligible
            FROM cusc_am_campaign WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $savedIds = $this->statement('SELECT contact_id FROM cusc_am_recipient WHERE campaign_id = ? ORDER BY id',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        if ((int) $row['created_by'] !== $userId || $row['name'] !== $name || $row['template_id'] !== $templateId
            || $row['filter_json'] !== $filterJson || array_map('intval', $savedIds) !== $ids) {
            throw new InvalidArgumentException('Mã yêu cầu đã được dùng cho một chiến dịch khác.');
        }
        return ['id' => $id, 'status' => $row['status'],
            'counts' => ['READY' => (int) $row['total_ready'],
                'SKIPPED_DUPLICATE' => (int) $row['total_duplicate'],
                'NOT_ELIGIBLE' => (int) $row['total_ineligible']],
            'total' => (int) $row['total_selected'], 'sent' => false, 'request_reused' => true];
    }

    public function recent(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->query('SELECT id, created_by, name, channel, template_id, status,
            total_selected, total_ready, total_duplicate, total_ineligible, created_at
            FROM cusc_am_campaign ORDER BY created_at DESC, id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function nextQueued(): ?string
    {
        $id = $this->db->query("SELECT c.id FROM cusc_am_campaign c WHERE c.status = 'QUEUED'
            AND EXISTS (SELECT 1 FROM cusc_am_recipient r
                WHERE r.campaign_id = c.id AND r.status = 'PENDING')
            ORDER BY c.created_at, c.id LIMIT 1")->fetchColumn();
        return is_string($id) ? $id : null;
    }

    public function deliveryCandidates(string $id, int $limit = 8): array
    {
        self::campaignId($id);
        $limit = max(1, min(8, $limit));
        return $this->statement("SELECT r.id AS recipient_id, r.contact_id, r.normalized_phone,
            r.message_id, c.template_id FROM cusc_am_recipient r
            JOIN cusc_am_campaign c ON c.id = r.campaign_id
            WHERE r.campaign_id = ? AND r.status IN ('API_ACCEPTED', 'PENDING_DELIVERY')
                AND r.message_id IS NOT NULL
            ORDER BY r.id LIMIT {$limit}", [$id])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function detail(string $id): array
    {
        self::campaignId($id);
        $campaign = $this->statement('SELECT id, created_by, name, channel, template_id, filter_json,
            status, total_selected, total_ready, total_duplicate, total_ineligible, created_at, updated_at
            FROM cusc_am_campaign WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$campaign) throw new InvalidArgumentException('Không tìm thấy chiến dịch.');
        $campaign['filters'] = json_decode($campaign['filter_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($campaign['filter_json']);
        $campaign['recipients'] = $this->statement('SELECT id, contact_id, contact_name, crm_status,
            phone_original, normalized_phone, status, reason, message_id, error_code, requested_at, responded_at
            FROM cusc_am_recipient WHERE campaign_id = ? ORDER BY id', [$id])->fetchAll(PDO::FETCH_ASSOC);
        return $campaign;
    }

    /** Latest queued or completed personal-Zalo campaign result for each Contact. */
    public function latestPersonalStatuses(array $contactIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $contactIds)));
        if (!$ids || count($ids) > 25 || array_filter($ids, static fn(int $id): bool => $id <= 0)) {
            throw new InvalidArgumentException('Danh sách Contact cần tra trạng thái không hợp lệ.');
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->statement("SELECT r.contact_id, r.status, r.error_code, r.message_id, r.responded_at
            FROM cusc_am_recipient r
            JOIN (
                SELECT r2.contact_id, MAX(r2.id) AS latest_id
                FROM cusc_am_recipient r2
                JOIN cusc_am_campaign c2 ON c2.id = r2.campaign_id
                WHERE c2.channel = 'ZALO_PERSONAL' AND r2.contact_id IN ({$marks})
                GROUP BY r2.contact_id
            ) latest ON latest.latest_id = r.id", $ids)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn(array $row): array => [
            'contact_id' => (int) $row['contact_id'],
            'status' => (string) $row['status'],
            'error_code' => $row['error_code'] === null ? null : (string) $row['error_code'],
            'message_id' => $row['message_id'] === null ? null : (string) $row['message_id'],
            'responded_at' => $row['responded_at']
        ], $rows);
    }

    public function contactEvents(int $contactId, int $limit = 50): array
    {
        if ($contactId <= 0) throw new InvalidArgumentException('Contact ID không hợp lệ.');
        $limit = max(1, min(100, $limit));
        return $this->statement('SELECT e.campaign_id, c.name AS campaign_name, c.channel, c.template_id,
            e.actor_user_id, e.event_type, e.detail_json, e.occurred_at
            FROM cusc_am_event e JOIN cusc_am_campaign c ON c.id = e.campaign_id
            WHERE e.contact_id = ? ORDER BY e.occurred_at DESC, e.id DESC LIMIT ' . $limit,
            [$contactId])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function csv(string $id): string
    {
        $campaign = $this->detail($id);
        $handle = fopen('php://temp', 'w+');
        if ($handle === false) throw new RuntimeException('Không tạo được CSV.');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Contact ID', 'Họ tên', 'Số điện thoại', 'Trạng thái CRM',
            'Kênh gửi', 'Template', 'Thời gian gửi (UTC)', 'Kết quả', 'Mã lỗi', 'Chi tiết']);
        foreach ($campaign['recipients'] as $row) {
            fputcsv($handle, array_map([self::class, 'csvSafe'], [
                $row['contact_id'], $row['contact_name'], $row['normalized_phone'] ?: $row['phone_original'],
                $row['crm_status'], $campaign['channel'], $campaign['template_id'],
                $row['requested_at'] ?? '', $row['status'], $row['error_code'] ?? '', $row['reason'],
            ]));
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        if ($csv === false) throw new RuntimeException('Không đọc được CSV.');
        return $csv;
    }

    private static function csvSafe(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^\s*[=+@\-]/u', $text) ? "'" . $text : $text;
    }

    private static function campaignId(string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new InvalidArgumentException('Mã chiến dịch không hợp lệ.');
    }

    private function statement(string $sql, array $values): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
