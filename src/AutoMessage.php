<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use RuntimeException;

final class Config
{
    public static function assertOffline(): void
    {
        $enabled = strtolower((string) (getenv('AUTOMSG_ENABLED') ?: 'false'));
        $dryRun = strtolower((string) (getenv('AUTOMSG_DRY_RUN') ?: 'true'));
        $provider = strtolower((string) (getenv('AUTOMSG_PROVIDER_MODE') ?: 'mock'));
        if ($enabled !== 'false' || $dryRun !== 'true' || $provider !== 'mock') {
            throw new RuntimeException('BLOCKED: this demo accepts only AUTOMSG_ENABLED=false, AUTOMSG_DRY_RUN=true, AUTOMSG_PROVIDER_MODE=mock');
        }
    }
}

final class SyntheticCrmAdapter
{
    private array $contacts;
    private array $templates;

    public function __construct(string $fixtureDir)
    {
        $this->contacts = self::readJson($fixtureDir . '/zalo_contacts.synthetic.json');
        $this->templates = self::readJson($fixtureDir . '/templates.synthetic.json');
    }

    private static function readJson(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid synthetic fixture');
        }
        return $data;
    }

    public function contact(string $id): ?array
    {
        foreach ($this->contacts as $contact) {
            if (($contact['id'] ?? '') === $id) {
                return $contact;
            }
        }
        return null;
    }

    public function template(string $id): ?array
    {
        return $this->templates[$id] ?? null;
    }
}

final class JsonOutbox
{
    public function __construct(private string $path)
    {
    }

    public function transact(callable $callback): mixed
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create outbox directory');
        }
        $handle = fopen($this->path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Cannot lock outbox');
        }
        try {
            rewind($handle);
            $raw = stream_get_contents($handle);
            $state = $raw === '' ? ['messages' => [], 'audit' => []] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $result = $callback($state);
            $encoded = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $encoded . PHP_EOL);
            fflush($handle);
            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function read(): array
    {
        return $this->transact(static fn (array &$state): array => $state);
    }
}

interface Provider
{
    public function send(array $message, string $simulation): array;
}

final class MockZaloProvider implements Provider
{
    public function send(array $message, string $simulation): array
    {
        if ($simulation === 'timeout' || $simulation === 'rate_limit') {
            return ['status' => 'RETRY_PENDING', 'reason' => strtoupper($simulation)];
        }
        if ($simulation === 'permanent_fail') {
            return ['status' => 'MOCK_FAILED', 'reason' => 'MOCK_PERMANENT_FAILURE'];
        }
        return ['status' => 'MOCK_SENT', 'reason' => 'MOCK_ACK_ONLY'];
    }
}

final class Engine
{
    public function __construct(
        private SyntheticCrmAdapter $crm,
        private JsonOutbox $outbox,
        private Provider $provider
    ) {
        Config::assertOffline();
    }

    public static function render(string $body, array $params): string
    {
        return preg_replace_callback('/{{([a-z_]+)}}/', static function (array $match) use ($params): string {
            $key = $match[1];
            if (!array_key_exists($key, $params) || !is_scalar($params[$key]) || trim((string) $params[$key]) === '') {
                throw new RuntimeException('INVALID_TEMPLATE_PARAMETER:' . $key);
            }
            $value = (string) $params[$key];
            if (strlen($value) > 250) {
                throw new RuntimeException('INVALID_TEMPLATE_PARAMETER_LENGTH:' . $key);
            }
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }, $body);
    }

