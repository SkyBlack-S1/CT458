<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/CampaignPersonalWorker.php';
require_once __DIR__ . '/../src/CampaignQueue.php';
require_once __DIR__ . '/../src/PersonalCrm.php';

use Cusc\AutoMessage\CampaignPersonalWorker;
use Cusc\AutoMessage\CampaignQueue;

function assertCondition(bool $condition, string $msg): void {
    if (!$condition) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "PASS: {$msg}\n";
}

// Create a mock queue for unit testing CampaignPersonalWorker without MySQL
class MockQueue {
    public ?array $jobToClaim = null;
    public ?array $completedResult = null;
    public ?int $completedRecipientId = null;
    public ?string $completedTrackingId = null;

    public function claim(string $campaignId): ?array {
        return $this->jobToClaim;
    }

    public function complete(int $recipientId, string $trackingId, array $result): void {
        $this->completedRecipientId = $recipientId;
        $this->completedTrackingId = $trackingId;
        $this->completedResult = $result;
    }
}

$mockQueue = new MockQueue();
$worker = new CampaignPersonalWorker($mockQueue);

// Test 1: Worker claims job and bridge returns API_ACCEPTED
$mockQueue->jobToClaim = [
    'recipient_id' => 101,
    'campaign_id' => 'camp123',
    'contact_id' => 55,
    'contact_name' => 'Nguyễn Văn Test',
    'normalized_phone' => '84912345678',
    'template_data' => [
        'body' => 'Xin chào Nguyễn Văn Test, đây là tin nhắn cá nhân',
        'allow_stranger' => true
    ],
    'template_id' => 'personal_custom',
    'tracking_id' => 'track_abc_123'
];

$transportCalls = [];
$mockTransport = function(array $config, string $path, array $input) use (&$transportCalls): array {
    $transportCalls[] = ['path' => $path, 'input' => $input];
    return [
        'status' => 'API_ACCEPTED',
        'message_id' => 'msg_998877'
    ];
};

$res = $worker->runOne('camp123', ['account_id' => 'acc_01'], $mockTransport);
assertCondition($res['status'] === 'API_ACCEPTED', 'worker records API_ACCEPTED');
assertCondition($res['message_id'] === 'msg_998877', 'worker records message_id');
assertCondition($mockQueue->completedResult['status'] === 'API_ACCEPTED', 'queue completed with API_ACCEPTED');
assertCondition(count($transportCalls) === 1, 'transport called once');
assertCondition($transportCalls[0]['input']['phone'] === '0912345678', 'normalized to local 09... format');
assertCondition($transportCalls[0]['input']['allow_stranger'] === true, 'passes allow_stranger');
$worker->runOne('camp123', ['account_id' => 'acc_01'], $mockTransport);
assertCondition($transportCalls[1]['input']['key'] === $transportCalls[0]['input']['key'],
    'same queued job keeps its idempotency key');
$worker->runOne('another-campaign', ['account_id' => 'acc_01'], $mockTransport);
assertCondition($transportCalls[2]['input']['key'] !== $transportCalls[0]['input']['key'],
    'new campaign may explicitly send the same content again');

// Test 2: Bridge returns STRANGER_BLOCKED
$mockTransportBlocked = function(array $config, string $path, array $input): array {
    return [
        'status' => 'STRANGER_BLOCKED',
        'reason' => 'RECIPIENT_BLOCKED_STRANGER'
    ];
};

$resBlocked = $worker->runOne('camp123', ['account_id' => 'acc_01'], $mockTransportBlocked);
assertCondition($resBlocked['status'] === 'API_REJECTED', 'STRANGER_BLOCKED maps to API_REJECTED');
assertCondition($resBlocked['error_code'] === 'STRANGER_BLOCKED', 'error_code recorded');

// Test 3: Bridge returns ALREADY_ATTEMPTED (deduplication)
$mockTransportDupe = function(array $config, string $path, array $input): array {
    return [
        'status' => 'ALREADY_ATTEMPTED',
        'previous_status' => 'API_ACCEPTED',
        'message_id' => 'prev_msg_123'
    ];
};

$resDupe = $worker->runOne('camp123', ['account_id' => 'acc_01'], $mockTransportDupe);
assertCondition($resDupe['status'] === 'SKIPPED_DUPLICATE', 'ALREADY_ATTEMPTED maps to SKIPPED_DUPLICATE');

// A previous uncertain attempt must never be reported as a confirmed duplicate send.
$resUncertain = $worker->runOne('camp123', ['account_id' => 'acc_01'],
    static fn(array $config, string $path, array $input): array => [
        'status' => 'ALREADY_ATTEMPTED', 'previous_status' => 'UNKNOWN_OUTCOME'
    ]);
assertCondition($resUncertain['status'] === 'UNKNOWN_OUTCOME', 'previous uncertain attempt stays uncertain');
assertCondition($mockQueue->completedResult['status'] === 'UNKNOWN_OUTCOME', 'uncertain outcome is recorded');

// A failed lookup happened before sending, so it is a known rejection for this recipient.
$resLookup = $worker->runOne('camp123', ['account_id' => 'acc_01'],
    static fn(array $config, string $path, array $input): array => [
        'status' => 'LOOKUP_FAILED', 'reason' => 'FIND_USER_CODE_1'
    ]);
assertCondition($resLookup['status'] === 'API_REJECTED', 'lookup failure is recorded as rejected');
assertCondition($resLookup['error_code'] === 'LOOKUP_FAILED', 'lookup failure code is retained');

echo "ALL CAMPAIGN PERSONAL WORKER TESTS PASSED\n";
