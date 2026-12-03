<?php
/**
 * CUSC CRM - Requirement 4
 * Bộ lọc Contact trước khi Mail Merge.
 *
 * Cơ chế:
 * - Người dùng vẫn có thể chọn một danh sách Contact rất lớn.
 * - Bộ lọc chỉ giữ Contact thỏa điều kiện.
 * - Preview hiển thị rõ: ban đầu / phù hợp / bị loại.
 * - Chỉ ID sau lọc được chuyển sang send_test.php / send_real.php.
 */

function mmf_decode($value)
{
    return trim(
        html_entity_decode(
            (string)$value,
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        )
    );
}

function mmf_lower($value)
{
    $value = mmf_decode($value);

    if (function_exists('mb_strtolower')) {
        return mb_strtolower(
            $value,
            'UTF-8'
        );
    }

    return strtolower($value);
}

/**
 * Xác định một giá trị có thực sự là "chưa có dữ liệu" hay không.
 *
 * CRM này có nhiều field chưa nhập nhưng DB lại lưu:
 * - ''
 * - NULL
 * - 0
 * - 0.00
 * - 0000-00-00
 * - 0000-00-00 00:00:00
 *
 * Trên giao diện các giá trị đó đều được xem như trống.
 * Vì vậy bộ lọc cũng phải hiểu giống giao diện.
 */
function mmf_is_blank_value($value)
{
    if ($value === null) {
        return true;
    }

    if (
        is_array($value) ||
        is_object($value)
    ) {
        return true;
    }

    $value = mmf_decode($value);

    if ($value === '') {
        return true;
    }

    $lower = mmf_lower($value);

    if (
        in_array(
            $lower,
            array(
                'null',
                '(null)',
                'none',
                '0000-00-00',
                '0000-00-00 00:00:00',
                '00-00-0000',
                '00/00/0000'
            ),
            true
        )
    ) {
        return true;
    }

    /*
     * CUSC CRM dùng 0 / 0.00 làm giá trị mặc định
     * cho rất nhiều custom field chưa nhập.
     *
     * Chỉ dùng quy tắc này khi xác định có/không có dữ liệu.
     * Nếu người dùng chủ động lọc "Chính xác là 0"
     * thì mmf_rule_matches() vẫn cho phép so sánh số 0.
     */
    if (
        preg_match(
            '/^[+-]?0+(?:[.,]0+)?$/',
            $value
        )
    ) {
        return true;
    }

    return false;
}


/**
 * Giá trị dùng cho phép so sánh thông thường.
 * Nếu CRM đang lưu placeholder rỗng thì trả chuỗi rỗng.
 */
function mmf_normalized_value($value)
{
    if (
        $value === null ||
        is_array($value) ||
        is_object($value)
    ) {
        return '';
    }

    $value = mmf_decode($value);

    if (
        in_array(
            mmf_lower($value),
            array(
                'null',
                '(null)',
                'none',
                '0000-00-00',
                '0000-00-00 00:00:00',
                '00-00-0000',
                '00/00/0000'
            ),
            true
        )
    ) {
        return '';
    }

    return $value;
}



function mmf_slug($text)
{
    $text = mmf_decode(
        $text
    );

    if (
        class_exists('Normalizer') &&
        Normalizer::isNormalized(
            $text,
            Normalizer::FORM_D
        ) === false
    ) {
        $text = Normalizer::normalize(
            $text,
            Normalizer::FORM_D
        );
    }

    $text = preg_replace(
        '/\p{Mn}+/u',
        '',
        $text
    );

    $text = strtr(
        $text,
        array(
            'đ' => 'd',
            'Đ' => 'D'
        )
    );

    $text = strtolower(
        $text
    );

    $text = preg_replace(
        '/[^a-z0-9]+/',
        '_',
        $text
    );

    return trim(
        $text,
        '_'
    );
}


/**
 * Nhận diện tất cả field có ý nghĩa "Ngày sinh".
 *
 * CRM hiện tại có thể đồng thời có:
 * - birthday
 * - year_of_birth
 * - date_of_birth
 * - custom field cf_xxxx có nhãn Ngày sinh
 *
 * Một vài field cũ chỉ chứa 0, trong khi field khác mới chứa ngày thật.
 */
