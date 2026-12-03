<?php
declare(strict_types=1);

// Reproduces Contact insert/update triggers with synthetic rows in a disposable schema.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--isolated-db'
    || ($argv[2] ?? '') !== '--local-root') {
    fwrite(STDERR, "Usage: php automessage/tests/contact-db-isolation.php --isolated-db --local-root\n"); exit(1);
}
chdir(dirname(__DIR__, 2));
require_once 'config.inc.php';
$sourceDb = (string) $dbconfig['db_name'];
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D', $sourceDb)) throw new RuntimeException('Invalid source schema');
$testDb = 'cusc_am_ctest_' . bin2hex(random_bytes(4));
$host = (string) $dbconfig['db_server'];
$port = ltrim((string) $dbconfig['db_port'], ':');
$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4",
    'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$created = false;
$failure = null;
$stage = 'create_schema';
try {
    $pdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $pdo->exec("USE `{$testDb}`");
    $stage = 'create_tables';
    foreach (['vtiger_contactdetails', 'vtiger_contactscf', 'vtiger_crmentity',
        'vtiger_accountscf', 'vtiger_campaigncontrel', 'vtiger_campaignscf'] as $table) {
        $pdo->exec("CREATE TABLE `{$table}` LIKE `{$sourceDb}`.`{$table}`");
    }
    $routine = $pdo->prepare('SELECT routine_definition FROM information_schema.routines
        WHERE routine_schema = ? AND routine_name = ?');
    $routine->execute([$sourceDb, 'cusc_recalc_account_contact_status_stats']);
    $body = $routine->fetchColumn();
    if (!is_string($body) || !str_contains($body, 'vtiger_contactdetails')) {
        throw new RuntimeException('Missing Contact statistics procedure');
    }
    $stage = 'create_procedure';
    $pdo->exec("CREATE PROCEDURE `cusc_recalc_account_contact_status_stats`(IN p_accountid INT) {$body}");
    $triggers = $pdo->prepare('SELECT trigger_name, event_object_table, event_manipulation,
        action_timing, action_statement FROM information_schema.triggers
        WHERE trigger_schema = ? AND event_object_table IN (?, ?)
        ORDER BY event_object_table, event_manipulation, action_timing DESC, action_order');
    $triggers->execute([$sourceDb, 'vtiger_contactdetails', 'vtiger_contactscf']);
    $definitions = $triggers->fetchAll(PDO::FETCH_ASSOC);
    if (count($definitions) < 10) throw new RuntimeException('Contact trigger set incomplete');
    foreach ($definitions as $trigger) {
        $stage = 'create_trigger_' . $trigger['trigger_name'];
        foreach (['trigger_name', 'event_object_table'] as $field) {
            if (!preg_match('/^[A-Za-z0-9_]+$/D', $trigger[$field])) throw new RuntimeException('Invalid trigger name');
        }
        if (!in_array($trigger['event_manipulation'], ['INSERT', 'UPDATE', 'DELETE'], true)
            || !in_array($trigger['action_timing'], ['BEFORE', 'AFTER'], true)) {
            throw new RuntimeException('Invalid trigger type');
        }
        $pdo->exec("CREATE TRIGGER `{$trigger['trigger_name']}` {$trigger['action_timing']}
            {$trigger['event_manipulation']} ON `{$trigger['event_object_table']}`
            FOR EACH ROW {$trigger['action_statement']}");
    }
    $stage = 'insert_synthetic_account';
    $pdo->exec('INSERT INTO vtiger_accountscf (accountid) VALUES (900001)');
    $stage = 'insert_synthetic_entity';
    $pdo->exec("INSERT INTO vtiger_crmentity (crmid, setype, createdtime, modifiedtime, deleted)
        VALUES (900002, 'Contacts', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 0)");
    $pdo->exec("INSERT INTO vtiger_contactdetails (contactid, contact_no, lastname, accountid, mobile)
        VALUES (900002, 'SYNTHETIC_900002', 'Synthetic Test', 900001, '0900000001')");
    $pdo->exec("INSERT INTO vtiger_contactscf (contactid, cf_2050) VALUES (900002, 'Quan tâm')");
    $count = (int) $pdo->query('SELECT cf_1027 FROM vtiger_accountscf WHERE accountid = 900001')->fetchColumn();
    if ($count !== 1) throw new RuntimeException('Insert did not update Account statistics');
    $pdo->exec("UPDATE vtiger_contactscf SET cf_2050 = 'Theo dõi' WHERE contactid = 900002");
    $counts = $pdo->query('SELECT cf_1027, cf_1029 FROM vtiger_accountscf WHERE accountid = 900001')
        ->fetch(PDO::FETCH_NUM);
    if ((int) $counts[0] !== 0 || (int) $counts[1] !== 1) {
        throw new RuntimeException('Status update did not recalculate Account statistics');
    }
    $pdo->exec("INSERT INTO vtiger_crmentity (crmid, setype, createdtime, modifiedtime, deleted)
        VALUES (900003, 'Contacts', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 0)");
    $pdo->exec("INSERT INTO vtiger_contactdetails (contactid, contact_no, lastname, accountid)
        VALUES (900003, 'SYNTHETIC_900003', 'Synthetic Without Status', 900001)");
    $pdo->exec('INSERT INTO vtiger_contactscf (contactid) VALUES (900003)');
    $defaultStatus = $pdo->query('SELECT cf_2050 FROM vtiger_contactscf WHERE contactid = 900003')->fetchColumn();
    $defaultCount = (int) $pdo->query('SELECT cf_2117 FROM vtiger_accountscf WHERE accountid = 900001')
        ->fetchColumn();
    if ($defaultStatus !== 'Chờ liên hệ' || $defaultCount !== 1) {
        throw new RuntimeException('Missing status was not defaulted and counted correctly');
    }
    echo 'PASS: synthetic Contact insert/status update and Account triggers in temporary schema; '
        . count($definitions) . " triggers copied, no CRM customer rows copied.\n";
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($created && preg_match('/^cusc_am_ctest_[a-f0-9]{8}$/D', $testDb)) {
        $pdo->exec("DROP DATABASE `{$testDb}`");
    }
}
if ($failure !== null) {
    fwrite(STDERR, 'Isolated Contact test failed at ' . $stage . ': ' . get_class($failure)
        . ' code=' . (string) $failure->getCode()
        . ' driver=' . (string) ($failure instanceof PDOException ? ($failure->errorInfo[1] ?? '') : '')
        . ". No CRM customer rows were copied.\n");
    exit(1);
}
