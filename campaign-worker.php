<?php
declare(strict_types=1);

// Local CLI only. No automatic launch from web requests.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$command = $argv[1] ?? '';
$campaignId = $argv[2] ?? '';

$validCommands = ['check', 'check-personal', 'run', 'run-next', 'recover', 'status'];
if (!in_array($command, $validCommands, true)
    || ($command === 'run' && (!preg_match('/^[a-f0-9]{32}$/D', $campaignId)
        || ($argv[3] ?? '') !== '--confirm-real-send'))
    || ($command === 'run-next' && $campaignId !== '--confirm-real-send')
    || ($command === 'status' && (!preg_match('/^[a-f0-9]{32}$/D', $campaignId)
        || ($argv[3] ?? '') !== '--confirm-status-lookup'))
    || ($command === 'recover' && (!preg_match('/^[a-f0-9]{32}$/D', $campaignId)
        || !preg_match('/^[1-9][0-9]{0,4}$/D', $argv[3] ?? '')
        || ($argv[4] ?? '') !== '--confirm-reconciliation'))) {
    fwrite(STDERR, "Usage: php automessage/campaign-worker.php check | check-personal | run <campaign_id> --confirm-real-send | run-next --confirm-real-send | status <campaign_id> --confirm-status-lookup | recover <campaign_id> <older_than_seconds> --confirm-reconciliation\n");
    exit(1);
}
chdir(dirname(__DIR__));
require_once 'config.inc.php';
require_once 'automessage/src/CampaignStore.php';
require_once 'automessage/src/CampaignZbsWorker.php';
require_once 'automessage/src/CampaignPersonalWorker.php';
require_once 'automessage/src/CampaignStatusWorker.php';
require_once 'automessage/src/ZbsDevelopment.php';
require_once 'automessage/src/PersonalCrm.php';

use Cusc\AutoMessage\CampaignStore;
use Cusc\AutoMessage\CampaignZbsWorker;
use Cusc\AutoMessage\CampaignPersonalWorker;
use Cusc\AutoMessage\CampaignStatusWorker;
use Cusc\AutoMessage\ZbsCrm;
use Cusc\AutoMessage\ZbsDevelopment;
use Cusc\AutoMessage\PersonalCrm;