function mmf_is_birthday_definition(array $def)
{
    $fieldName =
        strtolower(
            trim(
                (string)(
                    $def['fieldname'] ??
                    ''
                )
            )
        );

    $labelSlug =
        mmf_slug(
            $def['label'] ??
            ''
        );

    $token =
        strtolower(
            trim(
                (string)(
                    $def['token'] ??
                    ''
                )
            )
        );

    $rawToken =
        strtolower(
            trim(
                (string)(
                    $def['raw_token'] ??
                    ''
                )
            )
        );

    if (
        in_array(
            $fieldName,
            array(
                'birthday',
                'year_of_birth',
                'date_of_birth',
                'birth_date',
                'dob'
            ),
            true
        )
    ) {
        return true;
    }

    if (
        in_array(
            $labelSlug,
            array(
                'ngay_sinh',
                'ngay_thang_nam_sinh',
                'ngay_thang_nam_sinh_hoc_sinh',
                'nam_sinh',
                'year_of_birth',
                'date_of_birth',
                'birth_date',
                'birthday',
                'dob'
            ),
            true
        )
    ) {
        return true;
    }

    if (
        in_array(
            $token,
            array(
                '{ngay_sinh}',
                '{birthday}',
                '{year_of_birth}',
                '{date_of_birth}',
                '{birth_date}',
                '{dob}'
            ),
            true
        )
    ) {
        return true;
    }

    return in_array(
        $rawToken,
        array(
            '{birthday}',
            '{year_of_birth}',
            '{date_of_birth}',
            '{birth_date}',
            '{dob}'
        ),
        true
    );
}


/**
 * Trả danh sách field ngày sinh theo đúng độ ưu tiên.
 * Custom field / token {ngay_sinh} được ưu tiên trước field cũ year_of_birth=0.
 */
function mmf_birthday_field_names(array $definitions)
{
    $candidates = array();

    foreach ($definitions as $def) {
        if (
            !mmf_is_birthday_definition(
                $def
            )
        ) {
            continue;
        }

        $fieldName =
            trim(
                (string)(
                    $def['fieldname'] ??
                    ''
                )
            );

        if ($fieldName === '') {
            continue;
        }

        $score = 0;

        if (
            ($def['token'] ?? '') ===
            '{ngay_sinh}'
        ) {
            $score += 300;
        }

        if (
            ($def['tablename'] ?? '') ===
            'vtiger_contactscf' ||
            strpos(
                $fieldName,
                'cf_'
            ) === 0
        ) {
            $score += 150;
        }

        $labelSlug =
            mmf_slug(
                $def['label'] ??
                ''
            );

        if (
            in_array(
                $labelSlug,
                array(
                    'ngay_sinh',
                    'ngay_thang_nam_sinh',
                    'ngay_thang_nam_sinh_hoc_sinh'
                ),
                true
            )
        ) {
            $score += 100;
        }

        if ($fieldName === 'birthday') {
            $score += 50;
        }

        /*
         * year_of_birth thường là field cũ đang chứa 0,
         * nên để ưu tiên thấp.
         */
        if ($fieldName === 'year_of_birth') {
            $score -= 20;
        }

        $candidates[] = array(
            'field' => $fieldName,
            'score' => $score
        );
    }

    usort(
        $candidates,
        function ($a, $b) {
            return $b['score'] <=> $a['score'];
        }
    );

    $result = array();

    foreach ($candidates as $candidate) {
        if (
            !in_array(
                $candidate['field'],
                $result,
                true
            )
        ) {
            $result[] =
                $candidate['field'];
        }
    }

    return $result;
}


/**
 * Chuẩn hóa ngày sinh để lọc/hiển thị.
 */
function mmf_format_birthday_value($value)
{
    if (
        mmf_is_blank_value(
            $value
        )
    ) {
        return '';
    }

    $value =
        mmf_decode(
            $value
        );

    $formats = array(
        'Y-m-d',
        'Y-m-d H:i:s',
        'd-m-Y',
        'd/m/Y',
        'Y/m/d'
    );

    foreach ($formats as $format) {
        $date =
            DateTime::createFromFormat(
                '!' . $format,
                $value
            );

        if ($date instanceof DateTime) {
            return $date->format(
                'd-m-Y'
            );
        }
    }

    return $value;
}


