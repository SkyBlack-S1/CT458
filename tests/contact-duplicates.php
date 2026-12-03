<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../src/ContactDuplicateAudit.php';

final class DuplicateFakeDb {
    public array $rows = [
        ['contactid' => 12, 'mobile' => '0900000001', 'phone' => ''],
        ['contactid' => 13, 'mobile' => '', 'phone' => '+84900000001'],
        ['contactid' => 14, 'mobile' => '0900000002', 'phone' => ''],
        ['contactid' => 15, 'mobile' => '84900000001', 'phone' => '0900000001'],
        ['contactid' => 16, 'mobile' => '900000001', 'phone' => ''],
    ];
    private int $cursor = 0;
    public function pquery(string $sql, array $params): bool {
        if (!str_contains($sql, 'e.deleted = 0') || $params !== []) throw new RuntimeException('Unsafe duplicate query');
        $this->cursor = 0; return true;
    }
    public function fetchByAssoc(&$result, int $row = -1, bool $encode = true): array|false {
        return $this->rows[$this->cursor++] ?? false;
    }
}

$audit = new Cusc\AutoMessage\ContactDuplicateAudit(new DuplicateFakeDb());
$report = $audit->check([['id' => 12, 'normalized_phone' => '84900000001']]);
if ($report['selected_with_matches'] !== 1 || $report['matches']['12'] !== [13, 15, 16]) {
    throw new RuntimeException('Normalized duplicates not detected');
}
$empty = $audit->check([['id' => 14, 'normalized_phone' => '']]);
if ($empty['selected_with_matches'] !== 0) throw new RuntimeException('Missing phone matched');
echo 'PASS: cross-CRM normalized duplicate audit with synthetic Contacts.', PHP_EOL;
