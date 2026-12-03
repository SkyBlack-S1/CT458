<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;

require_once __DIR__ . '/CampaignQueue.php';
require_once __DIR__ . '/ZbsCrm.php';

/** Processes one claimed job with the existing ZBS adapter. Transport is injected for tests. */
final class CampaignZbsWorker
{
    public function __construct(private CampaignQueue $queue, private string $stateFile) {}

    /** @param callable(string,string,array):array $transport */
    public function runOne(string $campaignId, array $config, callable $transport): ?array
    {
        $job = $this->queue->claim($campaignId);
        if ($job === null) return null;
        $result = [];
        try {
            $prepared = ZbsCrm::prepare($config, [[
                'id' => $job['contact_id'], 'name' => $job['contact_name'],
                'recipient_phone' => $job['normalized_phone'],
            ]], $job['template_id'])[0];
            if ($prepared['normalized_phone'] !== $job['normalized_phone']
                || $prepared['template_data'] !== $job['template_data']) {
                throw new InvalidArgumentException('Snapshot không còn khớp cấu hình.');
            }
            $prepared['tracking_id'] = $job['tracking_id'];
            $result = ZbsCrm::dispatch($config, [$prepared], $job['template_id'], $this->stateFile,
                $transport, $campaignId)[0];
        } catch (InvalidArgumentException $error) {
            $result = ['status' => 'SKIPPED_CONFIGURATION'];
        } catch (\Throwable $error) {
            // A transport or storage failure may have happened after the remote request.
            $result = ['status' => 'UNKNOWN_OUTCOME'];
        }
        $this->queue->complete($job['recipient_id'], $job['tracking_id'], $result);
        return ['recipient_id' => $job['recipient_id'], 'contact_id' => $job['contact_id'],
            'status' => $result['status']]
            + (isset($result['message_id']) ? ['message_id' => $result['message_id']] : [])
            + (isset($result['error_code']) ? ['error_code' => $result['error_code']] : []);
    }
}