/**
 * Lấy ngày sinh THẬT của Contact.
 *
 * Đây là điểm quan trọng:
 * bộ lọc và Mail Merge phải dùng cùng một nguồn dữ liệu.
 */
function mmf_resolve_birthday(
    array $contact,
    array $birthdayFields
) {
    foreach ($birthdayFields as $fieldName) {
        if (
            !array_key_exists(
                $fieldName,
                $contact
            )
        ) {
            continue;
        }

        $value =
            mmf_format_birthday_value(
                $contact[$fieldName]
            );

        if ($value !== '') {
            return $value;
        }
    }

    return '';
}


function mmf_get_filter_groups(array $definitions)
{
    $groups = array(
        'Biến cơ bản' => array(
            array(
                'key' => '__full_name',
                'label' => 'Họ tên đầy đủ'
            ),
            array(
                'key' => 'email',
                'label' => 'Email chính'
            ),
            array(
                'key' => 'accountname',
                'label' => 'Trường / Account'
            )
        )
    );

    $seen = array(
        '__full_name' => true,
        'email' => true,
        'accountname' => true
    );

    $birthdayAdded = false;

    foreach ($definitions as $def) {
        $fieldName = isset($def['fieldname'])
            ? trim((string)$def['fieldname'])
            : '';

        if ($fieldName === '') {
            continue;
        }

        /*
         * Tất cả birthday/year_of_birth/custom "Ngày sinh"
         * chỉ hiện thành 1 lựa chọn duy nhất.
         */
        if (
            mmf_is_birthday_definition(
                $def
            )
        ) {
            $seen[$fieldName] = true;

            if (!$birthdayAdded) {
                $block = isset($def['blocklabel'])
                    ? mmf_decode(
                        $def['blocklabel']
                    )
                    : 'Thông Tin Liên Hệ';

                if ($block === '') {
                    $block =
                        'Thông Tin Liên Hệ';
                }

                if (!isset($groups[$block])) {
                    $groups[$block] =
                        array();
                }

                $groups[$block][] = array(
                    'key' => '__birthday',
                    'label' => 'Ngày sinh'
                );

                $birthdayAdded = true;
            }

            continue;
        }

        if (isset($seen[$fieldName])) {
            continue;
        }

        $seen[$fieldName] = true;

        $block = isset($def['blocklabel'])
            ? mmf_decode($def['blocklabel'])
            : '';

        if ($block === '') {
            $block = 'Thông tin khác';
        }

        if (!isset($groups[$block])) {
            $groups[$block] = array();
        }

        $groups[$block][] = array(
            'key' => $fieldName,
            'label' => isset($def['label'])
                ? mmf_decode($def['label'])
                : $fieldName
        );
    }

    return $groups;
}

function mmf_get_field_map(array $definitions)
{
    $map = array(
        '__full_name' => 'Họ tên đầy đủ',
        'email' => 'Email chính',
        'accountname' => 'Trường / Account',
        '__birthday' => 'Ngày sinh'
    );

    foreach ($definitions as $def) {
        $fieldName = isset($def['fieldname'])
            ? trim((string)$def['fieldname'])
            : '';

        if ($fieldName === '') {
            continue;
        }

        if (
            mmf_is_birthday_definition(
                $def
            )
        ) {
            /*
             * Hỗ trợ cả state cũ đang lưu year_of_birth/birthday/cf_xxxx.
             */
            $map[$fieldName] =
                'Ngày sinh';

            continue;
        }

        $map[$fieldName] = isset($def['label'])
            ? mmf_decode($def['label'])
            : $fieldName;
    }

    return $map;
}


/**
 * Trả metadata ngữ nghĩa cho field lọc.
 * Mọi điều kiện sau đó dùng chung metadata này để tránh mỗi field xử lý một kiểu.
 */
