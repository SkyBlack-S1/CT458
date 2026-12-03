<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../src/ZbsDevelopment.php';

use Cusc\AutoMessage\ZbsDevelopment;
use Cusc\AutoMessage\ZbsDevelopmentGate;

$checks = 0;
function ok(bool $condition, string $reason): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $reason);
    $checks++;
}
function rejects(callable $function, string $reason): void {
    try { $function(); } catch (InvalidArgumentException $error) { ok(true, $reason); return; }
    throw new RuntimeException('FAIL: ' . $reason);
}
try {
    $config = [
        'oa_id' => 'TEST_OA', 'app_id' => 'TEST_APP', 'access_token' => str_repeat('T', 32),
        'template_id' => 'TEST_TEMPLATE', 'template_data' => ['customer' => 'Nguyễn A'],
        'admin_phone' => '0900 000 001', 'recipient_is_oa_or_app_admin' => true,
        'recipient_consented' => true, 'template_approved_for_phone' => true,
        'environment_authorized_for_one_test' => true,
    ];
    ok(ZbsDevelopment::checkConfig($config) === [], 'required conditions complete');
    ok(ZbsDevelopment::normalizePhone('0900 000 001') === '84900000001', 'VN phone normalized');
    ok(ZbsDevelopment::normalizePhone('900000001') === '84900000001', 'nine-digit mobile receives leading zero before validation');
    ok(ZbsDevelopment::normalizePhone('812345678') === '84812345678', 'eight-prefix nine-digit mobile receives leading zero');
    rejects(fn() => ZbsDevelopment::normalizePhone('123456789'), 'invalid phone rejected');
    rejects(fn() => ZbsDevelopment::normalizePhone('90000001'), 'eight-digit phone stays invalid');
    $payload = ZbsDevelopment::payload($config, 'TRACKING123');
    ok($payload['mode'] === 'development' && $payload['phone'] === '84900000001', 'development mode always set');
    ok($payload['template_id'] === 'TEST_TEMPLATE' && $payload['template_data']->customer === 'Nguyễn A', 'approved template data encoded as object');
    ok(!array_key_exists('access_token', $payload), 'token absent from payload');
    $calls = 0;
    $accepted = ZbsDevelopment::send($config, function ($url, $token, $payload) use (&$calls) {
        $calls++;
        ok($url === ZbsDevelopment::ENDPOINT && $payload['mode'] === 'development', 'fixed Zalo endpoint and mode');
        return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'TEST_MSG']]];
    });
    ok($calls === 1 && $accepted['status'] === 'API_ACCEPTED' && $accepted['message_id'] === 'TEST_MSG', 'one call and API acceptance, no delivered claim');
    $rejected = ZbsDevelopment::send($config, fn() => ['http_status' => 200, 'body' => ['error' => -99, 'message' => 'Sensitive data']]);
    ok($rejected['status'] === 'API_REJECTED' && !isset($rejected['message']), 'API error sanitized');
    $unknown = ZbsDevelopment::send($config, fn() => ['http_status' => 0, 'body' => []]);
    ok($unknown['status'] === 'UNKNOWN_OUTCOME', 'timeout never classified as rejected');
    $missingMessageId = ZbsDevelopment::send($config, fn() => ['http_status' => 200, 'body' => ['error' => 0]]);
    ok($missingMessageId['status'] === 'UNKNOWN_OUTCOME', 'success without message id cannot be retried as rejection');
    $config['recipient_consented'] = false;
    rejects(fn() => ZbsDevelopment::send($config, function () { throw new RuntimeException('Network must not be reached'); }), 'missing consent blocks before transport');
    $config['recipient_consented'] = true;
    $stateFile = sys_get_temp_dir() . '/cusc_zbs_gate_' . bin2hex(random_bytes(6)) . '.json';
    try {
        $gateCalls = 0;
        $gated = ZbsDevelopmentGate::sendOnce($config, function () use (&$gateCalls) {
            $gateCalls++;
            return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'SYNTHETIC']]];
        }, $stateFile);
        ok($gated['status'] === 'API_ACCEPTED' && $gateCalls === 1, 'one gated API attempt');
        rejects(fn() => ZbsDevelopmentGate::sendOnce($config, function () use (&$gateCalls) { $gateCalls++; }, $stateFile), 'repeat attempt blocked');
        ok($gateCalls === 1, 'repeat did not call transport');
        $record = (string) file_get_contents($stateFile);
        ok(!str_contains($record, '84900000001') && !str_contains($record, str_repeat('T', 32)), 'gate stores no phone or token');
    } finally {
        if (is_file($stateFile)) unlink($stateFile);
    }
    $rejectedStateFile = sys_get_temp_dir() . '/cusc_zbs_rejected_' . bin2hex(random_bytes(6)) . '.json';
    try {
        $retryCalls = 0;
        $first = ZbsDevelopmentGate::sendOnce($config, function () use (&$retryCalls) {
            $retryCalls++;
            return ['http_status' => 200, 'body' => ['error' => -138]];
        }, $rejectedStateFile);
        ok($first['status'] === 'API_REJECTED' && $first['error_code'] === '-138', 'definitive permission rejection recorded');
        $second = ZbsDevelopmentGate::sendOnce($config, function () use (&$retryCalls) {
            $retryCalls++;
            return ['http_status' => 200, 'body' => ['error' => 0, 'data' => ['msg_id' => 'AFTER_FIX']]];
        }, $rejectedStateFile);
        ok($second['status'] === 'API_ACCEPTED' && $retryCalls === 2, 'retry allowed after definitive rejection');
        rejects(fn() => ZbsDevelopmentGate::sendOnce($config, function () use (&$retryCalls) { $retryCalls++; }, $rejectedStateFile), 'accepted retry blocks further attempts');
        ok($retryCalls === 2, 'accepted retry remains single delivery attempt');
    } finally {
        if (is_file($rejectedStateFile)) unlink($rejectedStateFile);
    }
    $unknownStateFile = sys_get_temp_dir() . '/cusc_zbs_unknown_' . bin2hex(random_bytes(6)) . '.json';
    try {
        $unknownCalls = 0;
        $unknownGate = ZbsDevelopmentGate::sendOnce($config, function () use (&$unknownCalls) {
            $unknownCalls++;
            return ['http_status' => 200, 'body' => ['error' => 0]];
        }, $unknownStateFile);
        ok($unknownGate['status'] === 'UNKNOWN_OUTCOME', 'ambiguous API success stored as unknown');
        rejects(fn() => ZbsDevelopmentGate::sendOnce($config, function () use (&$unknownCalls) { $unknownCalls++; }, $unknownStateFile), 'unknown outcome blocks retry');
        ok($unknownCalls === 1, 'unknown outcome did not call transport again');
    } finally {
        if (is_file($unknownStateFile)) unlink($unknownStateFile);
    }
    echo 'PASS: ' . $checks . ' ZBS development-mode checks; no network or messages sent.', PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL); exit(1);
}
