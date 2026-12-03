<?php
declare(strict_types=1);

// Deterministic, offline fixture. Never connects to CRM or a Zalo provider.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$out = dirname(__DIR__) . '/fixtures/synthetic-contacts-250.json';
$given = ['An', 'Bình', 'Chi', 'Dũng', 'Hà', 'Hạnh', 'Huy', 'Lan', 'Linh', 'Minh', 'Ngọc', 'Phúc', 'Quân', 'Thảo', 'Thu', 'Trang', 'Trung', 'Tú', 'Uyên', 'Vân'];
$family = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Đặng'];
$status = ['Quan tâm', 'Theo dõi', 'Chưa gặp', 'Chờ liên hệ'];
$schools = ['THPT Mẫu 1', 'THPT Mẫu 2', 'THPT Mẫu 3'];
$records = [];
for ($i = 1; $i <= 250; $i++) {
    $phone = 'TEST_PHONE_' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
    if ($i === 2) $phone = $records[0]['phone'];
    if ($i === 3) $phone = '0900000000';
    if ($i === 4) $phone = '+84900000000';
    if ($i % 37 === 0) $phone = '';
    $current = $i % 29 === 0 ? '' : $status[$i % count($status)];
    $records[] = [
        'id' => 'SYN-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
        'name' => $family[$i % count($family)] . ' ' . $given[$i % count($given)],
        'phone' => $phone,
        'school' => $i % 31 === 0 ? '' : $schools[$i % count($schools)],
        'status' => $current,
        'status_detail' => $current ? 'Dữ liệu kiểm thử #' . $i : '',
        'assigned_to' => 'SYN-STAFF-' . ($i % 4 + 1),
        'updated_at' => gmdate('c', 1790000000 + $i * 3600),
        'history' => [['type' => 'CREATED', 'at' => gmdate('c', 1790000000 + $i * 3600 - 600)]],
        'delivery' => ['status' => ['MOCK_ACCEPTED', 'MOCK_FAILED', 'PENDING', 'UNKNOWN_OUTCOME', 'CANCELLED'][$i % 5]],
    ];
    if ($i % 11 === 0) $records[$i - 1]['history'][] = ['type' => 'STATUS_CHANGED', 'from' => 'Quan tâm', 'to' => $current, 'at' => gmdate('c', 1790000000 + $i * 3600)];
}
$json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
if (!is_dir(dirname($out))) mkdir(dirname($out), 0700, true);
if (!is_file($out) || file_get_contents($out) !== $json) file_put_contents($out, $json, LOCK_EX);
echo 'Generated 250 synthetic Contacts offline: ' . $out . PHP_EOL;
