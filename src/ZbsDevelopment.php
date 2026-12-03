<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use RuntimeException;

/** Single-recipient ZBS development-mode connector. It cannot run in normal sending mode. */
final class ZbsDevelopment
{
    public const ENDPOINT = 'https://business.openapi.zalo.me/message/template';

    public static function checkConfig(array $config): array
    {
        $missing = [];
        foreach (['oa_id', 'app_id', 'access_token', 'template_id', 'admin_phone'] as $key) {
            if (!isset($config[$key]) || $config[$key] === '' || $config[$key] === []
                || (is_string($config[$key]) && (str_starts_with($config[$key], 'YOUR_') || str_starts_with($config[$key], 'PASTE_')))) {
                $missing[] = $key;
            }
        }
        if (!isset($config['template_data']) || !is_array($config['template_data'])) {
            $missing[] = 'template_data';
        }
        foreach (['recipient_is_oa_or_app_admin', 'recipient_consented', 'template_approved_for_phone', 'environment_authorized_for_one_test'] as $key) {
            if (($config[$key] ?? null) !== true) {
                $missing[] = $key;
            }
        }
        return $missing;
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s().-]/', '', trim($phone));
        // CRM imports sometimes omit the domestic trunk prefix. Add it only for
        // a nine-digit mobile shape, then apply the same strict validation below.
        if (preg_match('/^(3|5|7|8|9)[0-9]{8}$/D', $phone)) {
            $phone = '0' . $phone;
        }
        if (preg_match('/^0(3|5|7|8|9)[0-9]{8}$/D', $phone)) {
            return '84' . substr($phone, 1);
        }
        if (preg_match('/^\+?84(3|5|7|8|9)[0-9]{8}$/D', $phone)) {
            return ltrim($phone, '+');
        }
        throw new InvalidArgumentException('Số admin phải là số di động Việt Nam hợp lệ.');
    }

    public static function payload(array $config, string $trackingId): array
    {
        $missing = self::checkConfig($config);
        if ($missing) {
            throw new InvalidArgumentException('Thiếu hoặc chưa xác nhận cấu hình: ' . implode(', ', $missing));
        }
        $templateId = (string) $config['template_id'];
        $token = (string) $config['access_token'];
        if (strlen($token) < 16 || str_contains($token, "\r") || str_contains($token, "\n")
            || str_starts_with($token, 'PASTE_') || str_starts_with($token, 'YOUR_')) {
            throw new InvalidArgumentException('Access token không hợp lệ hoặc vẫn là placeholder.');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $templateId) || str_starts_with($templateId, 'YOUR_')) {
            throw new InvalidArgumentException('Template ID không hợp lệ.');
        }
        if (!preg_match('/^[A-Za-z0-9]{1,48}$/D', $trackingId)) {
            throw new InvalidArgumentException('Tracking ID không hợp lệ.');
        }
        if (!is_array($config['template_data']) || (count($config['template_data']) > 0 && array_is_list($config['template_data'])) || count($config['template_data']) > 30) {
            throw new InvalidArgumentException('template_data phải là object chứa tham số của mẫu đã duyệt.');
        }
        foreach ($config['template_data'] as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $name)
                || str_starts_with($name, 'YOUR_') || (!is_string($value) && !is_int($value))
                || str_starts_with((string) $value, 'TEST_VALUE_') || mb_strlen((string) $value, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Tên hoặc giá trị tham số của mẫu không hợp lệ.');
            }
        }
        return [
            'mode' => 'development',
            'phone' => self::normalizePhone((string) $config['admin_phone']),
            'template_id' => $templateId,
            'template_data' => (object) $config['template_data'],
            'tracking_id' => $trackingId,
        ];
    }

    /** @param callable(string,string,array):array $transport */
    public static function send(array $config, callable $transport): array
    {
        $trackingId = bin2hex(random_bytes(16));
        $payload = self::payload($config, $trackingId);
        $token = (string) $config['access_token'];
        // This call is the sole point that may create a real message.
        $reply = $transport(self::ENDPOINT, $token, $payload);
        if (!isset($reply['http_status'], $reply['body']) || !is_int($reply['http_status']) || !is_array($reply['body'])
            || $reply['http_status'] === 0 || !array_key_exists('error', $reply['body'])) {
            return ['status' => 'UNKNOWN_OUTCOME', 'tracking_id' => $trackingId];
        }
        $body = $reply['body'];
        if (($body['error'] ?? null) === 0) {
            if ($reply['http_status'] >= 200 && $reply['http_status'] < 300 && !empty($body['data']['msg_id'])) {
                return ['status' => 'API_ACCEPTED', 'tracking_id' => $trackingId,
                    'message_id' => (string) $body['data']['msg_id']];
            }
            return ['status' => 'UNKNOWN_OUTCOME', 'tracking_id' => $trackingId];
        }
        $error = $body['error'];
        if ((is_int($error) || (is_string($error) && preg_match('/^-?[0-9]+$/D', $error))) && (int) $error !== 0) {
            return ['status' => 'API_REJECTED', 'tracking_id' => $trackingId,
                'http_status' => $reply['http_status'], 'error_code' => (string) $error];
        }
        return ['status' => 'UNKNOWN_OUTCOME', 'tracking_id' => $trackingId];
    }

    public static function curlTransport(string $url, string $token, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension chưa được bật.');
        }
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Không khởi tạo được HTTPS client.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'access_token: ' . $token],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        $raw = curl_exec($handle);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        // A timed-out request may already have reached Zalo: never retry it automatically.
        if (!is_string($raw) || strlen($raw) > 100000) {
            return ['http_status' => $httpStatus, 'body' => []];
        }
        $body = json_decode($raw, true);
        return ['http_status' => $httpStatus, 'body' => is_array($body) ? $body : []];
    }
}

