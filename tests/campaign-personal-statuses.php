<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/CampaignStore.php';

use Cusc\AutoMessage\CampaignStore;

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE cusc_am_campaign (id TEXT PRIMARY KEY, channel TEXT NOT NULL)');
$db->exec('CREATE TABLE cusc_am_recipient (id INTEGER PRIMARY KEY AUTOINCREMENT,
    campaign_id TEXT NOT NULL, contact_id INTEGER NOT NULL, status TEXT NOT NULL,
    error_code TEXT NULL, message_id TEXT NULL, responded_at TEXT NULL)');
$db->exec("INSERT INTO cusc_am_campaign VALUES ('one', 'ZALO_PERSONAL'),
    ('oa', 'ZBS_PHONE'), ('two', 'ZALO_PERSONAL')");
$db->exec("INSERT INTO cusc_am_recipient (campaign_id, contact_id, status, error_code, message_id) VALUES
    ('one', 10, 'API_ACCEPTED', NULL, 'old_message'),
    ('oa', 10, 'DELIVERED', NULL, 'oa_message'),
    ('two', 10, 'API_REJECTED', 'NOT_FRIEND', NULL),
    ('two', 11, 'PENDING', NULL, NULL),
    ('two', 13, 'SKIPPED_DUPLICATE', NULL, NULL)");

$rows = (new CampaignStore($db))->latestPersonalStatuses([10, 11, 12, 13]);
$byId = [];
foreach ($rows as $row) $byId[$row['contact_id']] = $row;
if (count($rows) !== 3 || $byId[10]['status'] !== 'API_REJECTED'
    || $byId[10]['error_code'] !== 'NOT_FRIEND' || $byId[11]['status'] !== 'PENDING'
    || $byId[13]['status'] !== 'SKIPPED_DUPLICATE' || $byId[13]['message_id'] !== null
    || isset($byId[12])) {
    throw new RuntimeException('Latest personal status lookup failed.');
}
echo "PASS: latest personal campaign status per Contact, excluding OA and missing contacts.\n";