function mmf_filter_field_context(
    $field,
    array $definitions
) {
    if ($field === '__full_name') {
        return array(
            'kind' => 'full_name',
            'fieldname' => '__full_name',
            'label' => 'Họ tên đầy đủ',
            'uitype' => 0,
            'tablename' => ''
        );
    }

    if ($field === '__birthday') {
        return array(
            'kind' => 'birthday',
            'fieldname' => '__birthday',
            'label' => 'Ngày sinh',
            'uitype' => 5,
            'tablename' => '',
            'birthday_fields' =>
                mmf_birthday_field_names(
                    $definitions
                )
        );
    }

    foreach ($definitions as $def) {
        if (
            ($def['fieldname'] ?? '') !==
            $field
        ) {
            continue;
        }

        if (
            mmf_is_birthday_definition(
                $def
            )
        ) {
            return array(
                'kind' => 'birthday',
                'fieldname' => '__birthday',
                'label' => 'Ngày sinh',
                'uitype' => 5,
                'tablename' => '',
                'birthday_fields' =>
                    mmf_birthday_field_names(
                        $definitions
                    )
            );
        }

        $label =
            isset($def['label'])
                ? mmf_decode(
                    $def['label']
                )
                : $field;

        $labelSlug =
            mmf_slug(
                $label
            );

        $uitype =
            isset($def['uitype'])
                ? (int)$def['uitype']
                : 0;

        $kind = 'text';

        /*
         * Vtiger date/datetime UI types.
         */
        if (
            in_array(
                $uitype,
                array(
                    5,
                    6,
                    23
                ),
                true
            ) ||
            preg_match(
                '/(^|_)(ngay|date|day)(_|$)/',
                $labelSlug
            )
        ) {
            $kind = 'date';
        }

        /*
         * Checkbox: 0 vẫn là dữ liệu hợp lệ (Không/False),
         * khác với các field CRM khác nơi 0 thường là placeholder trống.
         */
        if ($uitype === 56) {
            $kind = 'boolean';
        }

        return array(
            'kind' => $kind,
            'fieldname' => $field,
            'label' => $label,
            'uitype' => $uitype,
            'tablename' =>
                (string)(
                    $def['tablename'] ??
                    ''
                )
        );
    }

    /*
     * Các field cơ bản không nhất thiết nằm trong definitions.
     */
    if ($field === 'email') {
        return array(
            'kind' => 'text',
            'fieldname' => 'email',
            'label' => 'Email chính',
            'uitype' => 13,
            'tablename' => 'vtiger_contactdetails'
        );
    }

    if ($field === 'accountname') {
        return array(
            'kind' => 'text',
            'fieldname' => 'accountname',
            'label' => 'Trường / Account',
            'uitype' => 10,
            'tablename' => 'vtiger_account'
        );
    }

    return array(
        'kind' => 'text',
        'fieldname' => $field,
        'label' => $field,
        'uitype' => 0,
        'tablename' => ''
    );
}


/**
 * Họ tên đầy đủ chỉ được xem là "đã có dữ liệu"
 * khi có CẢ phần tên và phần họ.
 *
 * Ví dụ record chỉ có "Trân" sẽ không được tính là Họ tên đầy đủ.
 */
function mmf_full_name_is_complete(
    array $contact
) {
    /*
     * Vtiger/CUSC CRM không phải Contact nào cũng tách
     * firstname + lastname giống nhau.
     *
     * Có record lưu toàn bộ "Nguyễn Anh Tuấn" trong lastname,
     * firstname để trống. Vì vậy KHÔNG được bắt buộc cả 2 cột
     * firstname và lastname đều phải có dữ liệu.
     *
     * Quy tắc đúng hơn cho "Họ tên đầy đủ":
     * - ghép firstname + lastname như cách CRM hiển thị;
     * - chuẩn hóa khoảng trắng;
     * - phải có ít nhất 2 từ.
     *
     * Ví dụ:
     * "Nguyễn Anh Tuấn" => hợp lệ
     * "Lê Thanh Duy"    => hợp lệ
     * "Trần Thị Ánh Ngọc" => hợp lệ
     * "Trân"            => không phải họ tên đầy đủ
     */
    $fullName =
        trim(
            preg_replace(
                '/\s+/u',
                ' ',
                mmf_decode(
                    $contact['firstname'] ??
                    ''
                ) .
                ' ' .
                mmf_decode(
                    $contact['lastname'] ??
                    ''
                )
            )
        );

    if (
        mmf_is_blank_value(
            $fullName
        )
    ) {
        return false;
    }

    $parts =
        preg_split(
            '/\s+/u',
            $fullName,
            -1,
            PREG_SPLIT_NO_EMPTY
        );

    /*
     * Với dữ liệu tuyển sinh hiện tại, "Họ tên đầy đủ"
     * được hiểu là có ít nhất 3 thành phần:
     * Họ + tên đệm + tên.
     *
     * Ví dụ:
     * Nguyễn Anh Tuấn      -> giữ
     * Lê Thanh Duy         -> giữ
     * Trần Thị Ánh Ngọc    -> giữ
     * Mai Anh Thư          -> giữ
     * Ngọc Trân            -> loại
     * Trân                 -> loại
     */
    return
        is_array($parts) &&
        count($parts) >= 3;
}


