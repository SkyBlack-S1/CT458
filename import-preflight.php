<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') === '' || ($argv[2] ?? '') !== '--read-local-crm') {
    fwrite(STDERR, "Usage: php automessage/import-preflight.php <contacts.csv> --read-local-crm\n");
    exit(1);
}
chdir(dirname(__DIR__));
require_once 'config.inc.php';
require_once 'automessage/src/CampaignStore.php';
require_once 'automessage/src/ImportPreflight.php';

use Cusc\AutoMessage\CampaignStore;
use Cusc\AutoMessage\ImportPreflight;

try {
    $store = CampaignStore::connect($dbconfig);
    $db = $store->database();
    $statement = $db->query('SELECT d.mobile, d.phone FROM vtiger_contactdetails d
        JOIN vtiger_crmentity e ON e.crmid = d.contactid WHERE e.deleted = 0');
    $existing = ImportPreflight::existingPhones($statement);
    $statuses = $db->query('SELECT cf_2050 FROM vtiger_cf_2050')->fetchAll(PDO::FETCH_COLUMN);
    $result = ImportPreflight::scan($argv[1], $existing, $statuses);
    $result['crm_numbers_compared'] = count($existing);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // CSV and database exception messages could expose contact data or configuration.
    fwrite(STDERR, 'Không thể kiểm tra CSV (' . get_class($error)
        . '). Xem định dạng cột, đường dẫn file và cấu hình CRM.\n');
    exit(1);
}
