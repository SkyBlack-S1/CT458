<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../src/Admin.php';
require_once __DIR__ . '/../../include/Zend/Json.php';

use Cusc\AutoMessage\AdminContacts;
use Cusc\AutoMessage\AdminDraft;

// Isolated fixtures and framework doubles: no CRM connection, credentials or real contacts.
final class FakeDb
{
    public array $rows = [];
    public array $queries = [];
    private int $cursor = 0;
    private array $activeRows = [];
    public function pquery($sql, $params) {
        $this->queries[] = [$sql, $params]; $this->cursor = 0;
        $this->activeRows = str_starts_with($sql, 'SELECT cf_2050 FROM')
            ? [['cf_2050' => 'Quan tâm'], ['cf_2050' => 'Theo dõi']]
            : (str_starts_with($sql, 'SELECT COUNT(*)') ? [['total' => count($this->rows)]] : $this->rows);
        if (preg_match('/ LIMIT (\d+)(?: OFFSET (\d+))?$/', $sql, $matches)) {
            $this->activeRows = array_slice($this->activeRows, (int) ($matches[2] ?? 0), (int) $matches[1]);
        }
        return true;
    }
    public function fetchByAssoc(&$result, $row = -1, $encode = true) { return $this->activeRows[$this->cursor++] ?? false; }
}
class Vtiger_Action_Controller {}
class Vtiger_Request
{
    public bool $validated = false;
    public function __construct(private array $data) {}
    public function get($key, $default = '') { return $this->data[$key] ?? $default; }
    public function getRaw($key, $default = '') { return $this->get($key, $default); }
    public function validateWriteAccess() { $this->validated = true; }
}
class AppException extends RuntimeException {}
class Users_Record_Model
{
    public static bool $admin = true;
    public static int $id = 1;
    public static function getCurrentUserModel() { return new self(); }
    public function isAdminUser() { return self::$admin; }
    public function getId() { return self::$id; }
}
class Users_Privileges_Model
{
    public static bool $allowed = true;
    public static function isPermitted($module, $action) { return self::$allowed; }
}
class PearDatabase { public static $db; public static function getInstance() { return self::$db; } }
function vtranslate($value) { return $value; }
require_once __DIR__ . '/../../includes/http/Response.php';
require_once __DIR__ . '/../../modules/Settings/Vtiger/actions/AutoMessage.php';

