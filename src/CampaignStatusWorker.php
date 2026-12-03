<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

require_once __DIR__ . '/CampaignStore.php';
require_once __DIR__ . '/ZbsCrm.php';

/** Queries delivery status for accepted campaign messages; never sends a message. */
final class CampaignStatusWorker
{
    public function __construct(private CampaignStore $store, private string $stateFile) {}

    /** @param callable(string,string):array $transport */
    public function refresh(string $campaignId, array $config, callable $transport): array
    {
        $results = [];
        $queue = $this->store->queue();
        foreach ($this->store->deliveryCandidates($campaignId) as $candidate) {
            $lookup = ZbsCrm::refreshStatuses($config, [[
                'id' => (int) $candidate['contact_id'],
                'normalized_phone' => $candidate['normalized_phone'],
            ]], $candidate['template_id'], $this->stateFile, $transport, $campaignId)[0];
            $status = $lookup['status'];
            if (($lookup['message_id'] ?? null) !== $candidate['message_id']) {
                $status = 'NEEDS_MANUAL_CHECK';
            } elseif (in_array($status, ['PENDING_DELIVERY', 'DELIVERED', 'MESSAGE_NOT_FOUND'], true)) {
                $queue->recordDelivery((int) $candidate['recipient_id'], $candidate['message_id'], $status);
            }
            $results[] = ['contact_id' => (int) $candidate['contact_id'], 'status' => $status];
        }
        return $results;
    }
}
