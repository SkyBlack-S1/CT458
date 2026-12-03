<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;

require_once __DIR__ . '/ZbsDevelopment.php';

/** Read-only validation for a small, UTF-8 Contacts CSV before Vtiger import. */
final class ImportPreflight
{
    /** Build a normalized lookup without returning Contact names or phone values to the UI. */
    public static function existingPhones(iterable $rows): array
    {
        $existing = [];
        foreach ($rows as $row) {
            foreach (['mobile', 'phone'] as $field) {
                $phone = trim((string) ($row[$field] ?? ''));
                if ($phone === '') continue;
                try { $existing[ZbsDevelopment::normalizePhone($phone)] = true; }
                catch (InvalidArgumentException $ignored) {}
            }
        }
        return $existing;
    }

    public static function scan(string $path, array $existingPhones = [], array $allowedStatuses = []): array
    {
        if (!is_file($path) || filesize($path) > 10 * 1024 * 1024) {
            throw new InvalidArgumentException('CSV không tồn tại hoặc lớn hơn 10 MB.');
        }
        $bytes = file_get_contents($path);
        if ($bytes === false || !mb_check_encoding($bytes, 'UTF-8')) {
            throw new InvalidArgumentException('CSV cần được lưu ở mã hóa UTF-8.');
        }
        $file = fopen($path, 'rb');
        if ($file === false) throw new InvalidArgumentException('Không mở được CSV.');
        try {
            $headers = fgetcsv($file);
            if (!is_array($headers)) throw new InvalidArgumentException('CSV không có dòng tiêu đề.');
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            $headers = array_map(static fn($value) => strtolower(trim((string) $value)), $headers);
            if (count($headers) !== count(array_unique($headers))
                || !in_array('lastname', $headers, true)
                || !in_array('mobile', $headers, true) && !in_array('phone', $headers, true)) {
                throw new InvalidArgumentException('CSV cần cột lastname và mobile hoặc phone; tiêu đề không được trùng.');
            }
            $positions = array_flip($headers);
            $seen = [];
            $counts = array_fill_keys(['rows', 'missing_name', 'missing_phone', 'invalid_phone',
                'duplicate_in_file', 'already_in_crm', 'unknown_status', 'missing_school'], 0);
            $examples = [];
            $line = 1;
            while (($values = fgetcsv($file)) !== false) {
                $line++;
                if ($line > 10001) throw new InvalidArgumentException('CSV vượt quá 10.000 dòng dữ liệu.');
                if ($values === [null]) continue;
                if (count($values) !== count($headers)) {
                    throw new InvalidArgumentException('CSV có số cột không khớp ở dòng ' . $line . '.');
                }
                $counts['rows']++;
                $cell = static fn(string $key): string => isset($positions[$key])
                    ? trim((string) $values[$positions[$key]]) : '';
                $flags = [];
                if ($cell('lastname') === '' && $cell('firstname') === '') $flags[] = 'missing_name';
                $phone = $cell('mobile') ?: $cell('phone');
                if ($phone === '') $flags[] = 'missing_phone';
                else {
                    try {
                        $normalized = ZbsDevelopment::normalizePhone($phone);
                        if (isset($seen[$normalized])) $flags[] = 'duplicate_in_file';
                        else $seen[$normalized] = $line;
                        if (isset($existingPhones[$normalized])) $flags[] = 'already_in_crm';
                    } catch (InvalidArgumentException $error) { $flags[] = 'invalid_phone'; }
                }
                $status = $cell('cf_2050');
                if ($status !== '' && $allowedStatuses && !in_array($status, $allowedStatuses, true)) {
                    $flags[] = 'unknown_status';
                }
                if ($cell('accountname') === '') $flags[] = 'missing_school';
                foreach ($flags as $flag) $counts[$flag]++;
                if ($flags && count($examples) < 30) $examples[] = ['csv_line' => $line, 'issues' => $flags];
            }
            return ['counts' => $counts, 'examples' => $examples, 'writes_to_crm' => false];
        } finally { fclose($file); }
    }
}
