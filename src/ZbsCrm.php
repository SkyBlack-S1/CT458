<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use RuntimeException;

/** Local CRM integration for approved ZBS phone templates. */
final class ZbsCrm
{
    public const MAX_SEND = 8;

    public static function load(string $file): ?array
    {
        if (!is_file($file)) return null;
        $config = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($config)) throw new InvalidArgumentException('Cấu hình ZBS CRM phải là JSON object.');
        return $config;
    }

    public static function catalog(?array $config): array
    {
        $templates = [];
        foreach (is_array($config['templates'] ?? null) ? $config['templates'] : [] as $template) {
            if (!is_array($template)) continue;
            $id = (string) ($template['id'] ?? '');
            $label = (string) ($template['label'] ?? '');
            if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) && $label !== ''
                && ($template['approved_for_phone'] ?? false) === true) {
                $templates[] = ['id' => $id, 'label' => $label,
                    'unit_price_vnd' => self::unitPrice($template)];
            }
        }
        return ['ready' => self::ready($config), 'setup_error' => self::readinessError($config),
            'templates' => $templates, 'max_send' => self::MAX_SEND];
    }

    public static function ready(?array $config): bool
    {
        return self::readinessError($config) === null;
    }

    private static function unitPrice(array $template): ?int
    {
        $price = $template['unit_price_vnd'] ?? null;
        return is_int($price) && $price > 0 && $price <= 1000000 ? $price : null;
    }

    public static function estimateCost(array $config, string $templateId, int $readyCount): ?int
    {
        if ($readyCount < 0 || $readyCount > 10000) {
            throw new InvalidArgumentException('Số người nhận để ước tính phí không hợp lệ.');
        }
        foreach (self::catalog($config)['templates'] as $template) {
            if ($template['id'] === $templateId && $template['unit_price_vnd'] !== null) {
                return $readyCount * $template['unit_price_vnd'];
            }
        }
        return null;
    }

    public static function readinessError(?array $config): ?string
    {
        if (!$config) return 'Không tìm thấy cấu hình ZBS CRM local.';
        if (($config['enabled'] ?? false) !== true) return 'Cấu hình gửi ZBS CRM đang tắt (enabled=false).';
        if (!is_string($config['access_token'] ?? null) || strlen($config['access_token']) < 16
            || str_starts_with($config['access_token'], 'YOUR_')
            || str_starts_with($config['access_token'], 'PASTE_')
            || strpbrk($config['access_token'], "\r\n") !== false) {
            return 'Chưa điền OA access token hợp lệ trong automessage/local/zbs-crm.json.';
        }
        foreach (['oa_id', 'app_id'] as $key) {
            if (!is_string($config[$key] ?? null) || $config[$key] === ''
                || str_starts_with($config[$key], 'YOUR_') || str_starts_with($config[$key], 'PASTE_')) {
                return 'Thiếu OA ID hoặc App ID trong cấu hình ZBS CRM.';
            }
        }
        if (!is_array($config['allowed_contact_ids'] ?? null) || !$config['allowed_contact_ids']) {
            return 'Chưa có Contact ID được xác nhận trong allowed_contact_ids.';
        }
        foreach ($config['allowed_contact_ids'] as $id) {
            if (!is_int($id) || $id <= 0) return 'Danh sách allowed_contact_ids không hợp lệ.';
        }
        if (!is_array($config['templates'] ?? null) || !$config['templates']
            || !self::catalogTemplatesValid($config['templates'])) {
            return 'Cấu hình mẫu ZBS gửi qua số điện thoại không hợp lệ.';
        }
        return null;
    }

    private static function catalogTemplatesValid(array $templates): bool
    {
        foreach ($templates as $template) {
            if (!is_array($template) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string) ($template['id'] ?? ''))
                || ($template['approved_for_phone'] ?? false) !== true
                || !is_string($template['label'] ?? null) || trim($template['label']) === ''
                || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', (string) ($template['name_parameter'] ?? ''))
                || !is_int($template['name_max_chars'] ?? null) || $template['name_max_chars'] < 1
                || $template['name_max_chars'] > 100) return false;
        }
        return true;
    }

    public static function prepare(array $config, array $contacts, string $templateId): array
    {
        if ($issue = self::readinessError($config)) throw new InvalidArgumentException($issue);
        if (!$contacts || count($contacts) > self::MAX_SEND) {
            throw new InvalidArgumentException('Mỗi lần thử chỉ chọn từ 1 đến 8 liên hệ.');
        }
        $template = null;
        foreach ($config['templates'] as $candidate) {
            if ((string) $candidate['id'] === $templateId) { $template = $candidate; break; }
        }
        if (!$template) throw new InvalidArgumentException('Mẫu ZBS chưa được cấu hình hoặc chưa duyệt để gửi qua số điện thoại.');
        $allowed = array_map('intval', $config['allowed_contact_ids']);
        $result = [];
        $phones = [];
        foreach ($contacts as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            if ($id <= 0 || !in_array($id, $allowed, true)) {
                throw new InvalidArgumentException('Có liên hệ chưa được xác nhận trong danh sách thử nghiệm local.');
            }
            $name = trim((string) ($contact['name'] ?? ''));
            if ($name === '' || $name === '(Chưa có tên)' || mb_strlen($name, 'UTF-8') > $template['name_max_chars']) {
                throw new InvalidArgumentException('Có tên liên hệ trống hoặc dài hơn giới hạn tham số của mẫu.');
            }
            $phone = ZbsDevelopment::normalizePhone((string) ($contact['recipient_phone'] ?? ''));
            if (isset($phones[$phone])) throw new InvalidArgumentException('Hai liên hệ được chọn có cùng số nhận.');
            $phones[$phone] = true;
            $result[] = ['id' => $id, 'name' => $name,
                'recipient_phone' => (string) $contact['recipient_phone'], 'normalized_phone' => $phone,
                'template_data' => [$template['name_parameter'] => $name],
                'content' => 'Mẫu ZBS: ' . $template['label'] . ' · ' . $template['name_parameter'] . ': ' . $name,
                'status' => 'READY_TO_SEND'];
        }
        return $result;
    }

    /** Local-only preview of selected Contacts. Never calls a provider or writes send state. */
    public static function dryRun(array $config, array $contacts, string $templateId): array
    {
        if ($issue = self::readinessError($config)) throw new InvalidArgumentException($issue);
        if (!$contacts || count($contacts) > 100) throw new InvalidArgumentException('Dry Run cần từ 1 đến 100 liên hệ.');
        $known = array_column(self::catalog($config)['templates'], 'id');
        if (!in_array($templateId, $known, true)) throw new InvalidArgumentException('Mẫu ZBS chưa được duyệt.');
        $template = null;
        foreach ($config['templates'] as $candidate) {
            if ((string) $candidate['id'] === $templateId) { $template = $candidate; break; }
        }
        $allowed = array_map('intval', $config['allowed_contact_ids']);
        $seen = [];
        $items = [];
        $counts = ['READY' => 0, 'SKIPPED_DUPLICATE' => 0, 'NOT_ELIGIBLE' => 0];
        foreach ($contacts as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            $name = trim((string) ($contact['name'] ?? ''));
            $rawPhone = (string) ($contact['recipient_phone'] ?? '');
            $reason = '';
            $duplicateOf = null;
            if ($id <= 0 || !in_array($id, $allowed, true)) $reason = 'NOT_ALLOWLISTED';
            elseif ($name === '' || $name === '(Chưa có tên)' || mb_strlen($name, 'UTF-8') > $template['name_max_chars']) {
                $reason = 'INVALID_NAME';
            } elseif (trim($rawPhone) === '') $reason = 'MISSING_PHONE';
            if ($reason === '') {
                try {
                    $phone = ZbsDevelopment::normalizePhone($rawPhone);
                    // Keep this plan consistent with the existing send preparation gate.
                    self::prepare($config, [$contact], $templateId);
                    if (isset($seen[$phone])) {
                        $reason = 'SAME_NORMALIZED_PHONE';
                        $duplicateOf = $seen[$phone];
                    } else $seen[$phone] = $id;
                } catch (InvalidArgumentException $error) {
                    $reason = 'INVALID_PHONE';
                }
            }
            $status = $reason === '' ? 'READY'
                : ($reason === 'SAME_NORMALIZED_PHONE' ? 'SKIPPED_DUPLICATE' : 'NOT_ELIGIBLE');
            $counts[$status]++;
            $items[] = ['id' => $id, 'status' => $status, 'reason' => $reason]
                + ($duplicateOf === null ? [] : ['duplicate_of_contact_id' => $duplicateOf]);
        }
        return ['items' => $items, 'counts' => $counts, 'total' => count($items), 'sent' => false,
            'estimated_cost_vnd' => self::estimateCost($config, $templateId, $counts['READY'])];
    }

    /** Prepare only eligible recipients and report every Contact removed from this direct send. */
    public static function prepareSelection(array $config, array $contacts, string $templateId): array
    {
        $plan = self::dryRun($config, $contacts, $templateId);
        $ready = [];
        $skipped = [];
        foreach ($contacts as $index => $contact) {
            $item = $plan['items'][$index];
            if ($item['status'] === 'READY') $ready[] = $contact;
            else $skipped[] = ['id' => (int) $contact['id'], 'name' => (string) ($contact['name'] ?? ''),
                'phone' => (string) ($contact['recipient_phone'] ?? ''), 'reason' => $item['reason']]
                + (isset($item['duplicate_of_contact_id']) ? ['duplicate_of_contact_id' => $item['duplicate_of_contact_id']] : []);
        }
        return ['messages' => $ready ? self::prepare($config, $ready, $templateId) : [],
            'skipped' => $skipped, 'counts' => $plan['counts']];
    }

    public static function fingerprint(array $prepared, string $templateId): string
    {
        return hash('sha256', json_encode([$templateId, array_map(static fn(array $item): array => [
            $item['id'], $item['name'], $item['normalized_phone'], $item['template_data']
        ], $prepared)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function configFingerprint(array $config): string
    {
        return hash('sha256', json_encode([
            $config['oa_id'] ?? null, $config['app_id'] ?? null,
            $config['access_token'] ?? null, $config['templates'] ?? null,
            $config['allowed_contact_ids'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** @param callable(string,string,array):array $transport */
    public static function dispatch(array $config, array $prepared, string $templateId, string $stateFile,
        callable $transport, ?string $campaignId = null): array
    {
        if (!self::ready($config) || !$prepared || count($prepared) > self::MAX_SEND) {
            throw new InvalidArgumentException('Cấu hình hoặc danh sách gửi không hợp lệ.');
        }
        if ($campaignId !== null && !preg_match('/^[a-f0-9]{32}$/D', $campaignId)) {
            throw new InvalidArgumentException('Mã chiến dịch không hợp lệ.');
        }
        $directory = dirname($stateFile);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Không tạo được nhật ký gửi local.');
        }
        $handle = fopen($stateFile, 'c+');
        if ($handle === false) throw new RuntimeException('Không mở được nhật ký gửi.');
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Không khóa được nhật ký gửi.');
        }
        try {
            rewind($handle);
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new RuntimeException('Không đọc được nhật ký gửi.');
            $state = trim($raw) === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($state)) throw new RuntimeException('Nhật ký gửi không hợp lệ.');
            $results = [];
            foreach ($prepared as $item) {
                $key = self::journalKey($config, $templateId, $item['normalized_phone'], $campaignId);
                $previous = $state[$key]['status'] ?? null;
                if ($previous !== null && $previous !== 'API_REJECTED') {
                    $results[] = ['id' => $item['id'], 'status' => 'SKIPPED_DUPLICATE'];
                    continue;
                }
                $trackingId = $item['tracking_id'] ?? bin2hex(random_bytes(16));
                if (!is_string($trackingId) || !preg_match('/^[a-f0-9]{32}$/D', $trackingId)) {
                    throw new InvalidArgumentException('Tracking ID không hợp lệ.');
                }
                $state[$key] = ['contact_id' => $item['id'], 'template_id' => $templateId,
                    'phone_last4' => substr($item['normalized_phone'], -4), 'status' => 'ATTEMPTED',
                    'attempted_at' => gmdate('c'), 'tracking_id' => $trackingId];
                self::writeState($handle, $state);
                $payload = ['phone' => $item['normalized_phone'], 'template_id' => $templateId,
                    'template_data' => (object) $item['template_data'], 'tracking_id' => $trackingId];
                // No development mode: this is the normal ZBS phone API.
                try {
                    $reply = $transport(ZbsDevelopment::ENDPOINT, (string) $config['access_token'], $payload);
                    $result = self::classify($reply);
                } catch (\Throwable $error) {
                    $result = ['status' => 'UNKNOWN_OUTCOME'];
                }
                $state[$key]['status'] = $result['status'];
                if (isset($result['message_id'])) $state[$key]['message_id'] = $result['message_id'];
                if (isset($result['error_code'])) $state[$key]['error_code'] = $result['error_code'];
                self::writeState($handle, $state);
                $results[] = ['id' => $item['id'], 'status' => $result['status'], 'tracking_id' => $trackingId]
                    + (isset($result['message_id']) ? ['message_id' => $result['message_id']] : [])
                    + (isset($result['error_code']) ? ['error_code' => $result['error_code']] : []);
            }
            return $results;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public static function classify(mixed $reply): array
    {
        if (!is_array($reply) || !is_int($reply['http_status'] ?? null) || !is_array($reply['body'] ?? null)
            || !array_key_exists('error', $reply['body'])) return ['status' => 'UNKNOWN_OUTCOME'];
        $error = $reply['body']['error'];
        if ($reply['http_status'] >= 200 && $reply['http_status'] < 300 && $error === 0) {
            $id = $reply['body']['data']['msg_id'] ?? null;
            return is_string($id) && $id !== '' ? ['status' => 'API_ACCEPTED', 'message_id' => $id]
                : ['status' => 'UNKNOWN_OUTCOME'];
        }
        if ($reply['http_status'] >= 200 && $reply['http_status'] < 300
            && (is_int($error) || (is_string($error) && preg_match('/^-?[0-9]+$/D', $error))) && (int) $error !== 0) {
            return ['status' => 'API_REJECTED', 'error_code' => (string) $error];
        }
        return ['status' => 'UNKNOWN_OUTCOME'];
    }

    /** Read-only Zalo status lookup; never creates a new message. */
    public static function refreshStatuses(array $config, array $prepared, string $templateId, string $stateFile,
        callable $transport, ?string $campaignId = null): array
    {
        if (!self::ready($config) || !$prepared || count($prepared) > self::MAX_SEND) {
            throw new InvalidArgumentException('Cấu hình hoặc danh sách tra cứu không hợp lệ.');
        }
        if ($campaignId !== null && !preg_match('/^[a-f0-9]{32}$/D', $campaignId)) {
            throw new InvalidArgumentException('Mã chiến dịch không hợp lệ.');
        }
        if (!is_file($stateFile)) {
            return array_map(static fn(array $item): array => ['id' => $item['id'], 'status' => 'NOT_SENT'], $prepared);
        }
        $handle = fopen($stateFile, 'c+');
        if ($handle === false) throw new RuntimeException('Không mở được nhật ký gửi.');
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Không khóa được nhật ký gửi.');
        }
        try {
            rewind($handle);
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new RuntimeException('Không đọc được nhật ký gửi.');
            $state = trim($raw) === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($state)) throw new RuntimeException('Nhật ký gửi không hợp lệ.');
            $results = [];
            foreach ($prepared as $item) {
                $key = self::journalKey($config, $templateId, $item['normalized_phone'], $campaignId);
                $record = $state[$key] ?? null;
                if (!is_array($record)) {
                    $results[] = ['id' => $item['id'], 'status' => 'NOT_SENT'];
                    continue;
                }
                $status = (string) ($record['status'] ?? 'UNKNOWN_OUTCOME');
                $messageId = $record['message_id'] ?? null;
                if (in_array($status, ['API_ACCEPTED', 'PENDING_DELIVERY'], true) && is_string($messageId)
                    && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $messageId)) {
                    $url = 'https://business.openapi.zalo.me/message/status?message_id='
                        . rawurlencode($messageId) . '&phone=' . rawurlencode($item['normalized_phone']);
                    try {
                        $reply = $transport($url, (string) $config['access_token']);
                        if (is_array($reply) && ($reply['http_status'] ?? null) === 200
                            && ($reply['body']['error'] ?? null) === 0) {
                            $delivery = $reply['body']['data']['status'] ?? null;
                            if ($delivery === 1) $status = 'DELIVERED';
                            elseif ($delivery === 0) $status = 'PENDING_DELIVERY';
                            elseif ($delivery === -1) $status = 'MESSAGE_NOT_FOUND';
                        }
                    } catch (\Throwable $error) {
                        // Keep the previous state; a failed lookup is not a failed delivery.
                    }
                    if ($status !== $record['status']) {
                        $state[$key]['status'] = $status;
                        self::writeState($handle, $state);
                    }
                }
                $results[] = ['id' => $item['id'], 'status' => $status]
                    + (is_string($messageId) ? ['message_id' => $messageId] : [])
                    + (isset($record['error_code']) ? ['error_code' => (string) $record['error_code']] : []);
            }
            return $results;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public static function curlStatusTransport(string $url, string $token): array
    {
        if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL extension chưa được bật.');
        $handle = curl_init($url);
        if ($handle === false) throw new RuntimeException('Không khởi tạo được HTTPS client.');
        curl_setopt_array($handle, [CURLOPT_HTTPGET => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'access_token: ' . $token]]);
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        if (!is_string($raw) || strlen($raw) > 100000) return ['http_status' => $status, 'body' => []];
        $body = json_decode($raw, true);
        return ['http_status' => $status, 'body' => is_array($body) ? $body : []];
    }

    private static function journalKey(array $config, string $templateId, string $phone, ?string $campaignId): string
    {
        return $campaignId === null
            ? hash('sha256', $config['oa_id'] . '|' . $templateId . '|' . $phone)
            : hash('sha256', 'campaign|' . $campaignId . '|' . $config['oa_id'] . '|'
                . $templateId . '|' . $phone);
    }

    private static function writeState($handle, array $state): void
    {
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        rewind($handle);
        $data = $json . PHP_EOL;
        if (!ftruncate($handle, 0) || fwrite($handle, $data) !== strlen($data) || !fflush($handle)) {
            throw new RuntimeException('Không lưu được nhật ký gửi.');
        }
    }
}
