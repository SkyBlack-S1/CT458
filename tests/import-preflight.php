<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/ImportPreflight.php';

use Cusc\AutoMessage\ImportPreflight;

$path = tempnam(sys_get_temp_dir(), 'am-import-');
if ($path === false) throw new RuntimeException('Cannot create test file');
try {
    $existing = ImportPreflight::existingPhones([
        ['mobile' => '900000001', 'phone' => '0900 000 002'],
        ['mobile' => '+84900000001', 'phone' => 'INVALID'],
    ]);
    if (count($existing) !== 2 || !isset($existing['84900000001'], $existing['84900000002'])) {
        throw new RuntimeException('Existing CRM numbers were not normalized and deduplicated');
    }
    $file = fopen($path, 'wb');
    fwrite($file, "\xEF\xBB\xBF");
    foreach ([
        ['firstname', 'lastname', 'mobile', 'cf_2050', 'accountname'],
        ['', 'Synthetic A', '0900000001', 'Quan tâm', 'THPT Synthetic'],
        ['', 'Synthetic B', '+84900000001', 'Quan tâm', 'THPT Synthetic'],
        ['', 'Synthetic E', '900000001', 'Quan tâm', 'THPT Synthetic'],
        ['', 'Synthetic C', '123', 'Invalid status', ''],
        ['', '', '', '', ''],
        ['', 'Synthetic D', '0900000002', 'Quan tâm', 'THPT Synthetic'],
    ] as $row) fputcsv($file, $row);
    fclose($file);
    $result = ImportPreflight::scan($path, ['84900000001' => true], ['Quan tâm']);
    $expected = ['rows' => 6, 'missing_name' => 1, 'missing_phone' => 1,
        'invalid_phone' => 1, 'duplicate_in_file' => 2, 'already_in_crm' => 3,
        'unknown_status' => 1, 'missing_school' => 2];
    if ($result['counts'] !== $expected || $result['writes_to_crm'] !== false
        || $result['examples'][0]['csv_line'] !== 2) {
        throw new RuntimeException('Preflight counts/line numbers incorrect');
    }
    file_put_contents($path, "lastname,mobile\nSynthetic,\xFF\n");
    try {
        ImportPreflight::scan($path);
        throw new RuntimeException('Invalid UTF-8 accepted');
    } catch (InvalidArgumentException $expectedError) {}
    echo "PASS: CSV preflight counts and row numbers; synthetic data only.\n";
} finally { unlink($path); }
