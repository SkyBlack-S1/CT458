<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../src/ZbsDevelopment.php';
require_once __DIR__ . '/../src/ZbsCrm.php';

use Cusc\AutoMessage\ZbsCrm;

$checks = 0;
function checkCrm(bool $ok, string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $reason);
    $checks++;
}
function rejectedCrm(callable $function, string $reason): void {
    try { $function(); } catch (InvalidArgumentException $error) { checkCrm(true, $reason); return; }
    throw new RuntimeException('FAIL: ' . $reason);
}

$stateFile = sys_get_temp_dir() . '/zbs-crm-synthetic-' . bin2hex(random_bytes(8)) . '.json';
try {
    $config = ['enabled' => true, 'oa_id' => 'TEST_OA', 'app_id' => 'TEST_APP',
        'access_token' => str_repeat('T', 32), 'allowed_contact_ids' => [12, 13],
        'templates' => [['id' => 'TEST_TEMPLATE', 'label' => 'Mẫu thử', 'approved_for_phone' => true,
            'name_parameter' => 'student_name', 'name_max_chars' => 30]]];
    $contacts = [
        ['id' => 12, 'name' => 'Nguyễn A', 'recipient_phone' => '0900 000 001'],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '0900 000 002'],
    ];
    checkCrm(ZbsCrm::ready($config), 'enabled approved template and local allowlist accepted');
    $placeholderConfig = $config;
    $placeholderConfig['access_token'] = 'PASTE_ROTATED_TOKEN_ONLY_HERE';
    checkCrm(!ZbsCrm::ready($placeholderConfig)
        && str_contains(ZbsCrm::readinessError($placeholderConfig), 'access token'),
        'missing token is reported without exposing its value');
    checkCrm(count(ZbsCrm::catalog($config)['templates']) === 1, 'public catalog exposes only template metadata');
    checkCrm(ZbsCrm::estimateCost($config, 'TEST_TEMPLATE', 2) === null,
        'missing configured price never produces a cost estimate');
    $pricedConfig = $config;
    $pricedConfig['templates'][0]['unit_price_vnd'] = 800;
    checkCrm(ZbsCrm::estimateCost($pricedConfig, 'TEST_TEMPLATE', 2) === 1600
        && ZbsCrm::dryRun($pricedConfig, [$contacts[0]], 'TEST_TEMPLATE')['estimated_cost_vnd'] === 800,
        'cost estimate uses configured template unit price and ready recipient count');
    $pricedConfig['templates'][0]['unit_price_vnd'] = '800';
    checkCrm(ZbsCrm::estimateCost($pricedConfig, 'TEST_TEMPLATE', 2) === null,
        'string price is ignored rather than guessed');
    $prepared = ZbsCrm::prepare($config, $contacts, 'TEST_TEMPLATE');
    checkCrm(count($prepared) === 2 && $prepared[0]['normalized_phone'] === '84900000001', 'contacts mapped to normalized recipient numbers');
    checkCrm($prepared[0]['template_data'] === ['student_name' => 'Nguyễn A'], 'approved name parameter mapped');
    checkCrm(!array_key_exists('access_token', $prepared[0]), 'token never appears in preview');
    $plan = ZbsCrm::dryRun($config, [$contacts[0], ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '+84900000001'], $contacts[1]], 'TEST_TEMPLATE');
    checkCrm($plan['counts'] === ['READY' => 2, 'SKIPPED_DUPLICATE' => 1, 'NOT_ELIGIBLE' => 0] && $plan['sent'] === false,
        'dry-run detects normalized duplicate without provider call');
    $badPlan = ZbsCrm::dryRun($config, [$contacts[0], ['id' => 99, 'name' => 'Không được phép', 'recipient_phone' => '0900000003']], 'TEST_TEMPLATE');
    checkCrm($badPlan['counts']['NOT_ELIGIBLE'] === 1 && $badPlan['items'][1]['reason'] === 'NOT_ALLOWLISTED',
        'dry-run reports disallowed local recipient');
    $selection = ZbsCrm::prepareSelection($config, [
        $contacts[0],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '+84900000001'],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => ''],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '123'],
        $contacts[1],
    ], 'TEST_TEMPLATE');
    checkCrm(array_column($selection['messages'], 'id') === [12, 13]
        && array_column($selection['skipped'], 'reason') ===
            ['SAME_NORMALIZED_PHONE', 'MISSING_PHONE', 'INVALID_PHONE']
        && $selection['skipped'][0]['duplicate_of_contact_id'] === 12
        && $selection['counts'] === ['READY' => 2, 'SKIPPED_DUPLICATE' => 1, 'NOT_ELIGIBLE' => 2],
        'direct preview removes duplicate, missing and invalid phones while keeping valid recipients');
    $emptySelection = ZbsCrm::prepareSelection($config, [
        ['id' => 12, 'name' => 'Nguyễn A', 'recipient_phone' => ''],
        ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '123'],
    ], 'TEST_TEMPLATE');
    checkCrm($emptySelection['messages'] === [] && count($emptySelection['skipped']) === 2,
        'all-invalid preview returns exclusions without any sendable message');
    rejectedCrm(fn() => ZbsCrm::prepare($config, [['id' => 99] + $contacts[0]], 'TEST_TEMPLATE'), 'unlisted contact rejected');
    rejectedCrm(fn() => ZbsCrm::prepare($config, array_fill(0, 9, $contacts[0]), 'TEST_TEMPLATE'), 'batch hard capped at eight');
    rejectedCrm(fn() => ZbsCrm::prepare($config, [$contacts[0], ['id' => 13, 'name' => 'Trần B', 'recipient_phone' => '0900 000 001']], 'TEST_TEMPLATE'), 'duplicate destination rejected');
    rejectedCrm(fn() => ZbsCrm::prepare($config, [['id' => 12, 'name' => str_repeat('A', 31), 'recipient_phone' => '0900000001']], 'TEST_TEMPLATE'), 'template parameter length checked');
    checkCrm(ZbsCrm::fingerprint($prepared, 'TEST_TEMPLATE') !== ZbsCrm::fingerprint(array_reverse($prepared), 'TEST_TEMPLATE'), 'preview fingerprint binds recipient order');
    checkCrm(ZbsCrm::classify(['http_status' => 500, 'body' => ['error' => -99]])['status'] === 'UNKNOWN_OUTCOME',
        'server failure does not permit an unsafe retry');
    $changedConfig = $config;
    $changedConfig['oa_id'] = 'OTHER_OA';
    checkCrm(ZbsCrm::configFingerprint($config) !== ZbsCrm::configFingerprint($changedConfig), 'preview is bound to OA configuration');
    $calls = 0;
    $transport = function ($url, $token, $payload) use (&$calls): array {
        $calls++;
        checkCrm($url === 'https://business.openapi.zalo.me/message/template', 'official endpoint used');
        checkCrm($token === str_repeat('T', 32) && !isset($payload['access_token']), 'token only sent in header');
        checkCrm(!isset($payload['mode']) && $payload['template_id'] === 'TEST_TEMPLATE', 'normal sending mode only');
        return $calls === 1
            ? ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'TEST_MSG']]]
            : ['http_status' => 200, 'body' => ['error' => -99, 'message' => 'Do not expose provider text']];
    };
    $results = ZbsCrm::dispatch($config, $prepared, 'TEST_TEMPLATE', $stateFile, $transport);
    checkCrm($calls === 2 && $results[0]['status'] === 'API_ACCEPTED' && $results[1]['status'] === 'API_REJECTED', 'each selected contact gets independent result');
    $state = (string) file_get_contents($stateFile);
    checkCrm(!str_contains($state, '0900') && !str_contains($state, str_repeat('T', 32)), 'journal contains neither full phone nor token');
    $lookups = 0;
    $pending = ZbsCrm::refreshStatuses($config, $prepared, 'TEST_TEMPLATE', $stateFile,
        function ($url, $token) use (&$lookups): array {
            $lookups++;
            checkCrm(str_contains($url, 'message_id=TEST_MSG') && str_contains($url, 'phone=84900000001'), 'status lookup uses message and phone');
            checkCrm($token === str_repeat('T', 32), 'status lookup receives token in transport only');
            return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['status' => 0]]];
        });
    checkCrm($lookups === 1 && $pending[0]['status'] === 'PENDING_DELIVERY'
        && $pending[1]['status'] === 'API_REJECTED', 'pending delivery distinguished from API rejection');
    checkCrm($pending[1]['error_code'] === '-99', 'status lookup retains provider error code for rejected attempts');
    $delivered = ZbsCrm::refreshStatuses($config, $prepared, 'TEST_TEMPLATE', $stateFile,
        function () use (&$lookups): array {
            $lookups++;
            return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['status' => 1]]];
        });
    checkCrm($lookups === 2 && $delivered[0]['status'] === 'DELIVERED', 'delivery state persisted without sending again');
    $stateData = json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR);
    $firstKey = hash('sha256', 'TEST_OA|TEST_TEMPLATE|84900000001');
    $stateData[$firstKey]['status'] = 'API_ACCEPTED';
    file_put_contents($stateFile, json_encode($stateData, JSON_THROW_ON_ERROR));
    $missing = ZbsCrm::refreshStatuses($config, $prepared, 'TEST_TEMPLATE', $stateFile,
        fn(): array => ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['status' => -1]]]);
    checkCrm($missing[0]['status'] === 'MESSAGE_NOT_FOUND', 'Zalo not-found status requires reconciliation');
    $again = ZbsCrm::dispatch($config, $prepared, 'TEST_TEMPLATE', $stateFile,
        function () use (&$calls): array { $calls++; return ['http_status' => 0, 'body' => []]; });
    checkCrm($again[0]['status'] === 'SKIPPED_DUPLICATE' && $again[1]['status'] === 'UNKNOWN_OUTCOME' && $calls === 3,
        'accepted message blocked and definitive rejection may retry explicitly');
    $third = ZbsCrm::dispatch($config, $prepared, 'TEST_TEMPLATE', $stateFile,
        function () use (&$calls): array { $calls++; return []; });
    checkCrm($third[0]['status'] === 'SKIPPED_DUPLICATE' && $third[1]['status'] === 'SKIPPED_DUPLICATE' && $calls === 3,
        'unknown outcome never retried automatically');
    $campaignTransport = function () use (&$calls): array {
        $calls++;
        return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'CAMPAIGN_TEST']]];
    };
    $campaignA = str_repeat('d', 32);
    $campaignB = str_repeat('e', 32);
    $one = ZbsCrm::dispatch($config, [$prepared[0]], 'TEST_TEMPLATE', $stateFile, $campaignTransport, $campaignA);
    $same = ZbsCrm::dispatch($config, [$prepared[0]], 'TEST_TEMPLATE', $stateFile, $campaignTransport, $campaignA);
    $new = ZbsCrm::dispatch($config, [$prepared[0]], 'TEST_TEMPLATE', $stateFile, $campaignTransport, $campaignB);
    checkCrm($one[0]['status'] === 'API_ACCEPTED' && $same[0]['status'] === 'SKIPPED_DUPLICATE'
        && $new[0]['status'] === 'API_ACCEPTED' && $calls === 5,
        'campaign scope blocks duplicate within one campaign and permits a new campaign');
    rejectedCrm(fn() => ZbsCrm::dispatch($config, [$prepared[0]], 'TEST_TEMPLATE', $stateFile,
        $campaignTransport, 'invalid'), 'invalid campaign scope rejected before transport');
    $config['access_token'] = "TEST\r\nInjected: header";
    checkCrm(!ZbsCrm::ready($config), 'header injection in token rejected');
    echo 'PASS: ' . $checks . ' CRM ZBS checks; synthetic transport only.', PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    if (is_file($stateFile)) unlink($stateFile);
}
