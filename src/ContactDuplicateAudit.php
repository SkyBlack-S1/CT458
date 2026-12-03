<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use RuntimeException;

require_once __DIR__ . '/ZbsDevelopment.php';

/** Read-only duplicate lookup across active CRM Contacts. Never merges records. */
final class ContactDuplicateAudit
{
    public function __construct(private object $db) {}

    public function check(array $selected): array
    {
        if (count($selected) > 100) throw new InvalidArgumentException('Chỉ kiểm tra tối đa 100 Contact.');
        $byPhone = [];
        foreach ($selected as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            if ($id <= 0) throw new InvalidArgumentException('Contact ID không hợp lệ.');
            $phone = (string) ($contact['normalized_phone'] ?? '');
            if ($phone !== '') $byPhone[$phone][] = $id;
        }
        if (!$byPhone) return ['matches' => [], 'selected_with_matches' => 0];
        $result = $this->db->pquery('SELECT c.contactid, c.mobile, c.phone
            FROM vtiger_contactdetails c
            INNER JOIN vtiger_crmentity e ON e.crmid = c.contactid AND e.deleted = 0
            ORDER BY c.contactid', []);
        if (!$result) throw new RuntimeException('Không thể kiểm tra số trùng trong CRM.');
        $matches = [];
        while ($row = $this->db->fetchByAssoc($result, -1, false)) {
            $otherId = (int) $row['contactid'];
            $numbers = [];
            foreach (['mobile', 'phone'] as $field) {
                try {
                    $raw = trim((string) ($row[$field] ?? ''));
                    if ($raw !== '') $numbers[ZbsDevelopment::normalizePhone($raw)] = true;
                } catch (InvalidArgumentException $ignored) {}
            }
            foreach (array_keys($numbers) as $phone) {
                foreach ($byPhone[$phone] ?? [] as $selectedId) {
                    if ($selectedId !== $otherId) $matches[$selectedId][$otherId] = $otherId;
                }
            }
        }
        $public = [];
        foreach ($matches as $id => $others) $public[(string) $id] = array_values($others);
        return ['matches' => $public, 'selected_with_matches' => count($public)];
    }
}
