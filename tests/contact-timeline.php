<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/ContactTimeline.php';

final class TimelineFakeDb
{
    private array $rows = [];
    private int $cursor = 0;
    public array $queries = [];

    public function pquery(string $sql, array $params): bool
    {
        $this->queries[] = [$sql, $params];
        $this->cursor = 0;
        $this->rows = str_contains($sql, 'vtiger_modtracker_basic')
            ? [['id' => 7, 'status' => '0', 'whodid' => 4, 'first_name' => 'Nhân viên',
                'last_name' => 'A', 'changedon' => '2026-10-28 09:00:00'],
                ['id' => 6, 'status' => '2', 'whodid' => 4, 'first_name' => 'Nhân viên',
                    'last_name' => 'A', 'changedon' => '2026-10-27 08:00:00']]
            : [['id' => 7, 'fieldname' => 'cf_2050', 'prevalue' => 'Quan tâm', 'postvalue' => 'Theo dõi'],
                ['id' => 7, 'fieldname' => 'cf_2052', 'prevalue' => '', 'postvalue' => 'Đã tư vấn']];
        return true;
    }

    public function fetchByAssoc(&$result, int $row = -1, bool $encode = true): array|false
    {
        return $this->rows[$this->cursor++] ?? false;
    }
}

$db = new TimelineFakeDb();
$timeline = new \Cusc\AutoMessage\ContactTimeline($db, 'Asia/Ho_Chi_Minh');
$crm = $timeline->crmEvents(12);
if (count($crm) !== 2 || $crm[0]['summary'] !== 'Đổi trạng thái: Quan tâm → Theo dõi'
    || $crm[0]['actor'] !== 'Nhân viên A' || $crm[1]['summary'] !== 'Tạo Contact'
    || $crm[0]['occurred_at'] !== '2026-10-28 02:00:00'
    || $db->queries[0][1] !== [12, 'Contacts']
    || $db->queries[1][1] !== [7, 6, 'cf_2050', 'cf_2052']) {
    throw new RuntimeException('CRM timeline did not preserve tracked changes');
}
$campaign = \Cusc\AutoMessage\ContactTimeline::campaignEvents([
    ['campaign_id' => 'TEST', 'campaign_name' => 'Chiến dịch thử', 'channel' => 'ZBS_PHONE',
        'template_id' => 'TEST_TEMPLATE', 'actor_user_id' => 4, 'event_type' => 'AUDIENCE_SNAPSHOT',
        'detail_json' => '{"status":"READY"}', 'recipient_status' => 'DELIVERED',
        'occurred_at' => '2026-10-28 08:00:00'],
    ['campaign_id' => 'TEST', 'campaign_name' => 'Chiến dịch thử', 'channel' => 'ZBS_PHONE',
        'template_id' => 'TEST_TEMPLATE', 'actor_user_id' => null, 'event_type' => 'DELIVERY_STATUS',
        'detail_json' => '{"status":"DELIVERED"}', 'recipient_status' => 'DELIVERED',
        'occurred_at' => '2026-10-28 10:00:00'],
]);
if ($campaign[0]['summary'] !== 'Chốt vào chiến dịch nháp, chưa gửi'
    || $campaign[0]['status'] !== 'READY'
    || $campaign[1]['summary'] !== 'Đã xác nhận giao tin') {
    throw new RuntimeException('Campaign history was overwritten by current recipient status');
}
$combined = \Cusc\AutoMessage\ContactTimeline::combine($crm, $campaign);
if (count($combined) !== 4 || $combined[0]['summary'] !== 'Đã xác nhận giao tin'
    || $combined[1]['summary'] !== 'Chốt vào chiến dịch nháp, chưa gửi'
    || $combined[2]['summary'] !== 'Đổi trạng thái: Quan tâm → Theo dõi') {
    throw new RuntimeException('Timeline order incorrect');
}
echo "PASS: historical CRM and campaign events combined without using mutable recipient status.\n";