/**
 * Xác định một field của Contact có thiếu dữ liệu theo đúng ngữ nghĩa hay không.
 *
 * Đây là hàm trung tâm cho:
 * - Đã có dữ liệu
 * - Chưa có dữ liệu
 * - Có chứa / Không chứa
 * - Bằng / Khác
 * - Lớn hơn / Nhỏ hơn
 */
function mmf_actual_is_missing(
    array $contact,
    array $rule
) {
    $context =
        isset($rule['field_context']) &&
        is_array($rule['field_context'])
            ? $rule['field_context']
            : array(
                'kind' => 'text'
            );

    $kind =
        (string)(
            $context['kind'] ??
            'text'
        );

    if ($kind === 'full_name') {
        return !mmf_full_name_is_complete(
            $contact
        );
    }

    if ($kind === 'birthday') {
        $birthdayFields =
            isset($context['birthday_fields']) &&
            is_array($context['birthday_fields'])
                ? $context['birthday_fields']
                : (
                    isset($rule['birthday_fields']) &&
                    is_array($rule['birthday_fields'])
                        ? $rule['birthday_fields']
                        : array()
                );

        return
            mmf_resolve_birthday(
                $contact,
                $birthdayFields
            ) === '';
    }

    $actualRaw =
        mmf_contact_value(
            $contact,
            $rule['field'],
            $rule
        );

    /*
     * Checkbox 0 = "Không" vẫn là một giá trị thật.
     */
    if ($kind === 'boolean') {
        if (
            $actualRaw === 0 ||
            $actualRaw === '0'
        ) {
            return false;
        }
    }

    if (
        mmf_is_blank_value(
            $actualRaw
        )
    ) {
        return true;
    }

    /*
     * Field ngày phải có ngày hợp lệ, không chỉ có một chuỗi bất kỳ.
     */
    if ($kind === 'date') {
        return
            mmf_parse_date_value(
                $actualRaw
            ) === null;
    }

    return false;
}


/**
 * Rule tạm dùng cho danh sách gợi ý.
 */
function mmf_rule_context_for_field(
    $field,
    array $definitions
) {
    $context =
        mmf_filter_field_context(
            $field,
            $definitions
        );

    $normalizedField =
        ($context['kind'] ?? '') ===
        'birthday'
            ? '__birthday'
            : $field;

    return array(
        'field' =>
            $normalizedField,
        'field_context' =>
            $context,
        'birthday_fields' =>
            isset($context['birthday_fields'])
                ? $context['birthday_fields']
                : array()
    );
}


function mmf_operator_labels()
{
    return array(
        'contains' => 'Có chứa nội dung này',
        'not_contains' => 'Không chứa nội dung này',
        'equals' => 'Chính xác là',
        'not_equals' => 'Không phải là',
        'starts_with' => 'Bắt đầu bằng',
        'ends_with' => 'Kết thúc bằng',
        'is_empty' => 'Chưa có dữ liệu',
        'not_empty' => 'Đã có dữ liệu',
        'greater_than' => 'Lớn hơn',
        'greater_equal' => 'Lớn hơn hoặc bằng',
        'less_than' => 'Nhỏ hơn',
        'less_equal' => 'Nhỏ hơn hoặc bằng'
    );
}


