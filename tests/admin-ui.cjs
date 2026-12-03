// Dependency-free UI state tests with synthetic contacts. Does not connect to CRM.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Element {
    constructor(tag = 'div') { this.tag = tag; this.children = []; this.events = {}; this.dataset = {}; this.value = ''; this.checked = false; this.hidden = false; this.disabled = false; this.textContent = ''; }
    addEventListener(event, fn) { (this.events[event] ||= []).push(fn); }
    append(...children) { this.children.push(...children); }
    replaceChildren(...children) { this.children = children; }
    setAttribute(key, value) { this[key] = value; }
    removeAttribute(key) { delete this[key]; }
    querySelectorAll(selector) {
        const candidates = this === get('admin') ? [...elements.values(), ...flatten(this)] : flatten(this);
        return candidates.filter(item => selector === 'input' ? item.tag === 'input' : ['button', 'input', 'select', 'textarea'].includes(item.tag));
    }
    focus() {}
    click() { if (this.tag === 'a' && this.download) downloads.push(this.download); }
    remove() {}
    setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end; }
    scrollIntoView() {}
}
function flatten(element) { return element.children.flatMap(child => [child, ...flatten(child)]); }
const elements = new Map();
const downloads = [];
const blobs = [];
const template = fs.readFileSync(__dirname + '/../ui/admin.php', 'utf8');
for (const match of template.matchAll(/<(\w+)[^>]*\bid="(am-[^"]+)"[^>]*>/g)) elements.set(match[2], new Element(match[1]));
const get = id => elements.get('am-' + id);
get('preview-panel').hidden = true;
get('export-filtered-duplicates').hidden = true;
get('personal-qr').hidden = true;
get('personal-qr-help').hidden = true;
get('personal-stranger').checked = true;
const maliciousName = '<img src=x onerror=alert(1)>';
const contacts = Array.from({length: 26}, (_, index) => ({id: index + 1,
    name: index === 0 ? maliciousName : index === 2 ? '=HYPERLINK("x","y")' : 'Synthetic ' + (index + 1),
    recipient_phone: index === 0 ? '900000001' : index === 1 ? '0900000001' : 'TEST_PHONE',
    normalized_phone: index < 2 ? '84900000001' : '',
    mobile: index === 0 ? '900000001' : index === 1 ? '0900000001' : 'TEST_PHONE', phone: '',
    organization: index < 3 ? 'THPT A' : 'Synthetic Org', status: index % 2 ? 'Theo dõi' : 'Quan tâm'}));
