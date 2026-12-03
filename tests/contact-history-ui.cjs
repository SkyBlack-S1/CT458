const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

class Element {
    constructor(tag = 'div') { this.tag = tag; this.children = []; this.dataset = {}; this.textContent = ''; }
    append(child) { this.children.push(child); }
    replaceChildren() { this.children = []; this.textContent = ''; }
    addEventListener() {}
}
const root = new Element(); root.dataset.record = '12';
const items = new Element();
const document = {
    readyState: 'complete', visibilityState: 'visible',
    getElementById: id => id === 'am-contact-history' ? root : id === 'am-contact-history-items' ? items : null,
    createElement: tag => new Element(tag), contains: node => node === root, addEventListener() {},
};
const calls = [];
const context = {document, encodeURIComponent, setInterval: () => 1, clearInterval: () => {},
    fetch: async url => {
        calls.push(url);
        return {ok: true, json: async () => ({success: true, result: {events: [
            {source: 'crm', summary: 'Đổi trạng thái: Quan tâm → Theo dõi', actor: 'Nhân viên A',
                occurred_at: '2026-10-28 02:00:00', time_zone: 'UTC'},
            {source: 'zalo', campaign_name: '<img src=x onerror=alert(1)>',
                summary: 'Chốt vào chiến dịch nháp, chưa gửi', actor: 'Người dùng #4',
                occurred_at: '2026-10-27 10:00:00', time_zone: 'UTC', reason: ''},
        ]}})};
    },
};
vm.runInNewContext(fs.readFileSync(__dirname + '/../../layouts/v7/modules/Contacts/resources/AutoMessageHistory.js', 'utf8'), context);
setImmediate(() => {
    assert.equal(calls.length, 1);
    assert.equal(items.children[0].children.length, 2);
    assert.match(items.children[0].children[0].textContent, /Đổi trạng thái/);
    assert.match(items.children[0].children[0].textContent, /09:00/);
    assert.match(items.children[0].children[1].textContent, /chưa gửi/);
    assert.match(items.children[0].children[1].textContent, /<img src=x/);
    assert.match(items.children[0].children[1].textContent, /17:00/);
    assert.equal(items.children[0].children.some(node => node.tag === 'img'), false);
    console.log('PASS: combined Contact timeline, UTC display and XSS-safe historical status.');
});
