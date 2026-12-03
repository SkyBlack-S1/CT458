<?php
declare(strict_types=1);

// Isolated database only. No CRM tables, account or provider connection.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--mysql-test') {
    fwrite(STDERR, "Usage: php automessage/tests/campaign-store.php --mysql-test\n"); exit(1);
}
require_once __DIR__ . '/../src/CampaignStore.php';
require_once __DIR__ . '/../src/CampaignQueue.php';
require_once __DIR__ . '/../src/CampaignZbsWorker.php';
require_once __DIR__ . '/../src/CampaignStatusWorker.php';

use Cusc\AutoMessage\CampaignStore;
use Cusc\AutoMessage\CampaignQueue;
use Cusc\AutoMessage\CampaignZbsWorker;
use Cusc\AutoMessage\CampaignStatusWorker;

$db = new PDO('mysql:host=127.0.0.1;port=3306;dbname=cusc_automessage_test;charset=utf8mb4',
    'root', getenv('AUTOMSG_TEST_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("SET time_zone = '+00:00'");
$store = new CampaignStore($db);
$created = [];
$stateFile = sys_get_temp_dir() . '/am-campaign-worker-' . bin2hex(random_bytes(8)) . '.json';
function assertCampaign(bool $condition, string $description): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    echo 'PASS: ' . $description . PHP_EOL;
}
try {
    $config = ['enabled' => true, 'oa_id' => 'TEST_OA', 'app_id' => 'TEST_APP',
        'access_token' => str_repeat('T', 32), 'allowed_contact_ids' => [12, 13, 14, 15],
        'templates' => [['id' => 'TEST_TEMPLATE', 'label' => 'Mẫu thử', 'approved_for_phone' => true,
            'name_parameter' => 'student_name', 'name_max_chars' => 80]]];
    $contacts = [
        ['id' => 12, 'name' => 'Nguyễn A', 'recipient_phone' => '0900 000 001', 'status' => 'Quan tâm'],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '+84900000001', 'status' => 'Theo dõi'],
        ['id' => 14, 'name' => 'Số sai', 'recipient_phone' => 'TEST_INVALID', 'status' => 'Chờ liên hệ'],
        ['id' => 15, 'name' => '=HYPERLINK("bad")', 'recipient_phone' => '0900000002', 'status' => 'Quan tâm'],
    ];
    $draft = $store->createDraft('Chiến dịch thử', 'TEST_TEMPLATE', ['statuses' => ['Quan tâm', 'Theo dõi']],
        $contacts, $config, 1, str_repeat('a', 32));
    $created[] = $draft['id'];
    assertCampaign($draft['counts'] === ['READY' => 2, 'SKIPPED_DUPLICATE' => 1, 'NOT_ELIGIBLE' => 1]
        && $draft['sent'] === false, 'durable draft counts without sending');
    $repeated = $store->createDraft('Chiến dịch thử', 'TEST_TEMPLATE', ['statuses' => ['Quan tâm', 'Theo dõi']],
        $contacts, $config, 1, str_repeat('a', 32));
    assertCampaign($repeated['id'] === $draft['id'] && $repeated['request_reused'] === true,
        'retry with same request key returns the existing draft');
    $disabledConfig = $config; $disabledConfig['enabled'] = false;
    assertCampaign($store->createDraft('Chiến dịch thử', 'TEST_TEMPLATE', ['statuses' => ['Quan tâm', 'Theo dõi']],
        $contacts, $disabledConfig, 1, str_repeat('a', 32))['request_reused'] === true,
        'retry recovers an already saved draft even if provider config changed');
    $changedKeyBlocked = false;
    try {
        $store->createDraft('Tên khác', 'TEST_TEMPLATE', ['statuses' => ['Quan tâm', 'Theo dõi']],
            $contacts, $config, 1, str_repeat('a', 32));
    } catch (InvalidArgumentException $expected) { $changedKeyBlocked = true; }
    assertCampaign($changedKeyBlocked, 'same request key cannot be reused for different campaign data');
    $detail = $store->detail($draft['id']);
    assertCampaign(count($detail['recipients']) === 4 && $detail['recipients'][1]['reason'] === 'SAME_NORMALIZED_PHONE',
        'all chosen Contacts retained, including duplicate and invalid number');
    assertCampaign($detail['recipients'][2]['reason'] === 'INVALID_PHONE', 'invalid phone reason saved for report');
    assertCampaign($detail['recipients'][0]['normalized_phone'] === '84900000001'
        && $detail['recipients'][0]['crm_status'] === 'Quan tâm', 'phone and CRM status snapshotted');
    assertCampaign(count($store->contactEvents(13)) >= 1, 'Contact history links to campaign snapshot');
    $csv = $store->csv($draft['id']);
    assertCampaign(str_contains($csv, 'SKIPPED_DUPLICATE') && str_contains($csv, 'NOT_ELIGIBLE')
        && str_contains($csv, "'=HYPERLINK"), 'CSV includes skipped rows and neutralizes formulas');
    $latest = $store->recent();
    assertCampaign($latest && $latest[0]['id'] === $draft['id'], 'draft appears in history');
    $before = (int) $db->query('SELECT COUNT(*) FROM cusc_am_campaign')->fetchColumn();
    try {
        $store->createDraft('', 'TEST_TEMPLATE', [], $contacts, $config, 1);
        throw new RuntimeException('Empty name accepted');
    } catch (InvalidArgumentException $expected) {}
    assertCampaign((int) $db->query('SELECT COUNT(*) FROM cusc_am_campaign')->fetchColumn() === $before,
        'invalid campaign does not create a row');
    $duplicateBlocked = false;
    try {
        $db->prepare('INSERT INTO cusc_am_recipient
            (campaign_id, contact_id, contact_name, normalized_phone, dedupe_key, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))')->execute([
            $draft['id'], 99, 'Test', '84900000001', hash('sha256', '84900000001'), 'READY',
        ]);
    } catch (PDOException $expected) { $duplicateBlocked = true; }
    assertCampaign($duplicateBlocked, 'database unique key blocks a second ready job for same normalized phone');
    $queue = new CampaignQueue($db);
    $queue->enqueue($draft['id'], 1);
    $first = $queue->claim($draft['id']);
    $second = $queue->claim($draft['id']);
    assertCampaign($first && $second && $first['recipient_id'] !== $second['recipient_id']
        && $queue->claim($draft['id']) === null, 'queue claims each ready recipient only once');
    assertCampaign($store->nextQueued() === null,
        'scheduler ignores a queued campaign that has only in-flight jobs');
    $queue->complete($first['recipient_id'], $first['tracking_id'], ['status' => 'MOCK_ACCEPTED', 'message_id' => 'TEST_MSG']);
    $replayBlocked = false;
    try { $queue->complete($first['recipient_id'], $first['tracking_id'], ['status' => 'MOCK_ACCEPTED']); }
    catch (InvalidArgumentException $expected) { $replayBlocked = true; }
    assertCampaign($replayBlocked, 'replaying the same result cannot complete a job twice');
    $db->prepare('UPDATE cusc_am_recipient SET requested_at = UTC_TIMESTAMP(6) - INTERVAL 120 SECOND WHERE id = ?')
        ->execute([$second['recipient_id']]);
    assertCampaign($queue->recoverStale($draft['id'], 60) === 1,
        'abandoned claim becomes unknown rather than being resent');
    $final = $store->detail($draft['id']);
    assertCampaign($final['status'] === 'NEEDS_RECONCILIATION'
        && $final['recipients'][3]['status'] === 'UNKNOWN_OUTCOME', 'campaign retains unknown outcome for reconciliation');
    $workerDraft = $store->createDraft('Worker test', 'TEST_TEMPLATE', [], [$contacts[0], $contacts[3]],
        $config, 1, str_repeat('b', 32));
    $created[] = $workerDraft['id'];
    $queue->enqueue($workerDraft['id'], 1);
    assertCampaign($store->nextQueued() === $workerDraft['id'], 'scheduler finds the oldest queued campaign');
    $calls = 0;
    $transport = function (string $url, string $token, array $payload) use (&$calls, $db): array {
        $calls++;
        $saved = $db->prepare('SELECT tracking_id FROM cusc_am_recipient WHERE normalized_phone = ? AND status = ?');
        $saved->execute([$payload['phone'], 'PROCESSING']);
        assertCampaign($payload['tracking_id'] === $saved->fetchColumn(), 'provider tracking ID matches claimed job');
        return $calls === 1
            ? ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'MOCK_MESSAGE_1']]]
            : ['http_status' => 200, 'body' => ['error' => -133]];
    };
    $worker = new CampaignZbsWorker($queue, $stateFile);
    $a = $worker->runOne($workerDraft['id'], $config, $transport);
    $b = $worker->runOne($workerDraft['id'], $config, $transport);
    assertCampaign($a['status'] === 'API_ACCEPTED' && $b['status'] === 'API_REJECTED' && $calls === 2,
        'worker classifies mocked provider outcomes without real network');
    assertCampaign($store->detail($workerDraft['id'])['status'] === 'PROCESSED',
        'queue completes after all mocked results are durable');
    $statusLookups = 0;
    $sendCallsBeforeLookup = $calls;
    $statusResults = (new CampaignStatusWorker($store, $stateFile))->refresh($workerDraft['id'], $config,
        function (string $url, string $token) use (&$statusLookups): array {
            $statusLookups++;
            assertCampaign(str_contains($url, '/message/status?') && $token === str_repeat('T', 32),
                'delivery lookup uses status endpoint and configured token');
            return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['status' => 1]]];
        });
    assertCampaign($statusLookups === 1 && $calls === $sendCallsBeforeLookup
        && $statusResults[0]['status'] === 'DELIVERED'
        && $store->detail($workerDraft['id'])['recipients'][0]['status'] === 'DELIVERED',
        'campaign delivery lookup records provider delivery without sending again');
    assertCampaign((new CampaignStatusWorker($store, $stateFile))->refresh($workerDraft['id'], $config,
        function (): array { throw new RuntimeException('Delivered job queried again'); }) === [],
        'delivered result is not queried repeatedly');
    assertCampaign($store->nextQueued() === null, 'scheduler ignores processed campaigns');
    $changedDraft = $store->createDraft('Config changed', 'TEST_TEMPLATE', [], [$contacts[0]],
        $config, 1, str_repeat('c', 32));
    $created[] = $changedDraft['id'];
    $queue->enqueue($changedDraft['id'], 1);
    $restrictedConfig = $config; $restrictedConfig['allowed_contact_ids'] = [15];
    $beforeCalls = $calls;
    $skipped = $worker->runOne($changedDraft['id'], $restrictedConfig, $transport);
    assertCampaign($skipped['status'] === 'SKIPPED_CONFIGURATION' && $calls === $beforeCalls,
        'worker skips a recipient removed from the local allowlist without contacting provider');
    $newCampaign = $store->createDraft('New campaign same recipient', 'TEST_TEMPLATE', [], [$contacts[0]],
        $config, 1, str_repeat('e', 32));
    $created[] = $newCampaign['id'];
    $queue->enqueue($newCampaign['id'], 1);
    $newResult = $worker->runOne($newCampaign['id'], $config, $transport);
    assertCampaign($newResult['status'] === 'API_REJECTED' && $calls === $beforeCalls + 1,
        'new campaign can attempt a previously contacted number once');
    $controlled = $store->createDraft('Pause cancel test', 'TEST_TEMPLATE', [], [$contacts[0], $contacts[3]],
        $config, 1, str_repeat('d', 32));
    $created[] = $controlled['id'];
    $queue->enqueue($controlled['id'], 1);
    $queue->pause($controlled['id'], 1);
    $pausedClaimBlocked = false;
    try { $queue->claim($controlled['id']); }
    catch (InvalidArgumentException $expected) { $pausedClaimBlocked = true; }
    assertCampaign($pausedClaimBlocked && $store->detail($controlled['id'])['status'] === 'PAUSED',
        'paused campaign cannot claim new recipients');
    $queue->resume($controlled['id'], 1);
    $inFlight = $queue->claim($controlled['id']);
    assertCampaign($inFlight !== null, 'resumed campaign can claim a recipient');
    $queue->cancelPending($controlled['id'], 1);
    $cancelling = $store->detail($controlled['id']);
    assertCampaign($cancelling['status'] === 'CANCELLING'
        && $cancelling['recipients'][1]['status'] === 'CANCELLED',
        'cancel stops pending recipients while preserving in-flight job');
    $cancelledClaimBlocked = false;
    try { $queue->claim($controlled['id']); }
    catch (InvalidArgumentException $expected) { $cancelledClaimBlocked = true; }
    assertCampaign($cancelledClaimBlocked, 'cancelling campaign cannot claim new recipients');
    $db->prepare('UPDATE cusc_am_recipient SET requested_at = UTC_TIMESTAMP(6) - INTERVAL 120 SECOND WHERE id = ?')
        ->execute([$inFlight['recipient_id']]);
    assertCampaign($queue->recoverStale($controlled['id'], 60) === 1
        && $store->detail($controlled['id'])['status'] === 'CANCELLED',
        'cancelled campaign can reconcile an abandoned in-flight job without retrying');
    $personalContacts = [];
    for ($index = 1; $index <= 100; $index++) {
        $personalContacts[] = ['id' => 500000 + $index, 'name' => 'Synthetic ' . $index,
            'recipient_phone' => '091' . str_pad((string) $index, 7, '0', STR_PAD_LEFT),
            'status' => 'Quan tâm'];
    }
    $personalDraft = $store->createPersonalDraft('100 Contact cá nhân', 'Chào {{full_name}}',
        ['account_id' => 'TEST_ACCOUNT'], $personalContacts, 1, null, true);
    $created[] = $personalDraft['id'];
    assertCampaign($personalDraft['counts']['READY'] === 100
        && count($store->detail($personalDraft['id'])['recipients']) === 100,
        'personal campaign stores 100 unique recipients without sending');
    echo 'ALL CAMPAIGN TESTS PASSED; isolated test database only.' . PHP_EOL;
} finally {
    foreach ($created as $id) {
        foreach (['cusc_am_event', 'cusc_am_recipient', 'cusc_am_campaign'] as $table) {
            $stmt = $table === 'cusc_am_campaign'
                ? $db->prepare('DELETE FROM cusc_am_campaign WHERE id = ?')
                : $db->prepare("DELETE FROM {$table} WHERE campaign_id = ?");
            $stmt->execute([$id]);
        }
    }
    if (is_file($stateFile)) unlink($stateFile);
}
