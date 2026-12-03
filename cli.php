<?php
declare(strict_types=1);

require __DIR__ . '/src/AutoMessage.php';

use Cusc\AutoMessage\Engine;
use Cusc\AutoMessage\JsonOutbox;
use Cusc\AutoMessage\MockZaloProvider;
use Cusc\AutoMessage\SyntheticCrmAdapter;

$cases = [
    'Z1' => ['id' => 'SYN-EVT-REG-001', 'contact_id' => 'SYN-001', 'template_id' => 'registration', 'scope' => 'transactional', 'params' => ['registration_code' => 'TEST-REG-001', 'program_name' => 'Chương trình Giả lập A']],
    'Z2' => ['id' => 'SYN-EVT-CARE-001', 'contact_id' => 'SYN-001', 'template_id' => 'care', 'scope' => 'care', 'params' => ['appointment_time' => '10:00 15/10/2026', 'location' => 'Phòng Mẫu 01']],
    'Z3' => ['id' => 'SYN-EVT-EVENT-001', 'contact_id' => 'SYN-001', 'template_id' => 'event', 'scope' => 'marketing', 'params' => ['event_name' => 'Ngày hội Mẫu', 'event_date' => '20/10/2026', 'registration_link' => 'https://example.invalid/event']],
];

try {
    $action = $argv[1] ?? 'help';
    $outbox = new JsonOutbox(__DIR__ . '/runtime/outbox.json');
    $engine = new Engine(new SyntheticCrmAdapter(__DIR__ . '/fixtures'), $outbox, new MockZaloProvider());
    if ($action === 'demo') {
        $selected = $argv[2] ?? null;
        if ($selected !== null && !isset($cases[$selected])) {
            throw new RuntimeException('Unknown case; use Z1, Z2 or Z3');
        }
        foreach ($selected === null ? $cases : [$selected => $cases[$selected]] as $name => $event) {
            $record = $engine->process($event);
            echo json_encode(['case' => $name, 'result' => $record], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        }
    } elseif ($action === 'show') {
        echo json_encode($outbox->read(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    } elseif ($action === 'retry') {
        echo json_encode($engine->retryPending(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    } else {
        echo "Usage: php automessage/cli.php demo [Z1|Z2|Z3] | show | retry\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
