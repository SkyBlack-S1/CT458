<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/Admin.php';
require_once __DIR__ . '/../src/PersonalCrm.php';
use Cusc\AutoMessage\PersonalCrm;

$contacts = [
    ['id' => 1, 'name' => 'A', 'recipient_phone' => '912345678', 'normalized_phone' => '84912345678'],
    ['id' => 2, 'name' => 'B', 'recipient_phone' => '0912345678', 'normalized_phone' => '84912345678'],
    ['id' => 3, 'name' => 'C', 'recipient_phone' => 'abc', 'normalized_phone' => ''],
];
$calls = [];
$result = PersonalCrm::prepare($contacts, 'Chào {{full_name}}',
    static function (string $phone) use (&$calls): array { $calls[] = $phone; return ['status' => 'READY']; });
if (count($result['messages']) !== 1 || $result['messages'][0]['content'] !== 'Chào A'
    || $calls !== ['0912345678']
    || array_column($result['skipped'], 'reason') !== ['DUPLICATE_PHONE', 'INVALID_PHONE']) {
    throw new RuntimeException('Personal CRM selection failed.');
}
$direct = PersonalCrm::prepare([$contacts[0]], 'Chào A', static fn(): array => ['status' => 'READY']);
if (count($direct['messages']) !== 1) {
    throw new RuntimeException('Direct Contact selection failed.');
}
$file = tempnam(sys_get_temp_dir(), 'cusc-personal-');
if ($file === false) throw new RuntimeException('Cannot create local test file.');
try {
    if (PersonalCrm::changeAllowlist($file, [1, 2], true, '123456789') !== [1, 2]
        || PersonalCrm::allowlist($file, '123456789') !== [1, 2]
        || PersonalCrm::allowlist($file, '987654321') !== []
        || PersonalCrm::changeAllowlist($file, [1], false) !== [2]) {
        throw new RuntimeException('Allowlist update failed.');
    }
    try { PersonalCrm::changeAllowlist($file, range(3, 53), true, '123456789'); throw new RuntimeException('Allowlist cap failed.'); }
    catch (InvalidArgumentException $expected) {}
    if (PersonalCrm::changeAllowlist($file, [3], true, '987654321') !== [3]
        || PersonalCrm::allowlist($file, '123456789') !== []) {
        throw new RuntimeException('Allowlist was not isolated by account.');
    }
} finally { unlink($file); }

// Test prepareCampaign
$campPrep = PersonalCrm::prepareCampaign([
    ['id' => 10, 'name' => 'Học Viên 1', 'recipient_phone' => '0912345678', 'normalized_phone' => '84912345678'],
    ['id' => 11, 'name' => 'Học Viên 2', 'recipient_phone' => '0987654321', 'normalized_phone' => '84987654321'],
], 'Thông báo khai giảng gửi {{full_name}}', static fn(string $p, bool $stranger): array => ['status' => 'READY', 'is_friend' => false], true);

if (count($campPrep['messages']) !== 2
    || $campPrep['messages'][0]['content'] !== 'Thông báo khai giảng gửi Học Viên 1'
    || $campPrep['messages'][1]['content'] !== 'Thông báo khai giảng gửi Học Viên 2') {
    throw new RuntimeException('prepareCampaign failed.');
}

$many = [];
for ($id = 1; $id <= 101; $id++) {
    $suffix = str_pad((string) $id, 7, '0', STR_PAD_LEFT);
    $many[] = ['id' => $id, 'name' => 'Contact ' . $id,
        'recipient_phone' => '091' . $suffix, 'normalized_phone' => '8491' . $suffix];
}
$hundred = PersonalCrm::prepareCampaign(array_slice($many, 0, 100), 'Chào {{full_name}}',
    static fn(string $phone, bool $stranger): array => ['status' => 'READY'], true);
if (count($hundred['messages']) !== 100) throw new RuntimeException('Campaign 100 Contact failed.');
try {
    PersonalCrm::prepareCampaign($many, 'Chào',
        static fn(string $phone, bool $stranger): array => ['status' => 'READY']);
    throw new RuntimeException('Campaign 101 Contact was accepted.');
} catch (InvalidArgumentException $expected) {}

echo "PASS: personal CRM allowlist updates, phone deduplication and body substitution.\n";
echo "PASS: personal campaign preparation accepts 100 and rejects 101 Contacts.\n";
