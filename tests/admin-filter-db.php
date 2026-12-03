<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--mysql-readonly') exit(1);
chdir(dirname(__DIR__, 2));
require_once 'config.inc.php';
require_once 'automessage/src/CampaignStore.php';
require_once 'automessage/src/Admin.php';

use Cusc\AutoMessage\AdminContacts;
use Cusc\AutoMessage\CampaignStore;

$pdo = CampaignStore::connect($dbconfig)->database();
$adapter = new class($pdo) {
    public function __construct(private PDO $pdo) {}
    public function pquery(string $sql, array $params): PDOStatement|false {
        $statement = $this->pdo->prepare($sql);
        return $statement->execute($params) ? $statement : false;
    }
    public function fetchByAssoc(PDOStatement &$statement, int $row = -1, bool $encode = true): array|false {
        return $statement->fetch(PDO::FETCH_ASSOC);
    }
};
$contacts = new AdminContacts($adapter);
[$rules, $logic] = AdminContacts::advancedRules('[{"field":"accountname","operator":"contains","value":"THPT"}]', 'all');
$page = $contacts->page('', 1, false, [], '', $rules, $logic);
if (count($page['contacts']) > 25 || $page['total'] < count($page['contacts'])) {
    throw new RuntimeException('Phân trang bộ lọc nâng cao không nhất quán.');
}
echo 'PASS: đọc bộ lọc nâng cao trên database local; kết quả=', $page['total'], PHP_EOL;
