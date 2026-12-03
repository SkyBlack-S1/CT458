<?php
declare(strict_types=1);

namespace Cusc\AutoMessage;

use InvalidArgumentException;
use RuntimeException;

require_once __DIR__ . '/ZbsDevelopment.php';
require_once __DIR__ . '/../mail_filters.php';

/** Read-only CRM contact access for the authenticated admin screen. */
final class AdminContacts
{
    public const PAGE_SIZE = 25;
    public const MAX_SELECTED = 100;
    private const SELECT = "SELECT c.contactid, c.firstname, c.lastname, c.mobile, c.phone, c.email, a.accountname, cf.cf_2050, cf.cf_2052
        FROM vtiger_contactdetails c
        INNER JOIN vtiger_crmentity e ON e.crmid = c.contactid AND e.deleted = 0
        LEFT JOIN vtiger_contactscf cf ON cf.contactid = c.contactid
        LEFT JOIN vtiger_crmentity ae ON ae.crmid = c.accountid AND ae.deleted = 0
        LEFT JOIN vtiger_account a ON a.accountid = ae.crmid";
    private const FROM = " FROM vtiger_contactdetails c
        INNER JOIN vtiger_crmentity e ON e.crmid = c.contactid AND e.deleted = 0
        LEFT JOIN vtiger_contactscf cf ON cf.contactid = c.contactid
        LEFT JOIN vtiger_crmentity ae ON ae.crmid = c.accountid AND ae.deleted = 0
        LEFT JOIN vtiger_account a ON a.accountid = ae.crmid";

    public function __construct(private object $db) {}