function mmf_build_value_suggestions(
    array $contacts,
    array $definitions,
    $limitPerField = 50
) {
    $groups =
        mmf_get_filter_groups(
            $definitions
        );

    $fieldKeys = array();

    foreach ($groups as $fields) {
        foreach ($fields as $field) {
            if (!empty($field['key'])) {
                $fieldKeys[
                    (string)$field['key']
                ] = true;
            }
        }
    }

    $result = array();

    foreach (
        array_keys($fieldKeys)
        as
        $fieldKey
    ) {
        $seen = array();
        $values = array();

        $suggestionRule =
            mmf_rule_context_for_field(
                $fieldKey,
                $definitions
            );

        foreach ($contacts as $contact) {
            if (
                mmf_actual_is_missing(
                    $contact,
                    $suggestionRule
                )
            ) {
                continue;
            }

            $value =
                mmf_contact_value(
                    $contact,
                    $suggestionRule['field'],
                    $suggestionRule
                );

            $value = trim(
                (string)$value
            );

            /*
             * Tránh đưa mô tả quá dài vào dropdown gợi ý.
             */
            if (
                function_exists('mb_strlen')
                    ? mb_strlen($value, 'UTF-8') > 120
                    : strlen($value) > 120
            ) {
                continue;
            }

            $key = mmf_lower(
                $value
            );

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $values[] = $value;

            if (
                count($values) >=
                (int)$limitPerField
            ) {
                break;
            }
        }

        if (!empty($values)) {
            natcasesort($values);

            $result[$fieldKey] =
                array_values(
                    $values
                );
        }
    }

    return $result;
}

function mmf_parse_rules(array $post, array $definitions)
{
    $fields = isset($post['filter_field'])
        ? $post['filter_field']
        : array();

    $operators = isset($post['filter_operator'])
        ? $post['filter_operator']
        : array();

    $values = isset($post['filter_value'])
        ? $post['filter_value']
        : array();

    if (!is_array($fields)) {
        $fields = array($fields);
    }

    if (!is_array($operators)) {
        $operators = array($operators);
    }

    if (!is_array($values)) {
        $values = array($values);
    }

    $fieldMap = mmf_get_field_map(
        $definitions
    );

    $operatorMap =
        mmf_operator_labels();

    $rules = array();

    $count = max(
        count($fields),
        count($operators),
        count($values)
    );

    for ($i = 0; $i < $count; $i++) {
        $field = isset($fields[$i])
            ? trim((string)$fields[$i])
            : '';

        $operator = isset($operators[$i])
            ? trim((string)$operators[$i])
            : '';

        $value = isset($values[$i])
            ? mmf_decode($values[$i])
            : '';

        if (
            $field === '' ||
            !isset($fieldMap[$field]) ||
            !isset($operatorMap[$operator])
        ) {
            continue;
        }

        $birthdayFields =
            mmf_birthday_field_names(
                $definitions
            );

        $selectedIsBirthday =
            $field === '__birthday';

        if (!$selectedIsBirthday) {
            foreach ($definitions as $def) {
                if (
                    ($def['fieldname'] ?? '') ===
                    $field &&
                    mmf_is_birthday_definition(
                        $def
                    )
                ) {
                    $selectedIsBirthday =
                        true;
                    break;
                }
            }
        }

        if ($selectedIsBirthday) {
            $field =
                '__birthday';
        }

        $fieldContext =
            mmf_filter_field_context(
                $field,
                $definitions
            );

        /*
         * Nếu để trống giá trị ở toán tử thông thường,
         * phía dưới sẽ tự chuyển thành not_empty (Đã có dữ liệu).
         */
        /*
         * QUY ƯỚC DỄ DÙNG:
         * Nếu đã chọn trường nhưng để trống giá trị,
         * hệ thống hiểu là "Đã có dữ liệu".
         *
         * Ví dụ:
         * Address | Có chứa nội dung này | [trống]
         * => Address | Đã có dữ liệu
         */
        if (
            $value === '' &&
            !in_array(
                $operator,
                array(
                    'is_empty',
                    'not_empty'
                ),
                true
            )
        ) {
            $operator = 'not_empty';
        }

        $rules[] = array(
            'field' => $field,
            'field_label' =>
                $field === '__birthday'
                    ? 'Ngày sinh'
                    : $fieldMap[$field],
            'operator' => $operator,
            'operator_label' => $operatorMap[$operator],
            'value' => $value,
            'birthday_fields' =>
                $field === '__birthday'
                    ? $birthdayFields
                    : array(),
            'field_context' =>
                $fieldContext
        );
    }

    return $rules;
}