    public function process(array $event, string $simulation = 'success', ?int $now = null): array
    {
        Config::assertOffline();
        $now ??= time();
        foreach (['id', 'contact_id', 'template_id', 'scope', 'params'] as $field) {
            if (!isset($event[$field])) {
                throw new RuntimeException('INVALID_EVENT:' . $field);
            }
        }
        if (!preg_match('/^SYN-EVT-[A-Za-z0-9-]{1,64}$/', (string) $event['id']) || !is_array($event['params'])) {
            throw new RuntimeException('INVALID_EVENT_ID_OR_PARAMS');
        }
        $contact = $this->crm->contact((string) $event['contact_id']);
        $template = $this->crm->template((string) $event['template_id']);
        $key = hash('sha256', $event['id'] . '|' . $event['contact_id'] . '|' . $event['template_id']);
        return $this->outbox->transact(function (array &$state) use ($event, $contact, $template, $key, $simulation, $now): array {
            if (isset($state['messages'][$key])) {
                return ['status' => 'DUPLICATE', 'id' => $key, 'original_status' => $state['messages'][$key]['status']];
            }
            $reason = null;
            if ($contact === null || !preg_match('/^SYN-[0-9]{3}$/', (string) ($contact['id'] ?? ''))) {
                $reason = 'SYNTHETIC_CONTACT_REQUIRED';
            } elseif (!preg_match('/^TEST_ZALO_UID_[0-9]{3}$/', (string) ($contact['recipient'] ?? ''))) {
                $reason = 'TEST_UID_REQUIRED';
            } elseif (!empty($contact['opted_out'])) {
                $reason = 'OPTED_OUT';
            } elseif (!in_array($event['scope'], $contact['consent'] ?? [], true)) {
                $reason = 'CONSENT_MISSING';
            } elseif ($template === null || ($template['scope'] ?? null) !== $event['scope'] || empty($template['approved_mock'])) {
                $reason = 'MOCK_TEMPLATE_OR_POLICY_BLOCKED';
            }
            $record = [
                'id' => $key,
                'event_id' => $event['id'],
                'channel' => 'zalo',
                'contact_id' => $event['contact_id'],
                'recipient' => $contact['recipient'] ?? null,
                'template_id' => $event['template_id'],
                'classification' => $template['classification'] ?? null,
                'status' => 'BLOCKED',
                'reason' => $reason,
                'content' => null,
                'attempts' => 0,
                'next_retry_at' => null,
                'created_at' => gmdate('c', $now),
                'updated_at' => gmdate('c', $now),
            ];
            if ($reason === null) {
                $sameDay = 0;
                foreach ($state['messages'] as $prior) {
                    if (($prior['recipient'] ?? null) === $record['recipient']
                        && substr($prior['created_at'], 0, 10) === gmdate('Y-m-d', $now)
                        && in_array($prior['status'], ['MOCK_SENT', 'RETRY_PENDING'], true)) {
                        $sameDay++;
                    }
                }
                if ($sameDay >= 3) {
                    $record['reason'] = 'LOCAL_RATE_LIMIT';
                } else {
                    try {
                        $record['content'] = self::render((string) $template['body'], array_merge($event['params'], ['full_name' => $contact['full_name']]));
                        $reply = $this->provider->send($record, $simulation);
                        $record['status'] = $reply['status'];
                        $record['reason'] = $reply['reason'];
                        $record['attempts'] = 1;
                        if ($record['status'] === 'RETRY_PENDING') {
                            $record['next_retry_at'] = gmdate('c', $now + 60);
                        }
                    } catch (RuntimeException $error) {
                        $record['reason'] = $error->getMessage();
                    }
                }
            }
            $state['messages'][$key] = $record;
            $state['audit'][] = [
                'id' => $key, 'at' => gmdate('c', $now), 'status' => $record['status'],
                'reason' => $record['reason'], 'attempt' => $record['attempts'],
            ];
            return $record;
        });
    }

    public function retryPending(?int $now = null): array
    {
        Config::assertOffline();
        $now ??= time();
        return $this->outbox->transact(function (array &$state) use ($now): array {
            $changed = [];
            foreach ($state['messages'] as $key => &$record) {
                if ($record['status'] !== 'RETRY_PENDING' || strtotime((string) $record['next_retry_at']) > $now) {
                    continue;
                }
                $record['attempts']++;
                $record['updated_at'] = gmdate('c', $now);
                if ($record['attempts'] >= 3) {
                    $record['status'] = 'MOCK_FAILED';
                    $record['reason'] = 'RETRY_EXHAUSTED';
                    $record['next_retry_at'] = null;
                } else {
                    $reply = $this->provider->send($record, 'success');
                    $record['status'] = $reply['status'];
                    $record['reason'] = 'MOCK_RETRY_ACK_ONLY';
                    $record['next_retry_at'] = null;
                }
                $state['audit'][] = [
                    'id' => $key, 'at' => gmdate('c', $now), 'status' => $record['status'],
                    'reason' => $record['reason'], 'attempt' => $record['attempts'],
                ];
                $changed[] = $record;
            }
            unset($record);
            return $changed;
        });
    }
}
