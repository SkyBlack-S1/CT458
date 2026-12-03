<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use Throwable;

require_once __DIR__ . '/CampaignQueue.php';
require_once __DIR__ . '/PersonalCrm.php';

/** Processes claimed jobs for personal Zalo campaigns via the zca-js local bridge. */
final class CampaignPersonalWorker
{
    public function __construct(private object $queue) {}

    /**
     * @param callable(array,string,array):array $transport
     */
    public function runOne(string $campaignId, array $config, ?callable $transport = null): ?array
    {
        $transport ??= [PersonalCrm::class, 'request'];
        $job = $this->queue->claim($campaignId);
        if ($job === null) return null;

        $recipientId = (int) $job['recipient_id'];
        $trackingId = (string) $job['tracking_id'];
        $normalized = (string) $job['normalized_phone'];
        $phone = '0' . substr($normalized, 2);

        $templateData = $job['template_data'];
        $body = is_array($templateData) ? ($templateData['body'] ?? '') : (string) $templateData;
        $allowStranger = is_array($templateData) && (($templateData['allow_stranger'] ?? false) === true);

        if ($body === '') {
            $this->queue->complete($recipientId, $trackingId, ['status' => 'SKIPPED_CONFIGURATION']);
            return ['recipient_id' => $recipientId, 'contact_id' => $job['contact_id'], 'status' => 'SKIPPED_CONFIGURATION'];
        }

        // A retry of this queued job keeps the same key, while a new campaign is
        // an explicit new send even if its recipient and content are identical.
        $key = hash('sha256', ($config['account_id'] ?? 'personal') . '|' . $campaignId
            . '|' . $trackingId . '|' . $phone . '|' . $body);
        $result = [];

        try {
            $sent = $transport($config, 'send', [
                'phone' => $phone,
                'body' => $body,
                'key' => $key,
                'allow_stranger' => $allowStranger
            ]);

            $bridgeStatus = (string) ($sent['status'] ?? 'UNKNOWN_OUTCOME');
            if ($bridgeStatus === 'API_ACCEPTED') {
                $result = [
                    'status' => 'API_ACCEPTED',
                    'message_id' => isset($sent['message_id']) ? (string) $sent['message_id'] : null
                ];
            } elseif ($bridgeStatus === 'ALREADY_ATTEMPTED') {
                $previous = (string) ($sent['previous_status'] ?? '');
                if ($previous === 'API_ACCEPTED' && is_string($sent['message_id'] ?? null)) {
                    $result = ['status' => 'SKIPPED_DUPLICATE', 'message_id' => $sent['message_id']];
                } elseif (in_array($previous, ['STRANGER_BLOCKED', 'NOT_FRIEND', 'NOT_FOUND', 'LOOKUP_FAILED'], true)) {
                    $result = ['status' => 'API_REJECTED', 'error_code' => $previous];
                } else {
                    $result = ['status' => 'UNKNOWN_OUTCOME'];
                }
            } elseif (in_array($bridgeStatus, ['STRANGER_BLOCKED', 'NOT_FRIEND', 'NOT_FOUND', 'LOOKUP_FAILED', 'BUSY'], true)) {
                $result = [
                    'status' => 'API_REJECTED',
                    'error_code' => $bridgeStatus
                ];
            } else {
                $result = ['status' => 'UNKNOWN_OUTCOME'];
            }
        } catch (PersonalBridgeException $error) {
            $result = ['status' => 'UNKNOWN_OUTCOME', 'error_code' => 'BRIDGE_ERROR'];
            if ($error->definiteRejection) {
                try {
                    $receipt = $transport($config, 'receipt', ['key' => $key]);
                    $receiptStatus = $receipt['status'] ?? null;
                    if ($receiptStatus === 'NOT_ATTEMPTED') {
                        $result = ['status' => 'API_REJECTED', 'error_code' => 'NOT_SENT'];
                    } elseif ($receiptStatus === 'API_ACCEPTED' && is_string($receipt['message_id'] ?? null)) {
                        $result = ['status' => 'API_ACCEPTED', 'message_id' => $receipt['message_id']];
                    }
                } catch (Throwable $ignored) {
                    // Keep UNKNOWN_OUTCOME if the journal cannot be checked.
                }
            }
        } catch (Throwable $error) {
            $result = ['status' => 'UNKNOWN_OUTCOME', 'error_code' => 'WORKER_EXCEPTION'];
        }

        $this->queue->complete($recipientId, $trackingId, $result);

        return [
            'recipient_id' => $recipientId,
            'contact_id' => $job['contact_id'],
            'status' => $result['status']
        ] + (isset($result['message_id']) ? ['message_id' => $result['message_id']] : [])
          + (isset($result['error_code']) ? ['error_code' => $result['error_code']] : []);
    }
}
