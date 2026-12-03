<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

/** Read-only Contact changes and historical campaign events for one authorized Contact. */
final class ContactTimeline
{
    private DateTimeZone $crmTimezone;

    public function __construct(private object $db, ?string $crmTimezone = null)
    {
        $this->crmTimezone = new DateTimeZone($crmTimezone ?? date_default_timezone_get());
    }

    public function crmEvents(int $contactId, int $limit = 50): array
    {
        if ($contactId < 1) throw new InvalidArgumentException('Contact ID không hợp lệ.');
        $limit = max(1, min(100, $limit));
        $result = $this->db->pquery('SELECT b.id, b.status, b.whodid, b.changedon,
            u.first_name, u.last_name FROM vtiger_modtracker_basic b
            LEFT JOIN vtiger_users u ON u.id = b.whodid
            WHERE b.crmid = ? AND b.module = ?
            ORDER BY b.changedon DESC, b.id DESC LIMIT ' . $limit, [$contactId, 'Contacts']);
        if (!$result) throw new RuntimeException('Không thể tải lịch sử chỉnh sửa Contact.');
        $basics = [];
        while ($row = $this->db->fetchByAssoc($result, -1, false)) {
            $basics[(int) $row['id']] = $row;
        }
        if (!$basics) return [];
        $ids = array_keys($basics);
        $detail = $this->db->pquery('SELECT id, fieldname, prevalue, postvalue
            FROM vtiger_modtracker_detail WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
            AND fieldname IN (?, ?)', [...$ids, 'cf_2050', 'cf_2052']);
        if (!$detail) throw new RuntimeException('Không thể tải thay đổi trạng thái Contact.');
        $changes = [];
        while ($row = $this->db->fetchByAssoc($detail, -1, false)) {
            $changes[(int) $row['id']][(string) $row['fieldname']] = $row;
        }
        $events = [];
        foreach ($basics as $id => $row) {
            $status = (string) ($row['status'] ?? '');
            $statusChange = $changes[$id]['cf_2050'] ?? null;
            $detailChange = $changes[$id]['cf_2052'] ?? null;
            $summary = match ($status) {
                '2' => 'Tạo Contact',
                '1' => 'Xóa Contact',
                '3' => 'Khôi phục Contact',
                '4' => 'Liên kết Contact với bản ghi khác',
                '5' => 'Bỏ liên kết Contact với bản ghi khác',
                default => 'Cập nhật thông tin Contact',
            };
            if ($status === '0' && $statusChange) {
                $before = self::short((string) ($statusChange['prevalue'] ?? ''));
                $after = self::short((string) ($statusChange['postvalue'] ?? ''));
                $summary = 'Đổi trạng thái: ' . ($before ?: 'Chưa có') . ' → ' . ($after ?: 'Chưa có');
            } elseif ($status === '0' && $detailChange) {
                $after = self::short((string) ($detailChange['postvalue'] ?? ''));
                $summary = 'Cập nhật trạng thái chi tiết' . ($after !== '' ? ': ' . $after : '');
            }
            $actor = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
            $changedOn = (string) ($row['changedon'] ?? '');
            if ($changedOn === '') continue;
            $utc = (new DateTimeImmutable($changedOn, $this->crmTimezone))
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $events[] = ['source' => 'crm', 'event_type' => 'CRM_CHANGE',
                'summary' => $summary, 'actor' => $actor ?: 'Người dùng #' . (int) ($row['whodid'] ?? 0),
                'occurred_at' => $utc, 'time_zone' => 'UTC'];
        }
        return $events;
    }

    public static function campaignEvents(array $rows): array
    {
        $events = [];
        foreach ($rows as $row) {
            $detail = json_decode((string) ($row['detail_json'] ?? '{}'), true);
            $detail = is_array($detail) ? $detail : [];
            // The recipient row is mutable; only the event detail is historical evidence.
            $status = (string) ($detail['status'] ?? '');
            $eventType = (string) ($row['event_type'] ?? '');
            $summary = match ($status) {
                'READY' => 'Chốt vào chiến dịch nháp, chưa gửi',
                'SKIPPED_DUPLICATE' => 'Bỏ qua do trùng số',
                'NOT_ELIGIBLE' => 'Không đủ điều kiện gửi',
                'PENDING' => 'Chờ gửi',
                'PROCESSING' => 'Đang xử lý gửi',
                'API_ACCEPTED' => 'API Zalo tiếp nhận, chưa xác nhận giao tin',
                'PENDING_DELIVERY' => 'Chờ xác nhận giao tin',
                'DELIVERED' => 'Đã xác nhận giao tin',
                'API_REJECTED', 'MOCK_FAILED' => 'Gửi thất bại',
                'MOCK_ACCEPTED' => 'Mock tiếp nhận, chưa gửi thật',
                'UNKNOWN_OUTCOME' => 'Kết quả chưa xác định, cần đối soát',
                'CANCELLED' => 'Đã hủy trước khi gửi',
                'SKIPPED_CONFIGURATION' => 'Bỏ qua do cấu hình local',
                'MESSAGE_NOT_FOUND' => 'Không tìm thấy tin khi đối soát',
                default => $eventType,
            };
            $reason = self::short((string) ($detail['reason'] ?? ''));
            $errorCode = self::short((string) ($detail['error_code'] ?? ''));
            $events[] = ['source' => 'zalo', 'event_type' => $eventType,
                'summary' => $summary, 'status' => $status,
                'campaign_id' => (string) ($row['campaign_id'] ?? ''),
                'campaign_name' => (string) ($row['campaign_name'] ?? ''),
                'channel' => (string) ($row['channel'] ?? ''),
                'template_id' => (string) ($row['template_id'] ?? ''),
                'actor' => empty($row['actor_user_id']) ? 'Hệ thống' : 'Người dùng #' . (int) $row['actor_user_id'],
                'reason' => $reason, 'error_code' => $errorCode,
                'occurred_at' => (string) ($row['occurred_at'] ?? ''),
                'time_zone' => 'UTC'];
        }
        return $events;
    }

    public static function combine(array $crmEvents, array $campaignEvents, int $limit = 100): array
    {
        $events = array_merge($crmEvents, $campaignEvents);
        usort($events, static fn(array $a, array $b): int => strcmp($b['occurred_at'], $a['occurred_at']));
        return array_slice($events, 0, max(1, min(200, $limit)));
    }

    private static function short(string $text): string
    {
        return mb_substr(trim($text), 0, 200, 'UTF-8');
    }
}
