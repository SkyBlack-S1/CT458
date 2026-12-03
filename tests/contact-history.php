<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
class Vtiger_Action_Controller {}
class Vtiger_Request {
    public function __construct(private mixed $record) {}
    public function getRaw(string $key): mixed { return $this->record; }
}
class AppException extends RuntimeException {}
class Users_Privileges_Model {
    public static bool $allowed = true;
    public static function isPermitted(string $module, string $action, int $record): bool {
        return self::$allowed && $module === 'Contacts' && $action === 'DetailView' && $record === 12;
    }
}
class PearDatabase {
    public static bool $exists = true;
    public static function getInstance(): self { return new self(); }
    public function pquery(string $sql, array $params): bool { return str_contains($sql, 'deleted = 0') && $params === [12]; }
    public function fetchByAssoc(&$result, int $row = -1, bool $encode = true): array|false {
        return self::$exists ? ['crmid' => 12] : false;
    }
}
function vtranslate(string $value): string { return $value; }
require_once __DIR__ . '/../../modules/Contacts/actions/AutoMessageHistory.php';

$action = new Contacts_AutoMessageHistory_Action();
$checks = 0;
foreach ([new Vtiger_Request('12 OR 1=1'), new Vtiger_Request('0'), new Vtiger_Request(13)] as $request) {
    try { $action->checkPermission($request); throw new RuntimeException('Invalid record passed'); }
    catch (AppException $expected) { $checks++; }
}
Users_Privileges_Model::$allowed = false;
try { $action->checkPermission(new Vtiger_Request(12)); throw new RuntimeException('Unauthorized read passed'); }
catch (AppException $expected) { $checks++; }
Users_Privileges_Model::$allowed = true;
PearDatabase::$exists = false;
try { $action->checkPermission(new Vtiger_Request(12)); throw new RuntimeException('Deleted Contact passed'); }
catch (AppException $expected) { $checks++; }
PearDatabase::$exists = true;
if (!$action->checkPermission(new Vtiger_Request(12))) throw new RuntimeException('Valid Contact denied');
$checks++;
echo 'PASS: ' . $checks . ' Contact history permission checks.', PHP_EOL;
