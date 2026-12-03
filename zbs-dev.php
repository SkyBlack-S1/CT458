<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/src/ZbsDevelopment.php';

use Cusc\AutoMessage\ZbsDevelopment;
use Cusc\AutoMessage\ZbsDevelopmentGate;

$operation = $argv[1] ?? 'help';
if (!in_array($operation, ['check', 'send-dev'], true)) {
    fwrite(STDERR, "Usage: php automessage/zbs-dev.php check | send-dev --confirm-admin-test\n");
    exit(1);
}
$file = __DIR__ . '/local/zbs-dev.json';
if (!is_file($file)) {
    fwrite(STDERR, "Chưa có automessage/local/zbs-dev.json. Sao chép từ zbs-dev.example.json và điền trên máy local.\n");
    exit(1);
}
try {
    $config = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($config)) throw new RuntimeException('File cấu hình phải là JSON object.');
    $missing = ZbsDevelopment::checkConfig($config);
    if ($missing) {
        throw new RuntimeException('Chưa sẵn sàng; kiểm tra các trường: ' . implode(', ', $missing));
    }
    ZbsDevelopment::payload($config, 'LOCALCHECK1');
    if ($operation === 'check') {
        echo "Cấu hình cơ bản hợp lệ. Chưa gọi API, chưa gửi tin. Quyền App, trạng thái token và template chưa được xác minh trực tuyến.\n";
        exit;
    }
    if (($argv[2] ?? '') !== '--confirm-admin-test') {
        throw new RuntimeException('Chỉ gửi thử cho admin OA/App. Thêm --confirm-admin-test sau khi xem lại mẫu và người nhận.');
    }
    $result = ZbsDevelopmentGate::sendOnce($config, [ZbsDevelopment::class, 'curlTransport'], __DIR__ . '/runtime/zbs-dev-once.json');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    if ($result['status'] !== 'API_ACCEPTED') exit(2);
} catch (Throwable $error) {
    // Errors must not reveal phone, token, template_data or raw API response.
    fwrite(STDERR, 'Không thể hoàn tất: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