function mmf_parse_logic(array $post)
{
    $logic = isset($post['filter_logic'])
        ? strtolower(
            trim(
                (string)$post['filter_logic']
            )
        )
        : 'all';

    return $logic === 'any'
        ? 'any'
        : 'all';
}

function mmf_contact_value(
    array $contact,
    $field,
    array $rule = array()
) {
    if ($field === '__full_name') {
        return trim(
            mmf_decode(
                isset($contact['firstname'])
                    ? $contact['firstname']
                    : ''
            ) .
            ' ' .
            mmf_decode(
                isset($contact['lastname'])
                    ? $contact['lastname']
                    : ''
            )
        );
    }

    if ($field === '__birthday') {
        return mmf_resolve_birthday(
            $contact,
            isset($rule['birthday_fields']) &&
            is_array($rule['birthday_fields'])
                ? $rule['birthday_fields']
                : array()
        );
    }

    if (!array_key_exists($field, $contact)) {
        return '';
    }

    $value = $contact[$field];

    if (
        is_array($value) ||
        is_object($value)
    ) {
        return '';
    }

    return mmf_decode($value);
}

function mmf_parse_number($value)
{
    if (
        $value === null ||
        is_array($value) ||
        is_object($value)
    ) {
        return null;
    }

    $value = trim(
        str_replace(
            ',',
            '.',
            (string)$value
        )
    );

    if ($value === '') {
        return null;
    }

    if (!is_numeric($value)) {
        return null;
    }

    return (float)$value;
}

function mmf_parse_date_value($value)
{
    $value = trim((string)$value);

    if (
        mmf_is_blank_value(
            $value
        )
    ) {
        return null;
    }

    $formats = array(
        'Y-m-d',
        'Y-m-d H:i:s',
        'd-m-Y',
        'd/m/Y',
        'Y/m/d'
    );

    foreach ($formats as $format) {
        $date = DateTime::createFromFormat(
            '!' . $format,
            $value
        );

        if (
            $date instanceof DateTime &&
            $date->format($format) === $value
        ) {
            return $date->getTimestamp();
        }
    }

    return null;
}

function mmf_compare_order(
    $actual,
    $expected
) {
    $aNumber = mmf_parse_number($actual);
    $bNumber = mmf_parse_number($expected);

    if (
        $aNumber !== null &&
        $bNumber !== null
    ) {
        return $aNumber <=> $bNumber;
    }

    $aDate = mmf_parse_date_value($actual);
    $bDate = mmf_parse_date_value($expected);

    if (
        $aDate !== null &&
        $bDate !== null
    ) {
        return $aDate <=> $bDate;
    }

    return strcmp(
        mmf_lower($actual),
        mmf_lower($expected)
    );
}

