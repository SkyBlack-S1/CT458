<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;

require_once __DIR__ . '/ZbsDevelopment.php';

/** Keep the first selected Contact for each valid recipient number. No CRM writes. */
final class PhoneSelection
{
    public static function clean(array $contacts): array
    {
        if (count($contacts) > 100) throw new InvalidArgumentException('Chỉ chọn tối đa 100 liên hệ.');
        $kept = [];
        $removed = [];
        $seen = [];
        foreach ($contacts as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            if ($id < 1) throw new InvalidArgumentException('Contact ID không hợp lệ.');
            $phone = trim((string) ($contact['recipient_phone'] ?? ''));
            $reason = '';
            if ($phone === '') {
                $reason = 'MISSING_PHONE';
            } else {
                try {
                    $normalized = ZbsDevelopment::normalizePhone($phone);
                    if (isset($seen[$normalized])) $reason = 'SAME_NORMALIZED_PHONE';
                    else $seen[$normalized] = $id;
                } catch (InvalidArgumentException $error) {
                    $reason = 'INVALID_PHONE';
                }
            }
            if ($reason === '') {
                $contact['normalized_phone'] = $normalized;
                $kept[] = $contact;
            } else {
                $removed[] = ['id' => $id, 'name' => (string) ($contact['name'] ?? ''),
                    'phone' => $phone, 'reason' => $reason]
                    + ($reason === 'SAME_NORMALIZED_PHONE' ? ['duplicate_of_contact_id' => $seen[$normalized]] : []);
            }
        }
        return ['contacts' => $kept, 'removed' => $removed,
            'counts' => ['kept' => count($kept), 'removed' => count($removed)]];
    }
}