function duplicateResult(selected) {
    const repeated = selected.filter(row => row.normalized_phone === '84900000001');
    return {checked: selected.length, duplicate_contacts: repeated.length >= 2 ? repeated.length : 0,
        duplicate_groups: repeated.length >= 2 ? [{phone: '0900000001', contacts: repeated.map(row => ({id: row.id, name: row.name, phone: row.recipient_phone}))}] : [],
        invalid_contacts: selected.filter(row => !row.normalized_phone).map(row => ({id: row.id, name: row.name, phone: row.recipient_phone}))};
}
function cleanSelected(selected) {
    const seen = new Set(); const kept = []; const removed = [];
    selected.forEach(contact => {
        const reason = !contact.recipient_phone ? 'MISSING_PHONE'
            : !contact.normalized_phone ? 'INVALID_PHONE'
            : seen.has(contact.normalized_phone) ? 'SAME_NORMALIZED_PHONE' : '';
        if (reason) removed.push({id: contact.id, name: contact.name, phone: contact.recipient_phone, reason,
            duplicate_of_contact_id: reason === 'SAME_NORMALIZED_PHONE' ? kept.find(row => row.normalized_phone === contact.normalized_phone)?.id : null});
        else { seen.add(contact.normalized_phone); kept.push(contact); }
    });
    return {contacts: kept, removed, counts: {kept: kept.length, removed: removed.length}};
}
const calls = [];
class TestFormData extends URLSearchParams {
    set(key, value) { super.set(key, typeof value === 'object' ? value.name : value); }
}
let stored = {contacts: [], body: '', saved_at: null};
let campaigns = [];
let failNext = false;
let personalMockState = {phase: 'CONNECTED', connected: true, send_enabled: true, account_id: 'TEST_ACCOUNT'};
let personalMockSendStatus = 'API_ACCEPTED';
let campaignPreviewSkipId = 0;
let personalQueuedCount = 0;
let friendFailureId = 0;
let campaignFailureContactId = 0;
const context = {
    document: {readyState: 'complete', visibilityState: 'visible', body: new Element('body'), contains: () => true,
        getElementById: id => elements.get(id), createElement: tag => new Element(tag), querySelector: () => null},
    window: {csrfMagicToken: 'TEST_CSRF', csrfMagicName: '__vtrftk', confirm: () => true,
        prompt: () => 'Synthetic personal campaign',
        crypto: {getRandomValues: values => values.fill(7)}},
    URLSearchParams, FormData: TestFormData, Blob, URL: {createObjectURL: blob => { blobs.push(blob); return 'blob:synthetic'; }, revokeObjectURL: () => {}},
    setTimeout: callback => callback(), clearTimeout: () => {}, setInterval: () => 1, clearInterval: () => {}, console,
    fetch: async (_url, options) => {
        const data = new URLSearchParams(options.body); calls.push(data);
        assert.equal(options.method, 'POST'); assert.equal(options.credentials, 'same-origin'); assert.equal(data.get('__vtrftk'), 'TEST_CSRF');
        if (failNext) { failNext = false; throw new Error('Synthetic network failure'); }
        const operation = data.get('operation'); let result;
        if (operation === 'config') result = {ready: true, templates: [{id: 'TEST_TEMPLATE', label: 'Synthetic approved', unit_price_vnd: 800}], max_send: 8, contact_statuses: ['Quan tâm', 'Theo dõi'], campaign_send_enabled: true};
        else if (operation === 'filter_suggestions') {
            const values = data.get('field') === 'accountname' ? ['THPT A', 'THPT Phạm Hùng']
                : data.get('field') === 'cf_2050' ? ['Quan tâm', 'Theo dõi'] : ['Đăng ký'];
            result = {values: values.filter(value => value.toLowerCase().includes((data.get('query') || '').toLowerCase()))};
        }
        else if (operation === 'import_preflight') {
            assert.equal(data.get('csv'), 'synthetic.csv');
            result = {counts: {rows: 3, duplicate_in_file: 1, already_in_crm: 1},
                crm_numbers_compared: 100, examples: [{csv_line: 3, issues: ['duplicate_in_file']}], writes_to_crm: false};
        }
        else if (operation === 'draft') result = stored;
        else if (operation === 'personal_status') result = personalMockState;
        else if (operation === 'personal_connect') {
            personalMockState = {phase: 'QR_PENDING', connected: false, send_enabled: false};
            result = personalMockState;
        }
        else if (operation === 'personal_qr') result = {phase: 'QR_PENDING', image: 'dGVzdA=='};
        else if (operation === 'personal_disconnect') {
            assert.equal(data.get('confirmed'), '1');
            personalMockState = {phase: 'LOGIN_REQUIRED', connected: false, send_enabled: false};
            result = personalMockState;
        }
        else if (operation === 'personal_preview') {
            const ids = data.getAll('ids[]').map(Number);
            result = {messages: contacts.filter(row => ids.includes(row.id)).map(row =>
                ({...row, content: data.get('body').replaceAll('{{full_name}}', row.name), status: 'READY'})),
                skipped: [], preview_token: 'TEST_PERSONAL_PREVIEW'};
        } else if (operation === 'personal_campaign_preview') {
            const ids = data.getAll('ids[]').map(Number);
            result = {messages: contacts.filter(row => ids.includes(row.id) && row.id !== campaignPreviewSkipId).map(row =>
                ({...row, content: data.get('body').replaceAll('{{full_name}}', row.name), status: 'READY_TO_SEND'})),
                skipped: campaignPreviewSkipId ? [{id: campaignPreviewSkipId, reason: 'INVALID_PHONE'}] : [],
                preview_token: 'TEST_PERSONAL_CAMPAIGN_PREVIEW'};
        } else if (operation === 'personal_queue_send') {
            assert.equal(data.get('preview_token'), 'TEST_PERSONAL_CAMPAIGN_PREVIEW');
            assert.equal(data.get('confirmed'), '1');
            const ids = data.getAll('ids[]').map(Number);
            assert.equal(data.get('confirm_count'), String(ids.length));
            const campaign = {id: String.fromCharCode(99 + personalQueuedCount++).repeat(32),
                name: data.get('name'), channel: 'ZALO_PERSONAL',
                status: 'QUEUED', total_selected: ids.length, total_ready: ids.length,
                total_duplicate: 0, total_ineligible: 0, filters: {account_id: 'TEST_ACCOUNT'},
                created_at: '2026-11-24 01:00:00', recipients: contacts.filter(row => ids.includes(row.id)).map(row => ({
                    contact_id: row.id, contact_name: row.name, normalized_phone: row.recipient_phone,
                    crm_status: row.status, status: 'PENDING', reason: ''}))};
            campaigns.push(campaign);
            result = {campaign_id: campaign.id, status: 'QUEUED', total: ids.length};
        } else if (operation === 'personal_process_next') {
            const campaign = campaigns.find(row => row.id === data.get('campaign_id'));
            const recipient = campaign.recipients.find(row => row.status === 'PENDING');
            if (recipient) {
                recipient.status = recipient.contact_id === campaignFailureContactId
                    ? 'UNKNOWN_OUTCOME' : personalMockSendStatus;
                if (recipient.status === 'API_REJECTED') recipient.error_code = 'NOT_FRIEND';
            }
            const remaining = campaign.recipients.filter(row => row.status === 'PENDING').length;
            if (!remaining) campaign.status = campaign.recipients.some(row => row.status === 'UNKNOWN_OUTCOME')
                ? 'NEEDS_RECONCILIATION' : 'PROCESSED';
            result = {campaign_id: campaign.id, status: campaign.status, remaining,
                item: recipient ? {contact_id: recipient.contact_id, status: recipient.status} : null};
        } else if (operation === 'personal_recover_stale') {
            assert.equal(data.get('confirmed'), '1');
            const campaign = campaigns.find(row => row.id === data.get('campaign_id'));
            const inFlight = campaign.recipients.filter(row => row.status === 'PROCESSING');
            inFlight.forEach(row => { row.status = 'UNKNOWN_OUTCOME'; });
            campaign.status = 'NEEDS_RECONCILIATION';
            result = {campaign_id: campaign.id, marked_unknown: inFlight.length, status: campaign.status};
        } else if (operation === 'personal_friend_request') {
            const ids = data.getAll('ids[]').map(Number);
            assert.ok(ids.length <= 3);
            assert.equal(data.get('confirmed'), '1');
            assert.equal(data.get('confirm_count'), String(ids.length));
            result = {results: ids.map(id => ({id, name: contacts.find(row => row.id === id).name,
                status: id === friendFailureId ? 'LOOKUP_FAILED' : 'REQUEST_SENT',
                reason: id === friendFailureId ? 'FIND_USER_FAILED' : null}))};
        } else if (operation === 'personal_friend_status') {
            const ids = data.getAll('ids[]').map(Number);
            assert.ok(ids.length <= 10);
            result = {results: ids.map(id => ({id, status: id === 1 ? 'ALREADY_FRIEND' : 'PENDING_REQUEST'}))};
        } else if (operation === 'personal_send') {
            assert.equal(data.get('preview_token'), 'TEST_PERSONAL_PREVIEW');
            assert.equal(data.get('confirmed'), '1');
            assert.equal(data.get('confirm_count'), '1');
            result = {channel: 'personal', results: data.getAll('ids[]').map(id => ({id: Number(id),
                status: personalMockSendStatus, message_id: personalMockSendStatus === 'API_ACCEPTED' ? 'TEST_PERSONAL_MSG' : null}))};
        }
        else if (operation === 'list') {
            const page = Number(data.get('page'));
            const statuses = data.getAll('statuses[]');
            const school = data.get('school').toLowerCase();
            const filtered = contacts.filter(row => (!statuses.length || statuses.includes(row.status))
                && (!school || row.organization.toLowerCase().includes(school)));
            result = {contacts: filtered.slice((page - 1) * 25, page * 25), page, total: filtered.length, has_more: page * 25 < filtered.length};
        } else if (operation === 'personal_contact_statuses') {
            const ids = data.getAll('ids[]').map(Number);
            assert.ok(ids.length <= 25);
            result = {statuses: ids.filter(id => id >= 2 && id <= 5).map(id => ({
                contact_id: id, status: ({2: 'API_ACCEPTED', 3: 'API_REJECTED',
                    4: 'READY', 5: 'SKIPPED_DUPLICATE'})[id],
                error_code: id === 3 ? 'NOT_FRIEND' : null, message_id: null
            }))};
        } else if (operation === 'select_filtered') {
            const statuses = data.getAll('statuses[]');
            const school = data.get('school').toLowerCase();
            result = {contacts: contacts.filter(row => (!statuses.length || statuses.includes(row.status))
                && (!school || row.organization.toLowerCase().includes(school)))};
        } else if (operation === 'select_across_pages') {
            const statuses = data.getAll('statuses[]');
            const school = data.get('school').toLowerCase();
            const filtered = contacts.filter(row => (!statuses.length || statuses.includes(row.status))
                && (!school || row.organization.toLowerCase().includes(school)));
            result = {contacts: filtered.slice(0, 100), total: filtered.length};
        } else if (operation === 'check_duplicates') {
            const ids = data.getAll('ids[]').map(Number);
            result = duplicateResult(contacts.filter(row => ids.includes(row.id)));
        } else if (operation === 'clean_phones') {
            const ids = data.getAll('ids[]').map(Number);
            result = cleanSelected(ids.map(id => contacts.find(row => row.id === id)));
        } else if (operation === 'check_filtered_duplicates') {
            const statuses = data.getAll('statuses[]');
            const school = data.get('school').toLowerCase();
            result = duplicateResult(contacts.filter(row => (!statuses.length || statuses.includes(row.status))
                && (!school || row.organization.toLowerCase().includes(school))));
        } else if (operation === 'dry_run') {
            result = {counts: {READY: data.getAll('ids[]').length, SKIPPED_DUPLICATE: 0, NOT_ELIGIBLE: 0},
                estimated_cost_vnd: data.getAll('ids[]').length * 800, sent: false};
        } else if (operation === 'campaign_recent') {
            result = {campaigns};
        } else if (operation === 'campaign_create') {
            assert.match(data.get('request_id'), /^[a-f0-9]{32}$/);
            assert.equal(data.get('school'), 'THPT A');
            const ids = data.getAll('ids[]').map(Number);
            const campaign = {id: 'a'.repeat(32), name: data.get('name'), status: 'DRAFT',
                total_selected: ids.length, total_ready: ids.length, total_duplicate: 0, total_ineligible: 0,
                estimated_cost_vnd: ids.length * 800,
                filters: {search: data.get('search'), school: data.get('school'),
                    statuses: data.getAll('statuses[]'), phone_only: data.get('phone_only') === '1'},
                created_at: '2026-10-27 01:00:00', recipients: contacts.filter(row => ids.includes(row.id)).map(row => ({
                    contact_id: row.id, contact_name: row.name, normalized_phone: row.recipient_phone,
                    crm_status: row.status, status: 'READY', reason: '',
                }))};
            campaigns = [campaign];
            result = {id: campaign.id, counts: {READY: ids.length, SKIPPED_DUPLICATE: 0, NOT_ELIGIBLE: 0}, sent: false};
        } else if (operation === 'personal_create_campaign') {
            assert.equal(data.get('confirmed'), '1');
            assert.equal(data.get('allow_stranger'), '1');
            const ids = data.getAll('ids[]').map(Number);
            const campaign = {id: 'b'.repeat(32), name: data.get('name'), channel: 'ZALO_PERSONAL',
                status: 'DRAFT', total_selected: ids.length, total_ready: ids.length,
                total_duplicate: 0, total_ineligible: 0, estimated_cost_vnd: null,
                filters: {account_id: 'TEST_ACCOUNT'}, created_at: '2026-11-24 01:00:00',
                recipients: contacts.filter(row => ids.includes(row.id)).map(row => ({
                    contact_id: row.id, contact_name: row.name, normalized_phone: row.recipient_phone,
                    crm_status: row.status, status: 'READY', reason: ''}))};
            campaigns.push(campaign);
            result = {id: campaign.id, counts: {READY: ids.length, SKIPPED_DUPLICATE: 0, NOT_ELIGIBLE: 0}};
        } else if (operation === 'campaign_detail') {
            result = campaigns.find(row => row.id === data.get('campaign_id'));
        } else if (operation === 'campaign_export') {
            result = {filename: 'zalo-campaign-' + data.get('campaign_id') + '.csv', csv: 'Synthetic CSV'};
        } else if (operation === 'campaign_enqueue') {
            assert.equal(data.get('confirmed'), '1');
            assert.equal(data.get('confirm_count'), '1');
            campaigns[0].status = 'QUEUED';
            result = {campaign_id: campaigns[0].id, status: 'QUEUED', sent: false};
        } else if (operation === 'campaign_control') {
            const command = data.get('command');
            if (command === 'pause') campaigns[0].status = 'PAUSED';
            else if (command === 'resume') campaigns[0].status = 'QUEUED';
            else if (command === 'cancel') {
                assert.equal(data.get('confirmed'), '1');
                campaigns[0].status = 'CANCELLED';
                campaigns[0].recipients.forEach(recipient => { recipient.status = 'CANCELLED'; });
            } else throw new Error('Unexpected control command: ' + command);
            result = {campaign_id: campaigns[0].id, status: campaigns[0].status};
        } else if (operation === 'preview' || operation === 'save') {
            const ids = data.getAll('ids[]').map(Number);
            result = {messages: contacts.filter(row => ids.includes(row.id)).map(row => ({...row, content: data.get('body').replaceAll('{{full_name}}', row.name), status: 'NOT_CONFIGURED'})), saved_at: '2026-10-08T01:00:00Z'};
            if (operation === 'save') stored = {contacts: result.messages, body: data.get('body'), saved_at: result.saved_at};
        } else if (operation === 'clear') { stored = {contacts: [], body: '', saved_at: null}; result = {cleared: true}; }
        else if (operation === 'template_preview') {
            const ids = data.getAll('ids[]').map(Number);
            const cleaned = cleanSelected(ids.map(id => contacts.find(row => row.id === id)));
            result = {messages: cleaned.contacts.map(row => ({...row, content: 'Mẫu ZBS · student_name: ' + row.name, status: 'READY_TO_SEND'})),
                skipped: cleaned.removed, preview_token: cleaned.contacts.length ? 'TEST_PREVIEW' : ''};
        } else if (operation === 'send') {
            assert.equal(data.get('preview_token'), 'TEST_PREVIEW');
            assert.equal(data.get('confirmed'), '1');
            result = {results: data.getAll('ids[]').map(id => ({id: Number(id), status: 'API_ACCEPTED', message_id: 'TEST_MSG'}))};
        } else if (operation === 'delivery_status') {
            result = {results: data.getAll('ids[]').map(id => ({id: Number(id), status: 'DELIVERED', message_id: 'TEST_MSG'}))};
        }
        else throw new Error('Unexpected operation: ' + operation);
        return {ok: true, json: async () => ({success: true, result})};
    }
};
const settle = () => new Promise(resolve => setImmediate(resolve));
async function fire(element, event = 'click') {
    for (const fn of element.events[event] || []) await fn({preventDefault() {}});
    await settle();
}
(async () => {
    vm.runInNewContext(fs.readFileSync(__dirname + '/../../layouts/v7/modules/Settings/Vtiger/resources/AutoMessage.js', 'utf8'), context);
    await settle();
    assert.equal(get('contacts').children.length, 25);
    assert.equal(get('contacts').children[0].children[5].children[0].textContent, 'Chưa có kết quả chiến dịch');
    assert.equal(get('contacts').children[1].children[5].children[0].textContent, 'Đã gửi · API tiếp nhận',
        'contact list shows persisted latest personal send result');
    assert.equal(get('contacts').children[2].children[5].children[0].textContent, 'Gửi tin nhắn lỗi',
        'contact list shows a failed personal send result');
    assert.equal(get('contacts').children[3].children[5].children[0].textContent, 'Chưa gửi · Bản nháp');
    assert.equal(get('contacts').children[4].children[5].children[0].textContent, 'Không gửi · Trùng số');
    await fire(get('school'), 'focus');
    assert.equal(get('school-values').children.some(option => option.value === 'THPT Phạm Hùng'), true,
        'school input suggests existing CRM organizations');
    await fire(get('add-rule'));
    const statusRule = get('rule-list').children[0];
    statusRule.children[0].value = 'cf_2050'; await fire(statusRule.children[0], 'change');
    await fire(statusRule.children[2], 'focus');
    assert.equal(statusRule.children[4].children.some(option => option.value === 'Quan tâm'), true,
        'customer status uses the same advanced rule and suggests configured values');
    statusRule.children[2].value = 'Quan tâm'; await fire(get('filter'), 'submit');
    assert.equal(JSON.parse(calls.filter(data => data.get('operation') === 'list').at(-1).get('rules'))[0].field,
        'cf_2050');
    await fire(get('reset-filter'));
    assert.equal(get('rule-list').children.length, 0);
    await fire(get('check-filtered-duplicates'));
    assert.equal(get('filter-duplicate-results').hidden, false);
    assert.equal(get('filter-duplicate-results').children[0].textContent.includes('26 liên hệ'), true,
        'filtered duplicate check scans both pages without selecting Contacts');
    assert.equal(get('count').textContent, '0 / 100 đã chọn');
    const selectionsBeforeSearch = calls.filter(data => data.get('operation') === 'select_filtered').length;
    const checksBeforeSearch = calls.filter(data => data.get('operation') === 'check_filtered_duplicates').length;
    get('school').value = 'THPT A'; await fire(get('check-filtered-duplicates'));
    assert.equal(calls.filter(data => data.get('operation') === 'check_filtered_duplicates').length, checksBeforeSearch,
        'unapplied school filter cannot audit a different list from the visible results');
    const downloadsBeforeSearch = downloads.length;
    await fire(get('export-filtered-duplicates'));
    assert.equal(downloads.length, downloadsBeforeSearch,
        'unapplied school text cannot download a report under the wrong filter');
    await fire(get('select-filtered'));
    assert.equal(calls.filter(data => data.get('operation') === 'select_filtered').length, selectionsBeforeSearch,
        'unapplied school text cannot select contacts outside visible results');
    get('school').value = 'THPT A'; await fire(get('filter'), 'submit');
    assert.equal(get('contacts').children.length, 3);
    assert.equal(calls.filter(data => data.get('operation') === 'list').at(-1).get('school'), 'THPT A');
    await fire(get('check-filtered-duplicates'));
    assert.equal(get('filter-duplicate-results').children[0].textContent.includes('3 liên hệ'), true,
        'filtered audit uses the active school condition');
    assert.equal(get('export-filtered-duplicates').hidden, false);
    const callsBeforeCsv = calls.length;
    await fire(get('export-filtered-duplicates'));
    const duplicateCsv = await blobs.at(-1).text();
    assert.equal(calls.length, callsBeforeCsv, 'CSV export uses the report already checked');
    assert.deepEqual([...new Uint8Array(await blobs.at(-1).arrayBuffer()).slice(0, 3)], [239, 187, 191]);
    assert.equal(duplicateCsv.includes('"TRÙNG SỐ","0900000001"'), true);
    assert.equal(duplicateCsv.includes('"\'=HYPERLINK(""x"",""y"")"'), true,
        'spreadsheet formula in Contact name is neutralized');
    await fire(get('select-filtered'));
    assert.equal(get('count').textContent, '3 / 100 đã chọn');
    assert.equal(flatten(get('selected')).some(item => item.textContent.includes('900000001 → 0900000001')), true,
        'nine-digit recipient shows the corrected domestic number');
    assert.equal(get('check-duplicates').disabled, false);
    await fire(get('check-duplicates'));
    assert.equal(get('duplicate-results').hidden, false);
    assert.equal(flatten(get('duplicate-results')).some(item => item.textContent.includes('0900000001:')), true,
        'duplicate check renders the normalized group');
    assert.equal(flatten(get('duplicate-results')).some(item => item.tag === 'img'), false,
        'duplicate report renders Contact names as text');
    assert.equal(calls.at(-1).get('operation'), 'check_duplicates');
    assert.equal(calls.some(data => data.get('operation') === 'send'), false, 'duplicate check never sends');
    await fire(get('clean-phones'));
    assert.equal(get('count').textContent, '1 / 100 đã chọn');
    assert.equal(get('removed-results').hidden, false);
    assert.equal(flatten(get('removed-results')).some(item => item.textContent.includes('Trùng số nhận')), true);
    assert.equal(flatten(get('removed-results')).some(item => item.textContent.includes('Contact #1')), true);
    assert.equal(flatten(get('removed-results')).some(item => item.textContent.includes('Số không hợp lệ')), true);
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0, 'cleanup never sends');
    await fire(get('select-filtered'));
    assert.equal(get('count').textContent, '3 / 100 đã chọn');
    await fire(get('unselect'));
    await fire(get('reset-filter'));
    assert.equal(get('school').value, '');
    assert.equal(get('export-filtered-duplicates').hidden, true, 'changing filters clears the old CSV report');
    await fire(get('select-filtered'));
    assert.equal(get('count').textContent, '26 / 100 đã chọn');
    await fire(get('unselect'));
    get('select-page').checked = true; await fire(get('select-page'), 'change');
    assert.equal(get('count').textContent, '26 / 100 đã chọn', 'header checkbox selects all filtered pages');
    assert.equal(calls.at(-1).get('operation'), 'select_across_pages');
    await fire(get('next'));
    assert.equal(get('contacts').children[0].children[0].children[0].checked, true,
        'the following page reflects the header selection');
    get('select-page').checked = false; await fire(get('select-page'), 'change');
    assert.equal(get('count').textContent, '0 / 100 đã chọn', 'unchecking the header clears all pages');
    await fire(get('prev'));
    assert.equal(get('send').disabled, true);
    const checkbox = get('contacts').children[0].children[0].children[0]; checkbox.checked = true;
    await fire(checkbox, 'change');
    assert.equal(get('count').textContent, '1 / 100 đã chọn');
    await fire(get('next'));
    assert.equal(get('contacts').children.length, 1);
    const second = get('contacts').children[0].children[0].children[0]; second.checked = true;
    await fire(second, 'change');
    assert.equal(get('count').textContent, '2 / 100 đã chọn');
    await fire(get('prev'));
    assert.equal(get('contacts').children[0].children[0].children[0].checked, true);
    get('body').value = '{{full_name}}: Synthetic test'; await fire(get('body'), 'input');
    await fire(get('preview'));
    assert.equal(get('preview-panel').hidden, false);
    assert.equal(get('preview-items').children.length, 2);
    assert.equal(get('preview-items').children[0].children[2].textContent, maliciousName + ': Synthetic test');
    assert.equal(flatten(get('preview-items')).some(node => node.tag === 'img'), false, 'untrusted name is text, never HTML');
    await fire(get('save')); assert.equal(stored.contacts.length, 2);
    await fire(get('body'), 'input'); assert.equal(get('preview-panel').hidden, true, 'editing invalidates preview');
    failNext = true; await fire(get('next')); assert.equal(get('next').disabled, false, 'network failure restores usable controls');
    assert.equal(get('feedback').className.includes('am-error'), true);
    assert.equal(get('send').disabled, true);
    await fire(get('clear')); assert.equal(stored.contacts.length, 0); assert.equal(get('count').textContent, '0 / 100 đã chọn');
    assert.equal(calls.some(data => data.get('operation') === 'send'), false, 'draft never sends');
    get('mode').value = 'approved'; await fire(get('mode'), 'change');
    get('approved-template').value = 'TEST_TEMPLATE'; await fire(get('approved-template'), 'change');
    const testCheck = get('contacts').children[0].children[0].children[0]; testCheck.checked = true;
    await fire(testCheck, 'change');
    assert.equal(get('send').disabled, true, 'selection alone cannot send');
    await fire(get('dry-run'));
    assert.equal(calls.filter(data => data.get('operation') === 'dry_run').length, 1);
    assert.match(get('feedback').textContent, /800 đ/);
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0, 'dry-run never sends');
    const duplicateCheck = get('contacts').children[1].children[0].children[0]; duplicateCheck.checked = true;
    await fire(duplicateCheck, 'change');
    assert.equal(get('count').textContent, '2 / 100 đã chọn');
    await fire(get('preview'));
    assert.equal(get('count').textContent, '1 / 100 đã chọn', 'approved preview removes a duplicate before send');
    assert.equal(flatten(get('removed-results')).some(item => item.textContent.includes('Trùng số nhận')), true);
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0);
    get('campaign-name').value = 'Synthetic campaign';
    get('school').value = 'THPT A'; await fire(get('filter'), 'submit');
    await fire(get('campaign-create'));
    assert.equal(campaigns.length, 1);
    assert.equal(get('campaign-detail').hidden, false);
    assert.equal(flatten(get('campaign-detail')).some(item => item.textContent.includes('800 đ')), true,
        'configured price estimate appears on campaign detail');
    assert.equal(flatten(get('campaign-detail')).some(item => item.textContent.includes('Trường THPT / Tổ chức: THPT A')), true,
        'saved school filter is visible on campaign detail');
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0, 'draft creation never sends');
    const downloadsBeforeCampaign = downloads.length;
    await fire(get('campaign-export'));
    assert.equal(downloads.length, downloadsBeforeCampaign + 1);
    assert.equal(calls.filter(data => data.get('operation') === 'campaign_export').length, 1);
    assert.equal(get('campaign-enqueue').hidden, false);
    await fire(get('campaign-enqueue'));
    assert.equal(campaigns[0].status, 'QUEUED');
    assert.equal(get('campaign-enqueue').hidden, true);
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0, 'enqueue never invokes old send endpoint');
    assert.equal(get('campaign-pause').hidden, false);
    await fire(get('campaign-pause'));
    assert.equal(campaigns[0].status, 'PAUSED');
    assert.equal(get('campaign-resume').hidden, false);
    await fire(get('campaign-resume'));
    assert.equal(campaigns[0].status, 'QUEUED');
    await fire(get('campaign-cancel'));
    assert.equal(campaigns[0].status, 'CANCELLED');
    assert.equal(get('campaign-cancel').hidden, true);
    assert.equal(get('campaign-detail').children.some(item => item.textContent.includes('Đã hủy: 1')), true);
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 0, 'campaign controls do not invoke old send endpoint');
    await fire(get('preview'));
    assert.equal(get('send').disabled, true, 'preview still requires explicit confirmation');
    get('confirm').checked = true; await fire(get('confirm'), 'change');
    assert.equal(get('send').disabled, false);
    await fire(get('send'));
    assert.equal(get('send').disabled, true, 'send token consumed after one request');
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 1);
    await fire(get('status-check'));
    assert.equal(calls.filter(data => data.get('operation') === 'delivery_status').length, 1);
    assert.equal(get('preview-items').children[0].children[2].textContent, 'DELIVERED');
    assert.equal(calls.filter(data => data.get('operation') === 'send').length, 1, 'status lookup never resends');
    await fire(get('unselect'));
    const invalidCheck = get('contacts').children[2].children[0].children[0]; invalidCheck.checked = true;
    await fire(invalidCheck, 'change');
    await fire(get('preview'));
    assert.equal(get('count').textContent, '0 / 100 đã chọn');
    assert.equal(get('send').disabled, true, 'all-invalid preview cannot enable send');
    assert.equal(flatten(get('removed-results')).some(item => item.textContent.includes('Số không hợp lệ')), true);
    get('import-csv').files = [{name: 'synthetic.csv', size: 100}];
    await fire(get('import-check'));
    assert.equal(calls.filter(data => data.get('operation') === 'import_preflight').length, 1);
    assert.equal(flatten(get('import-results')).some(item => item.textContent.includes('Dòng 3')), true);
    assert.equal(get('import-results').hidden, false);
    await fire(get('unselect'));
    get('mode').value = 'personal'; await fire(get('mode'), 'change');
    assert.equal(get('personal-fields').hidden, false);
    assert.equal(get('send').disabled, true, 'OA send stays disabled in personal mode');
    const personalCheck = get('contacts').children[0].children[0].children[0]; personalCheck.checked = true;
    await fire(personalCheck, 'change');
    get('body').value = 'Chào {{full_name}}'; await fire(get('body'), 'input');
    await fire(get('personal-refresh'));
    await fire(get('personal-friend-req'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_friend_request').length, 1);
    assert.equal(calls.filter(data => data.get('operation') === 'personal_send').length, 0,
        'friend-only button never sends a separate message');
    assert.equal(get('personal-friend-results').hidden, false);
    await fire(get('preview'));
    assert.equal(calls.some(data => data.get('operation') === 'personal_allowlist_add'), false,
        'personal preview does not require test allowlist');
    assert.equal(get('personal-send').disabled, true, 'personal preview still requires consent confirmation');
    get('personal-confirm').checked = true; await fire(get('personal-confirm'), 'change');
    assert.equal(get('personal-send').disabled, false);
    await fire(get('personal-send'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_send').length, 0,
        'single Contact now uses the durable campaign queue');
    assert.equal(calls.filter(data => data.get('operation') === 'personal_queue_send').length, 1);
    assert.equal(get('personal-send').disabled, true, 'personal preview token consumed after send');
    assert.equal(get('personal-batch-results').children[2].children[1].children[0].children[2].children[0].textContent,
        'Đã gửi lời mời', 'final table keeps the earlier manual friend result');
    assert.equal(get('feedback').textContent.includes('API tiếp nhận 1'), true);
    await fire(get('personal-friend-status'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_friend_status').length, 1,
        'refreshing relationships uses a read-only endpoint');
    assert.equal(get('personal-batch-results').children[2].children[1].children[0].children[1].textContent,
        'Đã là bạn bè', 'current friendship replaces a stale invitation status');
    assert.equal(get('preview-state').textContent.includes('Zalo cá nhân'), true);
    assert.equal(get('contacts').children[0].children[5].children[0].textContent, 'Đã gửi · API tiếp nhận',
        'contact row updates immediately after a single send');
    personalMockSendStatus = 'API_REJECTED';
    await fire(get('preview'));
    get('personal-confirm').checked = true; await fire(get('personal-confirm'), 'change');
    await fire(get('personal-send'));
    assert.equal(get('feedback').textContent.includes('API tiếp nhận 0'), true,
        'general feedback must not imply API acceptance after a rejected personal send');
    assert.equal(flatten(get('preview-items')).some(item => item.textContent.includes('API_REJECTED')), true);
    assert.equal(get('personal-batch-results').children[2].children[1].children[0].children[3].children[0].textContent,
        'Gửi tin nhắn lỗi', 'final table distinguishes a failed message from an accepted one');
    personalMockSendStatus = 'API_ACCEPTED';
    await fire(get('reset-filter'));
    for (const index of [1, 2, 3]) {
        const check = get('contacts').children[index].children[0].children[0];
        check.checked = true; await fire(check, 'change');
    }
    assert.equal(get('preview').textContent, 'Xem trước chiến dịch');
    await fire(get('preview'));
    assert.equal(calls.some(data => data.get('operation') === 'personal_campaign_preview'), true);
    assert.equal(get('personal-send').disabled, true, 'bulk preview still requires confirmation');
    await fire(get('personal-friend-req'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_friend_request').length, 3,
        'four selected Contacts are processed in two bounded friend request batches');
    assert.equal(get('personal-friend-results').children[0].textContent.includes('4 / 4'), true);
    get('personal-confirm').checked = true; await fire(get('personal-confirm'), 'change');
    assert.equal(get('personal-send').disabled, false, 'bulk preview enables queued send after confirmation');
    assert.equal(get('personal-campaign').disabled, false, 'selected Contact can enter a personal campaign');
    await fire(get('personal-campaign'));
    assert.equal(calls.some(data => data.get('operation') === 'personal_create_campaign'), true);
    assert.equal(calls.findLast(data => data.get('operation') === 'personal_create_campaign').get('allow_stranger'), '1');
    assert.equal(get('campaign-enqueue').hidden, false, 'personal draft can be queued from CRM');
    get('personal-auto-friend').checked = true;
    await fire(get('personal-send'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_friend_request').length, 5,
        'combined send checks friendship in bounded batches');
    assert.equal(calls.filter(data => data.get('operation') === 'personal_queue_send').length, 3);
    assert.equal(calls.filter(data => data.get('operation') === 'personal_process_next').length, 6,
        'one click processes four queued Contacts sequentially');
    assert.equal(campaigns.at(-1).status, 'PROCESSED');
    assert.equal(get('personal-send').disabled, true, 'bulk preview token consumed after queueing');
    campaignPreviewSkipId = 4;
    await fire(get('preview'));
    assert.equal(get('count').textContent, '3 / 100 đã chọn');
    get('personal-confirm').checked = true; await fire(get('personal-confirm'), 'change');
    await fire(get('personal-send'));
    assert.equal(calls.filter(data => data.get('operation') === 'personal_queue_send').length, 4,
        'campaign preview stays on queued path after an invalid Contact reduces the list to three');
    campaignPreviewSkipId = 0;
    const lastCampaign = campaigns.at(-1);
    lastCampaign.recipients[0].status = 'PROCESSING'; lastCampaign.status = 'QUEUED';
    await fire(get('campaign-refresh'));
    assert.equal(get('campaign-process').hidden, true, 'cannot continue while a job is in flight');
    assert.equal(get('campaign-recover').hidden, false, 'stale-job reconciliation is available');
    await fire(get('campaign-recover'));
    assert.equal(lastCampaign.recipients[0].status, 'UNKNOWN_OUTCOME');
    const fourthCheck = get('contacts').children[3].children[0].children[0];
    fourthCheck.checked = true; await fire(fourthCheck, 'change');
    friendFailureId = 2;
    await fire(get('personal-friend-req'));
    assert.equal(get('personal-friend-results').children[0].textContent.includes('4 / 4'), true,
        'friend requests continue after one Contact fails');
    assert.equal(calls.findLast(data => data.get('operation') === 'personal_friend_request').getAll('ids[]').includes('4'), true);
    await fire(get('preview'));
    get('personal-confirm').checked = true; await fire(get('personal-confirm'), 'change');
    campaignFailureContactId = 3;
    await fire(get('personal-send'));
    assert.deepEqual(calls.findLast(data => data.get('operation') === 'personal_queue_send').getAll('ids[]'), ['1', '2', '3', '4'],
        'combined send includes a Contact even when the friend step failed');
    const finalRows = get('personal-batch-results').children[2].children[1].children;
    assert.equal(finalRows.length, 4, 'final table lists every selected Contact');
    assert.equal(finalRows[1].children[2].children[0].textContent, 'Gửi lời mời kết bạn lỗi',
        'friend lookup error remains visible in the invitation column');
    assert.equal(finalRows[1].children[3].children[0].textContent, 'Đã gửi · API tiếp nhận',
        'message send is attempted after the friend lookup error');
    assert.equal(finalRows[1].children[4].textContent.includes('LOOKUP_FAILED'), true,
        'technical friend error stays available for diagnosis');
    assert.equal(finalRows[2].children[3].children[0].textContent, 'Chưa rõ kết quả gửi',
        'uncertain send remains visible for the affected Contact');
    assert.equal(finalRows[3].children[3].children[0].textContent, 'Đã gửi · API tiếp nhận',
        'later successful send remains visible in the same final table');
    assert.equal(campaigns.at(-1).recipients.find(item => item.contact_id === 4).status, 'API_ACCEPTED',
        'a later Contact is processed after another send has an uncertain result');
    assert.equal(campaigns.at(-1).status, 'NEEDS_RECONCILIATION');
    friendFailureId = 0;
    campaignFailureContactId = 0;
    await fire(get('personal-disconnect'));
    assert.equal(get('personal-disconnect').disabled, true);
    assert.equal(calls.filter(data => data.get('operation') === 'personal_disconnect').length, 1);
    await fire(get('personal-connect'));
    assert.equal(get('personal-qr').hidden, false, 'QR appears only after authenticated connect request');
    assert.equal(get('personal-qr').src, 'data:image/png;base64,dGVzdA==');
    personalMockState = {phase: 'CONNECTED', connected: true, send_enabled: false, account_id: 'TEST_ACCOUNT'};
    await fire(get('personal-refresh'));
    assert.equal(get('personal-qr').hidden, true, 'QR disappears after login');
    assert.equal(get('personal-send').disabled, true, 'personal send remains off until local flag enabled');
    console.log('PASS: UI draft, OA and personal modes; preview and confirmation; CSRF and XSS-safe rendering.');
})().catch(error => { console.error(error); process.exitCode = 1; });