/** One real development-mode attempt per OA/App/template/admin per UTC day. */
final class ZbsDevelopmentGate
{
    public static function sendOnce(array $config, callable $transport, string $stateFile): array
    {
        ZbsDevelopment::payload($config, 'LOCALCHECK1');
        $directory = dirname($stateFile);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Không tạo được thư mục trạng thái thử nghiệm.');
        }
        $handle = fopen($stateFile, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Không khóa được trạng thái thử nghiệm.');
        }
        try {
            $key = hash('sha256', gmdate('Y-m-d') . '|' . (string) $config['oa_id'] . '|'
                . (string) $config['app_id'] . '|' . (string) $config['template_id'] . '|'
                . ZbsDevelopment::normalizePhone((string) $config['admin_phone']));
            rewind($handle);
            $previous = json_decode((string) stream_get_contents($handle), true);
            // A definitive API rejection did not create a message, so a later
            // explicit retry is safe after the reported issue is corrected.
            if (is_array($previous) && ($previous['key'] ?? null) === $key
                && ($previous['status'] ?? null) !== 'API_REJECTED') {
                throw new InvalidArgumentException('Đã thử mẫu này cho admin hôm nay. Hãy đối soát kết quả trước khi thử lại.');
            }
            $state = ['key' => $key, 'attempted_at' => gmdate('c'), 'status' => 'ATTEMPTED'];
            self::write($handle, $state);
            try {
                $result = ZbsDevelopment::send($config, $transport);
                $state['status'] = $result['status'];
                $state['tracking_id'] = $result['tracking_id'];
                if (isset($result['message_id'])) $state['message_id'] = $result['message_id'];
                if (isset($result['error_code'])) $state['error_code'] = $result['error_code'];
                self::write($handle, $state);
                return $result;
            } catch (\Throwable $error) {
                $state['status'] = 'UNKNOWN_OUTCOME';
                self::write($handle, $state);
                throw new RuntimeException('Không nhận được kết quả chắc chắn. Đối soát trên Zalo trước khi thử lại.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function write($handle, array $state): void
    {
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($handle);
        ftruncate($handle, 0);
        if (fwrite($handle, $encoded . PHP_EOL) === false || !fflush($handle)) {
            throw new RuntimeException('Không ghi được trạng thái thử nghiệm.');
        }
    }
}
