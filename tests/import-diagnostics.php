<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
chdir(dirname(__DIR__, 2));
ob_start();
require_once 'config.php';
require_once 'vendor/autoload.php';
require_once 'modules/Import/actions/Data.php';
ob_end_clean();

$path = tempnam(sys_get_temp_dir(), 'am-import-log-');
if ($path === false) throw new RuntimeException('Cannot create test log');
$previousLog = ini_get('error_log');
try {
    ini_set('error_log', $path);
    $import = new Import_Data_Action(['id' => 71, 'module' => 'Contacts',
        'field_mapping' => [], 'merge_type' => '', 'merge_fields' => [],
        'default_values' => [], 'lineitem_currency_id' => null, 'paging' => false], new stdClass());
    $method = new ReflectionMethod($import, 'logImportFailure');
    $method->setAccessible(true);
    $method->invoke($import, new RuntimeException('PRIVATE_CONTACT_VALUE', 1305), 'create');
    $logged = file_get_contents($path);
    if (!is_string($logged) || !str_contains($logged, 'import=71')
        || !str_contains($logged, 'module=Contacts') || !str_contains($logged, 'code=1305')
        || str_contains($logged, 'PRIVATE_CONTACT_VALUE')) {
        throw new RuntimeException('Import diagnostic leaked content or omitted technical code');
    }
    echo "PASS: import diagnostic excludes exception content; no CRM write.\n";
} finally {
    ini_set('error_log', $previousLog);
    unlink($path);
}