$checks = [];
function check(bool $ok, string $name): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $checks[] = $name;
}
function rejects(callable $fn, string $name): void {
    try { $fn(); } catch (InvalidArgumentException $error) { check(true, $name); return; }
    throw new RuntimeException('FAIL: ' . $name);
}
function callAction(array $data): array {
    $request = new Vtiger_Request($data);
    $action = new Settings_Vtiger_AutoMessage_Action();
    $action->validateRequest($request);
    check($request->validated, 'write/CSRF validation delegated to CRM');
    ob_start(); $action->process($request); $raw = ob_get_clean();
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}
try {
    $_SESSION = [];
    $db = new FakeDb(); PearDatabase::$db = $db;
    $contacts = new AdminContacts($db);
    $fixture = ['contactid' => 12, 'firstname' => '<img src=x onerror=alert(1)>', 'lastname' => 'Synthetic', 'mobile' => '0912345678', 'phone' => '', 'accountname' => 'Synthetic Org'];
    $db->rows = array_fill(0, 26, $fixture);
    $page = $contacts->page("O'Reilly%_!", 2, true);
    check(count($page['contacts']) === 1 && !$page['has_more'] && $page['total'] === 26, 'pagination reports count from database');
    [$sql, $params] = $db->queries[2];
    check(!str_contains($sql, "O'Reilly") && $params[0] === "%O'Reilly!%!_!!%", 'search bound and LIKE wildcards escaped');
    check(str_contains($sql, 'LIMIT 25 OFFSET 25') && str_contains($sql, 'e.deleted = 0'), 'bounded query excludes deleted contacts');
    $contacts->page('THPT', 1, false, ['Quan tâm', 'Theo dõi']);
    [$sql, $params] = $db->queries[count($db->queries) - 1];
    check(str_contains($sql, 'cf.cf_2050 IN (?,?)') && array_slice($params, -2) === ['Quan tâm', 'Theo dõi'], 'multi-status OR filter applied in SQL with bound values');
    $contacts->page('Synthetic', 1, false, ['Quan tâm'], 'THPT%_!');
    [$sql, $params] = $db->queries[count($db->queries) - 1];
    check(str_contains($sql, "a.accountname LIKE ? ESCAPE '!'")
        && $params[5] === '%THPT!%!_!!%' && $params[6] === 'Quan tâm',
        'school filter combines with search and status using escaped bound SQL');
    $db->rows = [['value' => 'THPT Phạm Hùng']];
    check($contacts->filterSuggestions('accountname', 'Phạm') === ['THPT Phạm Hùng'],
        'school suggestions return real CRM values');
    [$suggestionSql, $suggestionParams] = $db->queries[count($db->queries) - 1];
    check(str_contains($suggestionSql, 'LIMIT 50') && $suggestionParams === ['%Phạm%'],
        'school suggestions use a bounded parameterized query');
    check(callAction(['operation' => 'filter_suggestions', 'field' => 'accountname', 'query' => 'Phạm'])['result']['values']
        === ['THPT Phạm Hùng'], 'suggestion action exposes CRM values to the admin screen');
    check($contacts->filterSuggestions('cf_2050', 'Quan') === ['Quan tâm'],
        'customer status suggestions use configured CRM values');
    rejects(fn() => $contacts->filterSuggestions('password', ''), 'unknown suggestion field rejected');
    $db->rows = array_fill(0, 26, $fixture);
    check(count($contacts->allFiltered('', false, ['Quan tâm'])) === 26, 'select all filtered snapshots across pages');
    $contacts->allFiltered('', true, ['Quan tâm'], 'THPT A');
    [$sql, $params] = $db->queries[count($db->queries) - 1];
    check(str_contains($sql, "a.accountname LIKE ? ESCAPE '!'") && $params === ['%THPT A%', 'Quan tâm'],
        'select-all uses the same school condition before the 100-contact cap');
    $db->rows = array_fill(0, 101, $fixture);
    rejects(fn() => $contacts->allFiltered('', false), 'over-100 filtered selection rejected');
    $bounded = $contacts->firstFiltered('', false);
    [$boundedSql] = $db->queries[count($db->queries) - 1];
    check(count($bounded['contacts']) === 100 && $bounded['total'] === 101
        && str_contains($boundedSql, 'LIMIT 100'),
        'header selection spans pages but keeps the 100-contact limit');
    $db->rows = [];
    for ($index = 0; $index < 120; $index++) {
        $row = $fixture;
        $row['contactid'] = $index + 1;
        $row['mobile'] = $index < 2 ? '0900000001' : sprintf('09%08d', $index);
        $db->rows[] = $row;
    }
    $allReport = $contacts->duplicateReportFiltered('Synthetic', true, ['Quan tâm'], 'THPT A');
    [$sql, $params] = $db->queries[count($db->queries) - 1];
    check($allReport['checked'] === 120 && $allReport['duplicate_contacts'] === 2
        && !str_contains($sql, 'LIMIT') && str_contains($sql, "a.accountname LIKE ? ESCAPE '!'")
        && $params[5] === '%THPT A%', 'filtered duplicate scan covers more than 100 across all pages');
    check(callAction(['operation' => 'check_filtered_duplicates', 'search' => 'Synthetic', 'school' => 'THPT A',
        'phone_only' => '1', 'statuses' => ['Quan tâm']])['result']['checked'] === 120,
        'admin filtered duplicate endpoint has no send-selection cap');
    $db->rows = array_fill(0, 26, $fixture);
    rejects(fn() => $contacts->page('', 1, false, ['Injected']), 'unknown status rejected');
    rejects(fn() => $contacts->page('', 1, false, [], str_repeat('A', 101)), 'overlong school filter rejected');
    rejects(fn() => $contacts->page('', 0, false), 'invalid page rejected');
    rejects(fn() => AdminContacts::ids(['12 OR 1=1']), 'SQL-shaped ID rejected');
    rejects(fn() => AdminContacts::ids(array_fill(0, 101, 12)), 'selection capped server-side');
    check(AdminContacts::ids(['12', 12]) === [12], 'duplicate IDs removed');
    $db->rows = [$fixture];
    [$advanced, $logic] = AdminContacts::advancedRules(json_encode([
        ['field' => 'accountname', 'operator' => 'contains', 'value' => 'Synthetic'],
        ['field' => 'mobile', 'operator' => 'not_empty', 'value' => '']
    ], JSON_THROW_ON_ERROR), 'all');
    check($contacts->page('', 1, false, [], '', $advanced, $logic)['total'] === 1,
        'Mail Merge style all-rules filter applies to CRM contacts');
    [$advancedAny, $anyLogic] = AdminContacts::advancedRules(json_encode([
        ['field' => 'accountname', 'operator' => 'equals', 'value' => 'No match'],
        ['field' => 'mobile', 'operator' => 'starts_with', 'value' => '091']
    ], JSON_THROW_ON_ERROR), 'any');
    check($contacts->page('', 1, false, [], '', $advancedAny, $anyLogic)['total'] === 1,
        'Mail Merge style any-rules filter applies to CRM contacts');
    rejects(fn() => AdminContacts::advancedRules('[{"field":"password","operator":"contains","value":"x"}]', 'all'),
        'advanced filter rejects fields outside the contact allowlist');
    $records = $contacts->selected([12]);
    check($records[0]['normalized_phone'] === '84912345678' && $records[0]['eligibility'] === 'UNVERIFIED', 'phone normalized without implying consent or Zalo eligibility');
    $nineDigit = $fixture; $nineDigit['contactid'] = 13; $nineDigit['mobile'] = '912345678';
    $duplicate = $fixture; $duplicate['contactid'] = 14; $duplicate['mobile'] = '0912345678';
    $badPhone = $fixture; $badPhone['contactid'] = 15; $badPhone['mobile'] = '12345678';
    $db->rows = [$nineDigit, $duplicate, $badPhone];
    $report = AdminContacts::duplicateReport($contacts->selected([13, 14, 15]));
    check($report['checked'] === 3 && count($report['duplicate_groups']) === 1
        && $report['duplicate_groups'][0]['phone'] === '0912345678'
        && $report['duplicate_contacts'] === 2 && count($report['invalid_contacts']) === 1,
        'selected-list duplicate report groups normalized nine- and ten-digit numbers');
    check(callAction(['operation' => 'check_duplicates', 'ids' => [13, 14, 15]])['result']['duplicate_contacts'] === 2,
        'admin duplicate-check endpoint re-reads selected Contacts without sending');
    $cleaned = callAction(['operation' => 'clean_phones', 'ids' => [13, 14, 15]])['result'];
    check($cleaned['counts'] === ['kept' => 1, 'removed' => 2]
        && array_column($cleaned['contacts'], 'id') === [13]
        && array_column($cleaned['removed'], 'reason') === ['SAME_NORMALIZED_PHONE', 'INVALID_PHONE']
        && $cleaned['removed'][0]['duplicate_of_contact_id'] === 13,
        'admin cleanup keeps first normalized number and removes duplicate or invalid recipients');
    $missingClean = \Cusc\AutoMessage\PhoneSelection::clean([
        ['id' => 20, 'name' => 'Synthetic', 'recipient_phone' => ''],
        ['id' => 21, 'name' => 'Synthetic', 'recipient_phone' => '0912345678'],
    ]);
    check(array_column($missingClean['contacts'], 'id') === [21]
        && $missingClean['removed'][0]['reason'] === 'MISSING_PHONE',
        'cleanup removes missing phone without dropping the next valid recipient');
    $db->rows = [$fixture];
    rejects(fn() => $contacts->selected([12, 13]), 'deleted or missing selection rejected');
    rejects(fn() => AdminDraft::preview([], 'Test'), 'empty selection rejected');
    rejects(fn() => AdminDraft::body('{{unknown}}'), 'unknown placeholder rejected');
    rejects(fn() => AdminDraft::body(str_repeat('á', 2001)), 'Unicode length capped');
    $preview = AdminDraft::preview($records, '{{full_name}}: nội dung thử');
    check(str_starts_with($preview[0]['content'], 'Synthetic <img') && $preview[0]['status'] === 'NOT_CONFIGURED', 'personalization remains plain text and never marks sent');
    $saved = callAction(['operation' => 'save', 'ids' => [12], 'body' => '{{full_name}}: kiểm thử']);
    check($saved['success'] && isset($_SESSION['automessage_draft_1']), 'draft saved in current admin session');
    check(array_keys($_SESSION['automessage_draft_1']) === ['ids', 'body', 'saved_at'], 'draft stores no copied contact data');
    Users_Record_Model::$id = 2;
    check(callAction(['operation' => 'draft'])['result']['ids'] === [], 'draft isolated by admin');
    Users_Record_Model::$id = 1;
    check(count(callAction(['operation' => 'draft'])['result']['contacts']) === 1, 'draft rehydrates from database');
    check(!callAction(['operation' => 'send', 'ids' => [12]])['success'], 'direct send attempt rejected by server');
    $personalStatus = callAction(['operation' => 'personal_status']);
    check($personalStatus['success'] && is_bool($personalStatus['result']['connected'] ?? null)
        && is_string($personalStatus['result']['phase'] ?? null),
        'personal bridge reports a bounded connection state');
    check(!callAction(['operation' => 'personal_send', 'ids' => [12], 'body' => 'Synthetic test'])['success'],
        'personal send requires connected account and preview confirmation');
    $campaignPreview = callAction(['operation' => 'personal_campaign_preview', 'ids' => [12],
        'body' => 'Chào {{full_name}}']);
    check(!$campaignPreview['success'] || (count($campaignPreview['result']['messages'] ?? []) === 1
        && $campaignPreview['result']['messages'][0]['status'] === 'READY_TO_SEND'
        && preg_match('/^[a-f0-9]{32}$/D', $campaignPreview['result']['preview_token'] ?? '') === 1),
        'personal campaign preview requires a connected account and issues a bounded send token');
    check(!callAction(['operation' => 'personal_queue_send', 'ids' => [12], 'body' => 'Synthetic test'])['success'],
        'bulk send requires a matching preview token and explicit confirmation');
    check(!callAction(['operation' => 'personal_recover_stale', 'campaign_id' => str_repeat('a', 32)])['success'],
        'stale personal job reconciliation requires explicit confirmation');
    check(!callAction(['operation' => 'personal_friend_request', 'ids' => [12],
        'message' => 'Xin chào'])['success'], 'friend request requires explicit confirmation');
    check(!callAction(['operation' => 'personal_disconnect'])['success'],
        'personal disconnect requires confirmation');
    check(is_array(callAction(['operation' => 'personal_allowlist'])['result']['contact_ids'] ?? null),
        'personal allowlist reads only Contact IDs');
    check(!callAction(['operation' => 'personal_allowlist_add', 'ids' => [12]])['success'],
        'personal allowlist requires explicit consent confirmation');
    check(!callAction(['operation' => 'list', 'page' => '1', 'school' => ['injected']])['success'],
        'non-text school filter rejected by action');
    check(!callAction(['operation' => 'campaign_enqueue', 'campaign_id' => str_repeat('a', 32),
        'confirmed' => '1', 'confirm_count' => '1'])['success'],
        'campaign queue is disabled until local feature flag is enabled');
    check(!callAction(['operation' => 'campaign_control', 'campaign_id' => str_repeat('a', 32),
        'command' => 'resume'])['success'], 'resume blocked while local campaign sending is disabled');
    check(!callAction(['operation' => 'campaign_control', 'campaign_id' => str_repeat('a', 32),
        'command' => 'invalid'])['success'], 'unknown campaign control command rejected');
    check(!callAction(['operation' => 'campaign_control', 'campaign_id' => str_repeat('a', 32),
        'command' => 'cancel'])['success'], 'cancelling pending jobs requires explicit confirmation');
    Users_Record_Model::$admin = false;
    try { (new Settings_Vtiger_AutoMessage_Action())->checkPermission(new Vtiger_Request([])); throw new RuntimeException('non-admin allowed'); }
    catch (AppException $error) { check(true, 'non-admin denied'); }
    Users_Record_Model::$admin = true; Users_Privileges_Model::$allowed = false;
    try { (new Settings_Vtiger_AutoMessage_Action())->checkPermission(new Vtiger_Request([])); throw new RuntimeException('unauthorized Contacts read'); }
    catch (AppException $error) { check(true, 'Contacts permission required'); }
    Users_Privileges_Model::$allowed = true;
    callAction(['operation' => 'clear']);
    check(!isset($_SESSION['automessage_draft_1']), 'draft clear removes only own session key');
    foreach ($db->queries as [$query]) check(str_starts_with($query, 'SELECT '), 'all contact operations read-only');
    echo 'PASS: ' . count($checks) . ' admin checks; synthetic fixtures only.', PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL); exit(1);
}
