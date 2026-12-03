<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/AutoMessage.php';

use Cusc\AutoMessage\Engine;
use Cusc\AutoMessage\JsonOutbox;
use Cusc\AutoMessage\MockZaloProvider;
use Cusc\AutoMessage\SyntheticCrmAdapter;

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'PASS: ', $label, PHP_EOL;
}

$temp = tempnam(sys_get_temp_dir(), 'automsg_');
if ($temp === false) {
    throw new RuntimeException('Cannot create test state');
}
try {
    putenv('AUTOMSG_ENABLED=false');
    putenv('AUTOMSG_DRY_RUN=true');
    putenv('AUTOMSG_PROVIDER_MODE=mock');
    $engine = new Engine(
        new SyntheticCrmAdapter(dirname(__DIR__) . '/fixtures'),
        new JsonOutbox($temp),
        new MockZaloProvider()
    );
    $base = [
        'id' => 'SYN-EVT-T-001',
        'contact_id' => 'SYN-001',
        'template_id' => 'registration',
        'scope' => 'transactional',
        'params' => ['registration_code' => 'TEST-001', 'program_name' => 'Lớp Mẫu'],
    ];
    $first = $engine->process($base, 'success', 1000000000);
    check($first['status'] === 'MOCK_SENT' && $first['attempts'] === 1, 'synthetic registration acknowledged by mock');
    check($engine->process($base, 'success', 1000000000)['status'] === 'DUPLICATE', 'idempotency');
    $badConsent = $base;
    $badConsent['id'] = 'SYN-EVT-T-002';
    $badConsent['contact_id'] = 'SYN-002';
    $badConsent['scope'] = 'care';
    $badConsent['template_id'] = 'care';
    check($engine->process($badConsent)['reason'] === 'CONSENT_MISSING', 'consent required');
    $optOut = $base;
    $optOut['id'] = 'SYN-EVT-T-003';
    $optOut['contact_id'] = 'SYN-003';
    check($engine->process($optOut)['reason'] === 'OPTED_OUT', 'opt-out honored');
    $missingUid = $base;
    $missingUid['id'] = 'SYN-EVT-T-004';
    $missingUid['contact_id'] = 'SYN-004';
    check($engine->process($missingUid)['reason'] === 'TEST_UID_REQUIRED', 'recipient must be synthetic UID');
    $wrongPolicy = $base;
    $wrongPolicy['id'] = 'SYN-EVT-T-005';
    $wrongPolicy['scope'] = 'marketing';
    check($engine->process($wrongPolicy)['reason'] === 'MOCK_TEMPLATE_OR_POLICY_BLOCKED', 'template purpose checked');
    $timeout = $base;
    $timeout['id'] = 'SYN-EVT-T-006';
    $pending = $engine->process($timeout, 'timeout', 1000000000);
    check($pending['status'] === 'RETRY_PENDING' && $pending['next_retry_at'] !== null, 'timeout schedules retry');
    check(count($engine->retryPending(1000000001)) === 0, 'backoff respected');
    $retried = $engine->retryPending(1000000061);
    check(count($retried) === 1 && $retried[0]['status'] === 'MOCK_SENT' && $retried[0]['attempts'] === 2, 'mock retry resolves');
    $permanent = $base;
    $permanent['id'] = 'SYN-EVT-T-007';
    check($engine->process($permanent, 'permanent_fail')['status'] === 'MOCK_FAILED', 'permanent failure is not retried');
    check(Engine::render('Hi {{full_name}}', ['full_name' => '<script>alert(1)</script>']) === 'Hi &lt;script&gt;alert(1)&lt;/script&gt;', 'HTML escaped');
    try {
        Engine::render('{{missing}}', []);
        throw new RuntimeException('Missing parameter did not fail');
    } catch (RuntimeException $error) {
        check(str_starts_with($error->getMessage(), 'INVALID_TEMPLATE_PARAMETER:'), 'missing parameter rejected');
    }
    putenv('AUTOMSG_ENABLED=true');
    try {
        $engine->process($base);
        throw new RuntimeException('Enabled flag did not fail');
    } catch (RuntimeException $error) {
        check(str_starts_with($error->getMessage(), 'BLOCKED:'), 'real mode fails closed');
    }
    putenv('AUTOMSG_ENABLED=false');
    putenv('AUTOMSG_DRY_RUN=false');
    try {
        $engine->process($base);
        throw new RuntimeException('Dry-run flag did not fail');
    } catch (RuntimeException $error) {
        check(str_starts_with($error->getMessage(), 'BLOCKED:'), 'dry-run cannot be disabled');
    }
    putenv('AUTOMSG_DRY_RUN=true');
    putenv('AUTOMSG_PROVIDER_MODE=real');
    try {
        $engine->process($base);
        throw new RuntimeException('Real provider flag did not fail');
    } catch (RuntimeException $error) {
        check(str_starts_with($error->getMessage(), 'BLOCKED:'), 'real provider cannot be selected');
    }
    putenv('AUTOMSG_PROVIDER_MODE=mock');
    try {
        $engine->process(['id' => 'invalid']);
        throw new RuntimeException('Invalid event did not fail');
    } catch (RuntimeException $error) {
        check(str_starts_with($error->getMessage(), 'INVALID_EVENT:'), 'invalid event rejected');
    }
    $state = (new JsonOutbox($temp))->read();
    check(count($state['audit']) >= 7 && count($state['messages']) >= 7, 'outbox and audit persisted');
    $rateTemp = tempnam(sys_get_temp_dir(), 'automsg_rate_');
    if ($rateTemp === false) {
        throw new RuntimeException('Cannot create rate test state');
    }
    try {
        $rateEngine = new Engine(
            new SyntheticCrmAdapter(dirname(__DIR__) . '/fixtures'),
            new JsonOutbox($rateTemp),
            new MockZaloProvider()
        );
        for ($i = 1; $i <= 4; $i++) {
            $rateEvent = $base;
            $rateEvent['id'] = 'SYN-EVT-RATE-' . $i;
            $rateResult = $rateEngine->process($rateEvent, 'success', 1000000000);
        }
        check($rateResult['status'] === 'BLOCKED' && $rateResult['reason'] === 'LOCAL_RATE_LIMIT', 'local recipient rate limit');
    } finally {
        @unlink($rateTemp);
    }
    echo 'ALL TESTS PASSED', PHP_EOL;
} finally {
    @unlink($temp);
}