    public static function ids(mixed $value): array
    {
        if (!is_array($value) || count($value) > self::MAX_SELECTED) {
            throw new InvalidArgumentException('Chỉ chọn tối đa 100 liên hệ.');
        }
        $ids = [];
        foreach ($value as $id) {
            if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) {
                throw new InvalidArgumentException('Mã liên hệ không hợp lệ.');
            }
            $ids[(int) $id] = (int) $id;
        }
        return array_values($ids);
    }

    public function statuses(): array
    {
        $result = $this->db->pquery('SELECT cf_2050 FROM vtiger_cf_2050 WHERE presence IN (0,1) ORDER BY sortorderid, cf_2050id', []);
        if (!$result) throw new RuntimeException('Không thể tải danh mục trạng thái.');
        $values = [];
        while ($row = $this->db->fetchByAssoc($result, -1, false)) {
            $value = (string) ($row['cf_2050'] ?? '');
            if ($value !== '') $values[] = $value;
        }
        return array_values(array_unique($values));
    }

    /** Suggestions for filter inputs, from active CRM records only. */
    public function filterSuggestions(string $field, string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query, 'UTF-8') > 100) {
            throw new InvalidArgumentException('Giá trị tìm kiếm quá dài.');
        }
        if ($field === 'cf_2050') {
            return array_slice(array_values(array_filter($this->statuses(), static fn(string $value): bool =>
                $query === '' || mb_stripos($value, $query, 0, 'UTF-8') !== false)), 0, 50);
        }
        $sources = [
            'accountname' => ['a.accountname', ' FROM vtiger_account a INNER JOIN vtiger_crmentity e ON e.crmid = a.accountid'],
            'cf_2052' => ['cf.cf_2052', ' FROM vtiger_contactscf cf INNER JOIN vtiger_crmentity e ON e.crmid = cf.contactid']
        ];
        if (!isset($sources[$field])) throw new InvalidArgumentException('Trường gợi ý không hợp lệ.');
        [$column, $from] = $sources[$field];
        $sql = 'SELECT DISTINCT ' . $column . ' AS value' . $from
            . ' WHERE e.deleted = 0 AND ' . $column . " IS NOT NULL AND TRIM(" . $column . ") <> ''";
        $params = [];
        if ($query !== '') {
            $sql .= " AND " . $column . " LIKE ? ESCAPE '!'";
            $params[] = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $result = $this->db->pquery($sql . ' ORDER BY value ASC LIMIT 50', $params);
        if (!$result) throw new RuntimeException('Không thể tải giá trị lọc.');
        $values = [];
        while ($row = $this->db->fetchByAssoc($result, -1, false)) {
            $value = trim((string) ($row['value'] ?? ''));
            if ($value !== '') $values[] = $value;
        }
        return array_values(array_unique($values));
    }

    public static function advancedRules(mixed $json, mixed $logic): array
    {
        if (!is_string($json) || strlen($json) > 4000 || !is_string($logic) || !in_array($logic, ['all', 'any'], true)) {
            throw new InvalidArgumentException('Bộ lọc nâng cao không hợp lệ.');
        }
        $input = $json === '' ? [] : json_decode($json, true);
        if (!is_array($input) || count($input) > 5) throw new InvalidArgumentException('Chọn tối đa 5 điều kiện lọc.');
        $fields = ['__full_name', 'mobile', 'phone', 'email', 'accountname', 'cf_2050', 'cf_2052'];
        $operators = mmf_operator_labels();
        $rules = [];
        foreach ($input as $row) {
            if (!is_array($row) || !in_array($row['field'] ?? null, $fields, true)
                || !isset($operators[$row['operator'] ?? '']) || !is_string($row['value'] ?? null)
                || mb_strlen($row['value'], 'UTF-8') > 100) {
                throw new InvalidArgumentException('Điều kiện lọc không hợp lệ.');
            }
            $operator = $row['operator'];
            if (trim($row['value']) === '' && !in_array($operator, ['is_empty', 'not_empty'], true)) $operator = 'not_empty';
            $rules[] = ['field' => $row['field'], 'operator' => $operator, 'value' => $row['value'],
                'field_context' => ['kind' => 'text']];
        }
        return [$rules, $logic];
    }

    public function page(string $search, int $page, bool $phoneOnly, array $statuses = [], string $school = '',
        array $rules = [], string $logic = 'all'): array
    {
        if ($page < 1 || $page > 100000) throw new InvalidArgumentException('Số trang không hợp lệ.');
        [$where, $params] = $this->filter($search, $phoneOnly, $statuses, $school);
        if ($rules) {
            $matches = $this->advancedMatches($where, $params, $rules, $logic);
            $offset = ($page - 1) * self::PAGE_SIZE;
            $rows = array_slice($matches, $offset, self::PAGE_SIZE);
            return ['contacts' => $rows, 'page' => $page, 'total' => count($matches),
                'has_more' => $offset + count($rows) < count($matches)];
        }
        $totalResult = $this->db->pquery('SELECT COUNT(*) AS total' . self::FROM . $where, $params);
        if (!$totalResult) throw new RuntimeException('Không thể đếm liên hệ.');
        $totalRow = $this->db->fetchByAssoc($totalResult, -1, false);
        $total = (int) ($totalRow['total'] ?? 0);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $sql = self::SELECT . $where . ' ORDER BY c.contactid DESC LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . $offset;
        $rows = $this->rows($sql, $params);
        return ['contacts' => $rows, 'page' => $page, 'total' => $total,
            'has_more' => $offset + count($rows) < $total];
    }

    /** Snapshot at most 100 matching Contacts in one database query. */
    public function allFiltered(string $search, bool $phoneOnly, array $statuses = [], string $school = '',
        array $rules = [], string $logic = 'all'): array
    {
        [$where, $params] = $this->filter($search, $phoneOnly, $statuses, $school);
        if ($rules) {
            $rows = $this->advancedMatches($where, $params, $rules, $logic);
            if (count($rows) > self::MAX_SELECTED) throw new InvalidArgumentException('Bộ lọc có hơn 100 liên hệ. Hãy thu hẹp để chọn toàn bộ.');
            return $rows;
        }
        $rows = $this->rows(self::SELECT . $where . ' ORDER BY c.contactid DESC LIMIT ' . (self::MAX_SELECTED + 1), $params);
        if (count($rows) > self::MAX_SELECTED) {
            throw new InvalidArgumentException('Bộ lọc có hơn 100 liên hệ. Hãy thu hẹp bộ lọc để chọn toàn bộ.');
        }
        return $rows;
    }

    /** Select a bounded snapshot across pages, while reporting the full matching count. */
    public function firstFiltered(string $search, bool $phoneOnly, array $statuses = [], string $school = '',
        array $rules = [], string $logic = 'all'): array
    {
        [$where, $params] = $this->filter($search, $phoneOnly, $statuses, $school);
        if ($rules) {
            $matches = $this->advancedMatches($where, $params, $rules, $logic);
            return ['contacts' => array_slice($matches, 0, self::MAX_SELECTED), 'total' => count($matches)];
        }
        $totalResult = $this->db->pquery('SELECT COUNT(*) AS total' . self::FROM . $where, $params);
        if (!$totalResult) throw new RuntimeException('Không thể đếm liên hệ.');
        $totalRow = $this->db->fetchByAssoc($totalResult, -1, false);
        $contacts = $this->rows(self::SELECT . $where . ' ORDER BY c.contactid DESC LIMIT '
            . self::MAX_SELECTED, $params);
        return ['contacts' => $contacts, 'total' => (int) ($totalRow['total'] ?? 0)];
    }

    private function advancedMatches(string $where, array $params, array $rules, string $logic): array
    {
        $rows = $this->rows(self::SELECT . $where . ' ORDER BY c.contactid DESC LIMIT 20001', $params);
        if (count($rows) > 20000) throw new InvalidArgumentException('Có hơn 20.000 liên hệ. Hãy thu hẹp bộ lọc cơ bản.');
        return array_values(array_filter($rows, static fn(array $row): bool =>
            count(mmf_apply_rules([$row], $rules, $logic)) === 1));
    }

    private function filter(string $search, bool $phoneOnly, array $statuses, string $school): array
    {
        $search = trim($search);
        $school = trim($school);
        if (mb_strlen($search, 'UTF-8') > 100 || mb_strlen($school, 'UTF-8') > 100) {
            throw new InvalidArgumentException('Bộ lọc không hợp lệ.');
        }
        if (count($statuses) > 30) throw new InvalidArgumentException('Chọn tối đa 30 trạng thái.');
        foreach ($statuses as $status) {
            if (!is_string($status)) throw new InvalidArgumentException('Trạng thái lọc không hợp lệ.');
        }
        $statuses = array_values(array_unique($statuses));
        $allowed = $this->statuses();
        foreach ($statuses as $status) {
            if (!is_string($status) || !in_array($status, $allowed, true)) {
                throw new InvalidArgumentException('Trạng thái lọc không hợp lệ.');
            }
        }
        $where = ' WHERE 1=1';
        $params = [];
        if ($search !== '') {
            // Escape LIKE wildcards; all user values remain bound parameters.
            $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND (CONCAT_WS(' ', c.lastname, c.firstname) LIKE ? ESCAPE '!'
                OR CONCAT_WS(' ', c.firstname, c.lastname) LIKE ? ESCAPE '!'
                OR c.mobile LIKE ? ESCAPE '!' OR c.phone LIKE ? ESCAPE '!'
                OR a.accountname LIKE ? ESCAPE '!')";
            $params = array_fill(0, 5, $like);
        }
        if ($school !== '') {
            $like = '%' . strtr($school, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND a.accountname LIKE ? ESCAPE '!'";
            $params[] = $like;
        }
        if ($phoneOnly) {
            $where .= " AND (COALESCE(TRIM(c.mobile),'') <> '' OR COALESCE(TRIM(c.phone),'') <> '')";
        }
        if ($statuses) {
            $where .= ' AND cf.cf_2050 IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
            array_push($params, ...$statuses);
        }
        return [$where, $params];
    }

    public function selected(array $ids): array
    {
        $ids = self::ids($ids);
        if (!$ids) {
            return [];
        }
        $rows = $this->rows(self::SELECT . ' WHERE c.contactid IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $byId = array_column($rows, null, 'id');
        $ordered = [];
        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                throw new InvalidArgumentException('Một liên hệ đã bị xóa hoặc không còn tồn tại. Hãy tải lại danh sách.');
            }
            $ordered[] = $byId[$id];
        }
        return $ordered;
    }

    /** Compare the numbers that would be used as ZBS recipients, without writing CRM data. */
    public static function duplicateReport(array $contacts): array
    {
        if (count($contacts) > self::MAX_SELECTED) {
            throw new InvalidArgumentException('Chỉ kiểm tra tối đa 100 liên hệ.');
        }
        return self::buildDuplicateReport($contacts);
    }

    /** Scan every Contact matching the current filters, regardless of page or send-selection cap. */
    public function duplicateReportFiltered(string $search, bool $phoneOnly, array $statuses = [], string $school = '',
        array $rules = [], string $logic = 'all'): array
    {
        if ($rules) {
            [$where, $params] = $this->filter($search, $phoneOnly, $statuses, $school);
            return self::buildDuplicateReport($this->advancedMatches($where, $params, $rules, $logic));
        }
        [$where, $params] = $this->filter($search, $phoneOnly, $statuses, $school);
        $sql = 'SELECT c.contactid, c.firstname, c.lastname, c.mobile, c.phone' . self::FROM
            . $where . ' ORDER BY c.contactid DESC';
        $result = $this->db->pquery($sql, $params);
        if (!$result) throw new RuntimeException('Không thể kiểm tra toàn bộ kết quả lọc.');
        $contacts = (function () use ($result): \Generator {
            while ($row = $this->db->fetchByAssoc($result, -1, false)) {
                $mobile = trim((string) ($row['mobile'] ?? ''));
                $phone = trim((string) ($row['phone'] ?? ''));
                yield ['id' => (int) $row['contactid'],
                    'name' => trim((string) ($row['lastname'] ?? '') . ' ' . (string) ($row['firstname'] ?? '')),
                    'recipient_phone' => $mobile ?: $phone];
            }
        })();
        return self::buildDuplicateReport($contacts);
    }

    private static function buildDuplicateReport(iterable $contacts): array
    {
        $byPhone = [];
        $invalid = [];
        $checked = 0;
        foreach ($contacts as $contact) {
            $checked++;
            $item = ['id' => (int) ($contact['id'] ?? 0), 'name' => (string) ($contact['name'] ?? ''),
                'phone' => (string) ($contact['recipient_phone'] ?? '')];
            if ($item['id'] < 1) throw new InvalidArgumentException('Mã liên hệ không hợp lệ.');
            try {
                $normalized = ZbsDevelopment::normalizePhone($item['phone']);
                $byPhone[$normalized][] = $item;
            } catch (InvalidArgumentException $error) {
                $invalid[] = $item;
            }
        }
        $groups = [];
        $duplicateContacts = 0;
        foreach ($byPhone as $normalized => $items) {
            if (count($items) < 2) continue;
            $groups[] = ['phone' => '0' . substr((string) $normalized, 2), 'contacts' => $items];
            $duplicateContacts += count($items);
        }
        return ['checked' => $checked, 'duplicate_groups' => $groups,
            'duplicate_contacts' => $duplicateContacts, 'invalid_contacts' => $invalid];
    }

    private function rows(string $sql, array $params): array
    {
        $result = $this->db->pquery($sql, $params);
        if (!$result) {
            throw new RuntimeException('Không thể tải danh sách liên hệ.');
        }
        $rows = [];
        while ($row = $this->db->fetchByAssoc($result, -1, false)) {
            $mobile = trim((string) ($row['mobile'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $name = trim((string) ($row['lastname'] ?? '') . ' ' . (string) ($row['firstname'] ?? ''));
            $recipient = $mobile ?: $phone;
            try {
                $normalizedPhone = $recipient === '' ? '' : ZbsDevelopment::normalizePhone($recipient);
            } catch (InvalidArgumentException $error) {
                $normalizedPhone = '';
            }
            $rows[] = ['id' => (int) $row['contactid'], 'name' => $name ?: '(Chưa có tên)',
                'firstname' => (string) ($row['firstname'] ?? ''), 'lastname' => (string) ($row['lastname'] ?? ''),
                'email' => (string) ($row['email'] ?? ''), 'accountname' => (string) ($row['accountname'] ?? ''),
                'cf_2050' => (string) ($row['cf_2050'] ?? ''), 'cf_2052' => (string) ($row['cf_2052'] ?? ''),
                'mobile' => $mobile, 'phone' => $phone, 'recipient_phone' => $recipient,
                'normalized_phone' => $normalizedPhone,
                'organization' => (string) ($row['accountname'] ?? ''),
                'status' => (string) ($row['cf_2050'] ?? ''),
                'status_detail' => (string) ($row['cf_2052'] ?? ''),
                'eligibility' => $recipient === '' ? 'MISSING_PHONE' : ($normalizedPhone === '' ? 'INVALID_PHONE' : 'UNVERIFIED')];
        }
        return $rows;
    }
}

final class AdminDraft
{
    public static function body(mixed $body): string
    {
        if (!is_string($body) || trim($body) === '' || mb_strlen($body, 'UTF-8') > 2000) {
            throw new InvalidArgumentException('Nhập nội dung từ 1 đến 2.000 ký tự.');
        }
        if (str_contains(str_replace('{{full_name}}', '', $body), '{{') || str_contains(str_replace('{{full_name}}', '', $body), '}}')) {
            throw new InvalidArgumentException('Hiện chỉ hỗ trợ biến {{full_name}}.');
        }
        return trim($body);
    }

    public static function preview(array $contacts, string $body): array
    {
        $body = self::body($body);
        if (!$contacts) {
            throw new InvalidArgumentException('Hãy chọn ít nhất một người nhận.');
        }
        return array_map(static function (array $contact) use ($body): array {
            $contact['content'] = str_replace('{{full_name}}', $contact['name'], $body);
            $contact['status'] = 'NOT_CONFIGURED';
            return $contact;
        }, $contacts);
    }
}
