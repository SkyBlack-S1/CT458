<?php
/** Opt-in read-only local smoke check. Prints counts and checks only, never contacts. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (!in_array(($argv[1] ?? ''), ['--read-local-contacts', '--scan-all-local-contacts'], true)) {
    fwrite(STDERR, "Usage: php automessage/tests/check-local-admin.php --read-local-contacts|--scan-all-local-contacts\n"); exit(1);
}
chdir(dirname(__DIR__, 2));
ob_start();
try {
    require_once 'config.php';
    require_once 'vendor/autoload.php';
    require_once 'include/Webservices/Relation.php';
    require_once 'vtlib/Vtiger/Module.php';
    require_once 'includes/main/WebUI.php';
    require_once 'automessage/src/Admin.php';
    require_once 'automessage/src/CampaignStore.php';
    require_once 'automessage/src/ContactDuplicateAudit.php';
    require_once 'automessage/src/ContactTimeline.php';
    require_once 'automessage/src/PhoneSelection.php';
    $view = Vtiger_Loader::getComponentClassName('View', 'AutoMessage', 'Settings:Vtiger');
    $action = Vtiger_Loader::getComponentClassName('Action', 'AutoMessage', 'Settings:Vtiger');
    $historyAction = Vtiger_Loader::getComponentClassName('Action', 'AutoMessageHistory', 'Contacts');
    if ($view !== 'Settings_Vtiger_AutoMessage_View' || $action !== 'Settings_Vtiger_AutoMessage_Action') {
        throw new RuntimeException('Route resolution failed');
    }
    if ($historyAction !== 'Contacts_AutoMessageHistory_Action') throw new RuntimeException('History route failed');
    $repository = new \Cusc\AutoMessage\AdminContacts(PearDatabase::getInstance());
    $page = $repository->page('', 1, false);
    if (($argv[1] ?? '') === '--scan-all-local-contacts') {
        $report = $repository->duplicateReportFiltered('', false);
        if ($report['checked'] !== $page['total']) {
            throw new RuntimeException('Full filtered scan missed Contact rows');
        }
        $result = ['filtered_scan' => 'OK', 'contacts_checked' => $report['checked'],
            'duplicate_groups' => count($report['duplicate_groups']),
            'duplicate_contacts' => $report['duplicate_contacts'],
            'invalid_contacts' => count($report['invalid_contacts']),
            'contact_values_printed' => false, 'writes_to_crm' => false];
        ob_end_clean();
        echo json_encode($result, JSON_PRETTY_PRINT), PHP_EOL;
        exit(0);
    }
    $filtered = $repository->page('AUTOMESSAGE_SYNTHETIC_NO_MATCH_2026', 1, true);
    $statusOptions = $repository->statuses();
    $statusPage = $statusOptions ? $repository->page('', 1, false, array_slice($statusOptions, 0, 2)) : null;
    $db = PearDatabase::getInstance();
    $schoolNameResult = $db->pquery("SELECT a.accountname FROM vtiger_contactdetails c
        INNER JOIN vtiger_crmentity e ON e.crmid = c.contactid AND e.deleted = 0
        INNER JOIN vtiger_crmentity ae ON ae.crmid = c.accountid AND ae.deleted = 0
        INNER JOIN vtiger_account a ON a.accountid = ae.crmid
        WHERE TRIM(a.accountname) <> '' ORDER BY c.contactid DESC LIMIT 1", []);
    if (!$schoolNameResult) throw new RuntimeException('Organization lookup failed');
    $schoolNameRow = $db->fetchByAssoc($schoolNameResult, -1, false);
    $schoolName = trim((string) ($schoolNameRow['accountname'] ?? ''));
    $schoolPage = null;
    if ($schoolName !== '') {
        $schoolPage = $repository->page('', 1, false, [], mb_substr($schoolName, 0, 100, 'UTF-8'));
        if ($schoolPage['total'] < 1 || !$schoolPage['contacts']) {
            throw new RuntimeException('Organization filter returned no matching Contacts');
        }
        foreach ($schoolPage['contacts'] as $contact) {
            if (!str_contains(mb_strtolower($contact['organization'], 'UTF-8'),
                mb_strtolower(mb_substr($schoolName, 0, 100, 'UTF-8'), 'UTF-8'))) {
                throw new RuntimeException('Organization filter returned a nonmatching Contact');
            }
        }
    }
    $nineDigitResult = $db->pquery("SELECT c.contactid FROM vtiger_contactdetails c
        INNER JOIN vtiger_crmentity e ON e.crmid = c.contactid AND e.deleted = 0
        WHERE c.mobile REGEXP '^[35789][0-9]{8}$' ORDER BY c.contactid DESC LIMIT 1", []);
    if (!$nineDigitResult) throw new RuntimeException('Phone shape lookup failed');
    $nineDigitRow = $db->fetchByAssoc($nineDigitResult, -1, false);
    $nineDigitStatus = 'NO_SAMPLE';
    if ($nineDigitRow) {
        $normalized = $repository->selected([(int) $nineDigitRow['contactid']]);
        if (count($normalized) !== 1 || $normalized[0]['normalized_phone'] === '') {
            throw new RuntimeException('Nine-digit phone was not normalized');
        }
        $nineDigitStatus = 'OK';
    }
    $selectedDuplicates = \Cusc\AutoMessage\AdminContacts::duplicateReport($page['contacts']);
    if ($selectedDuplicates['checked'] !== count($page['contacts'])) {
        throw new RuntimeException('Selected-list duplicate check failed');
    }
    $cleaned = \Cusc\AutoMessage\PhoneSelection::clean($page['contacts']);
    if ($cleaned['counts']['kept'] + $cleaned['counts']['removed'] !== count($page['contacts'])) {
        throw new RuntimeException('Phone cleanup lost a Contact');
    }
    $campaignStore = \Cusc\AutoMessage\CampaignStore::connect($dbconfig);
    $campaigns = $campaignStore->recent(1);
    $crmTimeline = $page['contacts']
        ? (new \Cusc\AutoMessage\ContactTimeline(PearDatabase::getInstance()))->crmEvents($page['contacts'][0]['id'])
        : [];
    $campaignTimeline = $page['contacts'] ? $campaignStore->contactEvents($page['contacts'][0]['id']) : [];
    $firstValidPhone = null;
    foreach ($page['contacts'] as $row) {
        if ($row['normalized_phone'] !== '') { $firstValidPhone = $row; break; }
    }
    $duplicateCheck = $firstValidPhone
        ? (new \Cusc\AutoMessage\ContactDuplicateAudit(PearDatabase::getInstance()))->check([$firstValidPhone])
        : ['selected_with_matches' => 0];
    $selectedCount = 0;
    if ($page['contacts']) {
        $selectedCount = count($repository->selected([$page['contacts'][0]['id']]));
    }
    $result = ['routes' => 'OK', 'history_route' => 'OK', 'list_query' => 'OK', 'filter_query' => 'OK',
        'status_options' => count($statusOptions), 'multi_status_query' => $statusPage ? 'OK' : 'NO_STATUSES',
        'school_filter' => $schoolPage ? 'OK' : 'NO_LINKED_ORGANIZATION',
        'nine_digit_phone' => $nineDigitStatus, 'selected_duplicate_check' => 'OK',
        'phone_cleanup' => 'OK', 'phone_cleanup_kept' => $cleaned['counts']['kept'],
        'phone_cleanup_removed' => $cleaned['counts']['removed'],
        'campaign_tables' => 'OK', 'campaigns_checked' => count($campaigns),
        'crm_timeline_query' => 'OK', 'crm_timeline_events' => count($crmTimeline),
        'campaign_timeline_query' => 'OK', 'campaign_timeline_events' => count($campaignTimeline),
        'duplicate_audit' => $firstValidPhone ? 'OK' : 'NO_VALID_PHONE_ON_FIRST_PAGE',
        'page_size' => count($page['contacts']), 'selection_count' => $selectedCount,
        'contact_values_printed' => false, 'writes_to_crm' => false];
    ob_end_clean();
    echo json_encode($result, JSON_PRETTY_PRINT), PHP_EOL;
} catch (Throwable $error) {
    ob_end_clean();
    fwrite(STDERR, 'Local smoke check failed (' . get_class($error) . '). Check CRM configuration; details withheld to avoid exposing data.' . PHP_EOL);
    exit(1);
}
