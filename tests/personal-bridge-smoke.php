<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/PersonalCrm.php';

use Cusc\AutoMessage\PersonalCrm;

$config = PersonalCrm::load(__DIR__ . '/../local/personal-bridge.json');
if ($config === null) throw new RuntimeException('Chưa có cấu hình bridge local.');
$status = PersonalCrm::request($config, 'status');
$qr = PersonalCrm::request($config, 'qr');
if (!is_string($status['phase'] ?? null) || !is_string($qr['phase'] ?? null)) {
    throw new RuntimeException('Phản hồi bridge không hợp lệ.');
}
if (($status['connected'] ?? false) === true) {
    $receipt = PersonalCrm::request($config, 'receipt', ['key' => str_repeat('a', 64)]);
    if (!in_array($receipt['status'] ?? null, ['NOT_ATTEMPTED', 'API_ACCEPTED', 'UNKNOWN_OUTCOME'], true)) {
        throw new RuntimeException('Phản hồi bridge receipt không hợp lệ.');
    }
} else {
    try {
        PersonalCrm::request($config, 'receipt', ['key' => str_repeat('a', 64)]);
        throw new RuntimeException('Bridge chưa kết nối nhưng vẫn cho gọi receipt.');
    } catch (\Cusc\AutoMessage\PersonalBridgeException $error) {
        if ($error->reason !== 'NOT_CONNECTED') throw $error;
    }
}
echo 'PASS: bridge phase=', $status['phase'], ', QR available=',
    is_string($qr['image'] ?? null) ? 'yes' : 'no', PHP_EOL;
