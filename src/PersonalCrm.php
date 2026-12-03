<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use RuntimeException;

final class PersonalBridgeException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $definiteRejection = false,
        public readonly string $reason = 'BRIDGE_ERROR')
    {
        parent::__construct($message);
    }
}

/** Local-only, authenticated PHP client for the separate zca-js process. */
final class PersonalCrm
{
    public const MAX_SEND = 3;
    public const MAX_CAMPAIGN_BATCH = 100;
    private const MAX_LEGACY_ALLOWLIST = 50;

    public static function load(string $file): ?array
    {
        if (!is_file($file)) return null;
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || !is_int($data['port'] ?? null) || $data['port'] < 1024 || $data['port'] > 65535
            || !is_string($data['secret'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $data['secret'])
            || (isset($data['allowed_contact_ids']) && !is_array($data['allowed_contact_ids']))
            || !is_bool($data['send_enabled'] ?? null)) {
            throw new RuntimeException('Cấu hình Zalo cá nhân local không hợp lệ.');
        }
        return $data;
    }

    public static function request(array $config, string $path, array $input = []): array
    {
        $allowed = [
            'status', 'login', 'qr', 'resolve', 'send', 'receipt', 'disconnect',
            'friend-request', 'friend-request-status', 'send-batch', 'inbox'
        ];
        if (!in_array($path, $allowed, true)) {
            throw new InvalidArgumentException('Đường dẫn bridge không hợp lệ.');
        }
        if (!function_exists('curl_init')) throw new PersonalBridgeException('PHP cURL chưa bật.', false, 'CURL_MISSING');
        $handle = curl_init('http://127.0.0.1:' . $config['port'] . '/' . $path);
        if ($handle === false) throw new PersonalBridgeException('Không thể mở kết nối bridge local.', false, 'OFFLINE');

        // Zalo lookups and friend requests can take longer than local status checks.
        // Keep each request bounded so one slow recipient cannot hold the full campaign.
        $timeout = match ($path) {
            'resolve', 'friend-request-status' => 25,
            'friend-request' => 45,
            'send', 'send-batch' => 60,
            default => 8
        };
        $maxBytes = in_array($path, ['qr', 'inbox', 'send-batch'], true) ? 150000 : 8192;

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $config['secret']
            ]
        ]);
        $raw = curl_exec($handle);
        $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($handle);
        curl_close($handle);

        if (!is_string($raw) || strlen($raw) > $maxBytes || $code < 200 || $code >= 300) {
            $providerError = is_string($raw) && strlen($raw) <= 8192 ? json_decode($raw, true) : null;
            $providerCode = is_array($providerError) ? ($providerError['error'] ?? null) : null;
            $reason = match (true) {
                $curlError === CURLE_COULDNT_CONNECT => 'OFFLINE',
                $curlError === CURLE_OPERATION_TIMEDOUT => 'TIMEOUT',
                $code === 503 && $providerCode === 'NOT_CONNECTED' => 'NOT_CONNECTED',
                $code === 403 && $providerCode === 'SEND_DISABLED' => 'SEND_DISABLED',
                $code === 401 => 'UNAUTHORIZED',
                $code === 409 => 'BUSY',
                default => 'BRIDGE_ERROR'
            };
            throw new PersonalBridgeException(
                'Dịch vụ Zalo cá nhân chưa sẵn sàng hoặc từ chối yêu cầu.',
                is_string($raw) && $code >= 400 && $code < 500,
                $reason
            );
        }
        $result = json_decode($raw, true);
        if (!is_array($result)) throw new PersonalBridgeException('Phản hồi bridge không hợp lệ.');
        return $result;
    }

    public static function prepare(array $contacts, string $body, callable $resolve, bool $allowStranger = false): array
    {
        $body = AdminDraft::body($body);
        if (!$contacts || count($contacts) > self::MAX_SEND) {
            throw new InvalidArgumentException('Zalo cá nhân local chỉ thử tối đa 3 liên hệ mỗi lần.');
        }
        $seen = []; $messages = []; $skipped = [];
        foreach ($contacts as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            $normalized = (string) ($contact['normalized_phone'] ?? '');
            $content = str_replace('{{full_name}}', (string) ($contact['name'] ?? ''), $body);
            $reason = '';
            if ($normalized === '') $reason = 'INVALID_PHONE';
            elseif (isset($seen[$normalized])) $reason = 'DUPLICATE_PHONE';
            elseif (mb_strlen($content, 'UTF-8') > 2000) $reason = 'INVALID_CONTENT';
            else {
                $seen[$normalized] = true;
                $phone = '0' . substr($normalized, 2);
                $resolved = $resolve($phone, $allowStranger);
                if (($resolved['status'] ?? null) !== 'READY') {
                    $reason = (string) ($resolved['status'] ?? 'LOOKUP_FAILED');
                }
            }
            if ($reason !== '') { $skipped[] = ['id' => $id, 'reason' => $reason]; continue; }
            $messages[] = [
                'id' => $id,
                'name' => (string) $contact['name'],
                'phone' => $phone,
                'recipient_phone' => (string) $contact['recipient_phone'],
                'normalized_phone' => $normalized,
                'content' => $content,
                'status' => 'READY',
                'is_friend' => $resolved['is_friend'] ?? true
            ];
        }
        return ['messages' => $messages, 'skipped' => $skipped];
    }

    /** Prepares audience for campaign snapshot (up to MAX_CAMPAIGN_BATCH). */
    public static function prepareCampaign(array $contacts, string $body, callable $resolve, bool $allowStranger = false, int $limit = self::MAX_CAMPAIGN_BATCH): array
    {
        $body = AdminDraft::body($body);
        if (!$contacts || count($contacts) > $limit) {
            throw new InvalidArgumentException("Chiến dịch Zalo cá nhân tối đa {$limit} liên hệ mỗi lần.");
        }
        $seen = []; $messages = []; $skipped = [];
        foreach ($contacts as $contact) {
            $id = (int) ($contact['id'] ?? 0);
            $normalized = (string) ($contact['normalized_phone'] ?? '');
            $content = str_replace('{{full_name}}', (string) ($contact['name'] ?? ''), $body);
            $reason = '';
            if ($normalized === '') $reason = 'INVALID_PHONE';
            elseif (isset($seen[$normalized])) $reason = 'DUPLICATE_PHONE';
            elseif (mb_strlen($content, 'UTF-8') > 2000) $reason = 'INVALID_CONTENT';
            else {
                $seen[$normalized] = true;
                $phone = '0' . substr($normalized, 2);
                $resolved = $resolve($phone, $allowStranger);
                if (($resolved['status'] ?? null) !== 'READY') {
                    $reason = (string) ($resolved['status'] ?? 'LOOKUP_FAILED');
                }
            }
            if ($reason !== '') { $skipped[] = ['id' => $id, 'reason' => $reason]; continue; }
            $messages[] = [
                'id' => $id,
                'name' => (string) $contact['name'],
                'phone' => $phone,
                'recipient_phone' => (string) $contact['recipient_phone'],
                'normalized_phone' => $normalized,
                'content' => $content,
                'status' => 'READY',
                'is_friend' => $resolved['is_friend'] ?? true
            ];
        }
        return ['messages' => $messages, 'skipped' => $skipped];
    }

    public static function sendFriendRequest(array $config, string $phone, string $msg = ''): array
    {
        return self::request($config, 'friend-request', ['phone' => $phone, 'msg' => $msg]);
    }

    public static function getFriendRequestStatus(array $config, string $phone): array
    {
        return self::request($config, 'friend-request-status', ['phone' => $phone]);
    }

    public static function getInbox(array $config, int $limit = 50): array
    {
        return self::request($config, 'inbox', ['limit' => $limit]);
    }

    public static function sendBatch(array $config, array $items, int $delayMs = 3000, bool $allowStranger = false): array
    {
        return self::request($config, 'send-batch', [
            'items' => $items,
            'delay_ms' => $delayMs,
            'allow_stranger' => $allowStranger
        ]);
    }

    public static function fingerprint(array $messages, string $accountId): string
    {
        return hash('sha256', json_encode([$accountId, $messages], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Read the local test allowlist, separately from the bridge secret. */
    public static function allowlist(string $file, ?string $accountId = null): array
    {
        if (!is_file($file)) return [];
        $handle = fopen($file, 'r');
        if ($handle === false) throw new RuntimeException('Không đọc được danh sách thử local.');
        if (!flock($handle, LOCK_SH)) { fclose($handle); throw new RuntimeException('Không khóa được danh sách thử local.'); }
        try { $raw = stream_get_contents($handle); }
        finally { flock($handle, LOCK_UN); fclose($handle); }
        if (!is_string($raw)) throw new RuntimeException('Không đọc được danh sách thử local.');
        $data = json_decode($raw, true);
        $ids = $data['contact_ids'] ?? null;
        if (!is_array($ids) || count($ids) > self::MAX_LEGACY_ALLOWLIST) {
            throw new RuntimeException('Danh sách thử Zalo cá nhân không hợp lệ.');
        }
        if ($accountId !== null && ($data['account_id'] ?? null) !== $accountId) return [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) throw new RuntimeException('Danh sách thử Zalo cá nhân không hợp lệ.');
        }
        return array_values(array_unique($ids));
    }

    public static function changeAllowlist(string $file, array $ids, bool $add, ?string $accountId = null): array
    {
        if (!$ids || count($ids) > self::MAX_LEGACY_ALLOWLIST) throw new InvalidArgumentException('Chọn từ 1 đến 50 Contact.');
        if ($add && (!is_string($accountId) || !preg_match('/^[0-9]{5,30}$/D', $accountId))) {
            throw new InvalidArgumentException('Chưa xác định tài khoản Zalo cá nhân.');
        }
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Không tạo được thư mục dữ liệu local.');
        }
        $handle = fopen($file, 'c+');
        if ($handle === false) throw new RuntimeException('Không mở được danh sách thử local.');
        if (!flock($handle, LOCK_EX)) { fclose($handle); throw new RuntimeException('Không khóa được danh sách thử local.'); }
        try {
            rewind($handle);
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new RuntimeException('Không đọc được danh sách thử local.');
            $data = trim($raw) === '' ? ['contact_ids' => []] : json_decode($raw, true);
            if (!is_array($data) || !is_array($data['contact_ids'] ?? null)) {
                throw new RuntimeException('Danh sách thử local không hợp lệ.');
            }
            $storedAccount = is_string($data['account_id'] ?? null) ? $data['account_id'] : null;
            $current = $add && $storedAccount !== $accountId ? [] : self::validIds($data['contact_ids']);
            $next = $add ? array_values(array_unique(array_merge($current, $ids)))
                : array_values(array_diff($current, $ids));
            if (count($next) > self::MAX_LEGACY_ALLOWLIST) throw new InvalidArgumentException('Danh sách cho phép chỉ chứa tối đa 50 Contact.');
            $json = json_encode(['account_id' => $add ? $accountId : $storedAccount,
                'contact_ids' => $next, 'updated_at' => gmdate('c')], JSON_THROW_ON_ERROR) . PHP_EOL;
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new RuntimeException('Không lưu được danh sách thử local.');
            }
            return $next;
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    private static function validIds(array $ids): array
    {
        if (count($ids) > self::MAX_LEGACY_ALLOWLIST) throw new RuntimeException('Danh sách thử local không hợp lệ.');
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) throw new RuntimeException('Danh sách thử local không hợp lệ.');
        }
        return array_values(array_unique($ids));
    }
}