try {
    $store = CampaignStore::connect($dbconfig);

    if ($command === 'check-personal') {
        $personalConfig = PersonalCrm::load('automessage/local/personal-bridge.json');
        if ($personalConfig === null) throw new RuntimeException('Chưa cấu hình dịch vụ Zalo cá nhân local.');
        try {
            $status = PersonalCrm::request($personalConfig, 'status');
            echo json_encode([
                'service' => 'personal_bridge',
                'connected' => $status['connected'] ?? false,
                'send_enabled' => $status['send_enabled'] ?? false,
                'account_id' => $status['account_id'] ?? null,
                'features' => $status['features'] ?? []
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        } catch (Throwable $e) {
            echo 'Bridge cá nhân chưa sẵn sàng hoặc offline: ' . $e->getMessage() . PHP_EOL;
        }
        exit;
    }

    if ($command === 'check') {
        $config = ZbsCrm::load('automessage/local/zbs-crm.json');
        echo 'Database chiến dịch kết nối thành công. ZBS send_enabled=',
            (($config['campaign_send_enabled'] ?? false) === true ? 'true' : 'false'),
            '. Chưa gọi Zalo, chưa gửi tin.', PHP_EOL;
        exit;
    }

    if ($command === 'recover') {
        $recovered = $store->queue()->recoverStale($campaignId, (int) $argv[3]);
        echo json_encode(['campaign_id' => $campaignId, 'marked_unknown' => $recovered], JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }

    if ($command === 'status') {
        $config = ZbsCrm::load('automessage/local/zbs-crm.json');
        if (($config['campaign_status_lookup_enabled'] ?? false) !== true) {
            throw new RuntimeException('Tra cứu trạng thái chiến dịch chưa được bật trên local.');
        }
        $results = (new CampaignStatusWorker($store, 'automessage/runtime/zbs-crm-send.json'))
            ->refresh($campaignId, $config, [ZbsCrm::class, 'curlStatusTransport']);
        echo json_encode(['campaign_id' => $campaignId, 'looked_up' => count($results), 'results' => $results],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }

    if ($command === 'run-next') {
        $campaignId = $store->nextQueued();
        if ($campaignId === null) { echo "Không có chiến dịch đang chờ. Chưa gửi tin.\n"; exit; }
    }

    $campaign = $store->detail($campaignId);
    $channel = $campaign['channel'] ?? 'ZBS_PHONE';

    if ($channel === 'ZALO_PERSONAL') {
        $personalConfig = PersonalCrm::load('automessage/local/personal-bridge.json');
        if ($personalConfig === null) throw new RuntimeException('Chưa cấu hình dịch vụ Zalo cá nhân local.');
        if (($personalConfig['send_enabled'] ?? false) !== true) {
            throw new RuntimeException('Tính năng gửi Zalo cá nhân đang tắt trong cấu hình local.');
        }
        $status = PersonalCrm::request($personalConfig, 'status');
        if (($status['connected'] ?? false) !== true) {
            throw new RuntimeException('Zalo cá nhân chưa kết nối phiên đăng nhập.');
        }
        $accountId = (string) ($status['account_id'] ?? '');
        if ($accountId === '' || ($campaign['filters']['account_id'] ?? null) !== $accountId) {
            throw new RuntimeException('Chiến dịch không khớp tài khoản Zalo cá nhân hiện tại.');
        }
        $personalConfig['account_id'] = $accountId;

        $batchSize = 10;
        $worker = new CampaignPersonalWorker($store->queue());
        $results = [];

        for ($i = 0; $i < $batchSize; $i++) {
            if ($store->detail($campaignId)['status'] !== 'QUEUED') break;
            $result = $worker->runOne($campaignId, $personalConfig);
            if ($result === null) break;
            $results[] = ['contact_id' => $result['contact_id'], 'status' => $result['status']]
                + (isset($result['error_code']) ? ['error_code' => $result['error_code']] : []);

            // Safe delay between automated sends
            if ($i < $batchSize - 1) usleep(2500000); // 2.5s
        }

        echo json_encode(['campaign_id' => $campaignId, 'channel' => 'ZALO_PERSONAL', 'processed' => count($results), 'results' => $results],
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }

    // Default: ZBS channel
    $config = ZbsCrm::load('automessage/local/zbs-crm.json');
    if (!ZbsCrm::ready($config)) throw new RuntimeException('Cấu hình ZBS local chưa sẵn sàng.');
    if (($config['campaign_send_enabled'] ?? false) !== true) {
        throw new RuntimeException('Tính năng gửi chiến dịch đang tắt trong cấu hình local.');
    }

    $batchSize = $config['campaign_batch_size'] ?? 8;
    if (!is_int($batchSize) || $batchSize < 1 || $batchSize > 8) {
        throw new RuntimeException('campaign_batch_size phải từ 1 đến 8.');
    }
    $worker = new CampaignZbsWorker($store->queue(), 'automessage/runtime/zbs-crm-send.json');
    $results = [];
    for ($i = 0; $i < $batchSize; $i++) {
        if ($store->detail($campaignId)['status'] !== 'QUEUED') break;
        $result = $worker->runOne($campaignId, $config, [ZbsDevelopment::class, 'curlTransport']);
        if ($result === null) break;
        $results[] = ['contact_id' => $result['contact_id'], 'status' => $result['status']]
            + (isset($result['error_code']) ? ['error_code' => $result['error_code']] : []);
        // Stop a batch on errors, restrictions or an uncertain outcome.
        if (!in_array($result['status'], ['API_ACCEPTED', 'SKIPPED_DUPLICATE'], true)) break;
    }
    echo json_encode(['campaign_id' => $campaignId, 'channel' => 'ZBS_PHONE', 'processed' => count($results), 'results' => $results],
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Never print tokens, full numbers, payloads or raw provider responses.
    fwrite(STDERR, 'Worker không thể tiếp tục (' . get_class($error)
        . ': ' . $error->getMessage() . ').' . PHP_EOL);
    exit(1);
}