function mmf_rule_matches(
    array $contact,
    array $rule
) {
    $actualRaw =
        mmf_contact_value(
            $contact,
            $rule['field'],
            $rule
        );

    $expectedRaw =
        isset($rule['value'])
            ? $rule['value']
            : '';

    $operator =
        isset($rule['operator'])
            ? (string)$rule['operator']
            : '';

    $missing =
        mmf_actual_is_missing(
            $contact,
            $rule
        );

    /*
     * ======================================================
     * 1. CÓ / CHƯA CÓ DỮ LIỆU
     * ======================================================
     */
    if ($operator === 'is_empty') {
        return $missing;
    }

    if ($operator === 'not_empty') {
        return !$missing;
    }

    /*
     * Mọi phép so sánh khác chỉ áp dụng cho Contact thực sự có dữ liệu.
     * Contact trống không được tự động lọt qua "Không chứa" hay "Không phải là".
     */
    if ($missing) {
        return false;
    }

    /*
     * Nếu toán tử cần giá trị mà người dùng không nhập,
     * parse_rules() thường đã đổi thành not_empty.
     * Đây là lớp an toàn cuối.
     */
    if (
        trim(
            (string)$expectedRaw
        ) === ''
    ) {
        return false;
    }

    $actual =
        mmf_normalized_value(
            $actualRaw
        );

    $expected =
        mmf_normalized_value(
            $expectedRaw
        );

    $context =
        isset($rule['field_context']) &&
        is_array($rule['field_context'])
            ? $rule['field_context']
            : array(
                'kind' => 'text'
            );

    $kind =
        (string)(
            $context['kind'] ??
            'text'
        );

    /*
     * Với ngày/ngày sinh: "Chính xác là" so theo ngày,
     * không phụ thuộc người dùng nhập dd-mm-YYYY hay YYYY-mm-dd.
     */
    if (
        in_array(
            $kind,
            array(
                'date',
                'birthday'
            ),
            true
        )
    ) {
        $aDate =
            mmf_parse_date_value(
                $actual
            );

        $bDate =
            mmf_parse_date_value(
                $expected
            );

        if (
            $aDate !== null &&
            $bDate !== null
        ) {
            if ($operator === 'equals') {
                return $aDate === $bDate;
            }

            if ($operator === 'not_equals') {
                return $aDate !== $bDate;
            }

            if ($operator === 'greater_than') {
                return $aDate > $bDate;
            }

            if ($operator === 'greater_equal') {
                return $aDate >= $bDate;
            }

            if ($operator === 'less_than') {
                return $aDate < $bDate;
            }

            if ($operator === 'less_equal') {
                return $aDate <= $bDate;
            }
        }
    }

    /*
     * Với phép lớn hơn/nhỏ hơn: ưu tiên số nếu cả hai vế là số.
     */
    if (
        in_array(
            $operator,
            array(
                'greater_than',
                'greater_equal',
                'less_than',
                'less_equal'
            ),
            true
        )
    ) {
        $aNumber =
            mmf_parse_number(
                $actual
            );

        $bNumber =
            mmf_parse_number(
                $expected
            );

        if (
            $aNumber !== null &&
            $bNumber !== null
        ) {
            switch ($operator) {
                case 'greater_than':
                    return $aNumber > $bNumber;

                case 'greater_equal':
                    return $aNumber >= $bNumber;

                case 'less_than':
                    return $aNumber < $bNumber;

                case 'less_equal':
                    return $aNumber <= $bNumber;
            }
        }

        /*
         * Không đem text không phải số/ngày ra so sánh "lớn/nhỏ".
         * Tránh kết quả sai kiểu "abc" > 20.
         */
        return false;
    }

    $a =
        mmf_lower(
            $actual
        );

    $b =
        mmf_lower(
            $expected
        );

    switch ($operator) {
        case 'contains':
            return strpos(
                $a,
                $b
            ) !== false;

        case 'not_contains':
            return strpos(
                $a,
                $b
            ) === false;

        case 'equals':
            return $a === $b;

        case 'not_equals':
            return $a !== $b;

        case 'starts_with':
            return strpos(
                $a,
                $b
            ) === 0;

        case 'ends_with':
            return substr(
                $a,
                -strlen($b)
            ) === $b;
    }

    return false;
}

function mmf_apply_rules(
    array $contacts,
    array $rules,
    $logic = 'all'
) {
    if (empty($rules)) {
        return $contacts;
    }

    $logic = $logic === 'any'
        ? 'any'
        : 'all';

    $result = array();

    foreach ($contacts as $contact) {
        $matches = array();

        foreach ($rules as $rule) {
            $matches[] = mmf_rule_matches(
                $contact,
                $rule
            );
        }

        if ($logic === 'any') {
            $keep = in_array(
                true,
                $matches,
                true
            );
        } else {
            $keep = !in_array(
                false,
                $matches,
                true
            );
        }

        if ($keep) {
            $result[] = $contact;
        }
    }

    return $result;
}

function mmf_contact_ids(array $contacts)
{
    $ids = array();

    foreach ($contacts as $contact) {
        $id = isset($contact['contactid'])
            ? (int)$contact['contactid']
            : 0;

        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return array_values(
        array_unique($ids)
    );
}
