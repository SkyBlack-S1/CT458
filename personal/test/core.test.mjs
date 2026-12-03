import {test} from 'node:test';
import {strict as assert} from 'node:assert';
import {mkdtemp, readFile, rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {PersonalGateway, normalizePhone} from '../core.mjs';

test('phone normalization rejects malformed numbers', () => {
    assert.equal(normalizePhone('84912345678'), '0912345678');
    assert.equal(normalizePhone('912345678'), '0912345678');
    assert.throws(() => normalizePhone('123'), /INVALID_PHONE/);
});

test('only a matching, unblocked friend can receive a message; retry does not resend', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let sends = 0, lookups = 0, friendChecks = 0;
    const api = {
        findUser: async () => { lookups++; return {uid: '123456789'}; },
        getAllFriends: async () => { friendChecks++; return [{userId: '123456789', isBlocked: 0}]; },
        sendMessage: async (body, uid) => {
            assert.equal(body, 'Xin chào bạn');
            assert.equal(uid, '123456789');
            sends++;
            return {message: {msgId: 77}};
        }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'));
        assert.equal((await gateway.resolve('0912345678')).status, 'READY');
        const input = {phone: '0912345678', body: 'Xin chào bạn', key: 'a'.repeat(64)};
        assert.equal((await gateway.receipt(input.key)).status, 'NOT_ATTEMPTED');
        assert.equal((await gateway.send(input)).status, 'API_ACCEPTED');
        assert.equal(lookups, 1, 'immediate send reuses recently verified recipient');
        assert.equal(friendChecks, 1);
        assert.deepEqual(await gateway.receipt(input.key), {status: 'API_ACCEPTED', message_id: '77'});
        const repeated = await gateway.send(input);
        assert.equal(repeated.status, 'ALREADY_ATTEMPTED');
        assert.equal(repeated.previous_status, 'API_ACCEPTED');
        assert.equal(repeated.message_id, '77');
        assert.equal(sends, 1);
        const journal = JSON.parse(await readFile(join(dir, 'journal.json'), 'utf8'));
        assert.equal(journal[input.key].status, 'API_ACCEPTED');
        assert.equal(JSON.stringify(journal).includes('0912345678'), false);
        api.getAllFriends = async () => [];
        assert.equal((await gateway.send({...input, key: 'b'.repeat(64)})).status, 'NOT_FRIEND');
        assert.equal((await gateway.receipt('b'.repeat(64))).status, 'NOT_ATTEMPTED');
        assert.equal(sends, 1);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('uncertain send is journaled and not retried automatically', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let sends = 0;
    const api = {
        findUser: async () => ({uid: '123456789'}),
        getAllFriends: async () => [{userId: '123456789'}],
        sendMessage: async () => { sends++; throw new Error('network lost'); }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'));
        const input = {phone: '0912345678', body: 'Test', key: 'c'.repeat(64)};
        assert.equal((await gateway.send(input)).status, 'UNKNOWN_OUTCOME');
        assert.equal((await gateway.send(input)).status, 'ALREADY_ATTEMPTED');
        assert.equal(sends, 1);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('sendFriendRequest skips friends, journals attempts and handles blocked requests', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let requestedMsg = '', requestedUid = '', requests = 0;
    const api = {
        findUser: async () => ({uid: '987654321', displayName: 'Học viên A'}),
        getAllFriends: async () => [],
        sendFriendRequest: async (msg, uid) => {
            requests++;
            requestedMsg = msg;
            requestedUid = uid;
            return {data: true};
        }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'), 'sender-1');
        const result = await gateway.sendFriendRequest({
            phone: '0912345678',
            msg: 'Chào bạn, mình từ CUSC'
        });
        assert.equal(result.status, 'REQUEST_SENT');
        assert.equal(requestedMsg, 'Chào bạn, mình từ CUSC');
        assert.equal(requestedUid, '987654321');
        assert.equal((await gateway.sendFriendRequest({phone: '0912345678'})).status, 'ALREADY_REQUESTED');
        assert.equal(requests, 1);

        // An existing friend is never sent another invitation.
        api.getAllFriends = async () => [{userId: '987654321', isBlocked: 0}];
        api.sendFriendRequest = async () => {
            const err = new Error('Already friend');
            err.code = 225;
            throw err;
        };
        const res225 = await gateway.sendFriendRequest({phone: '0912345678'});
        assert.equal(res225.status, 'ALREADY_FRIEND');

        // Test blocked (code 215)
        api.getAllFriends = async () => [];
        api.sendFriendRequest = async () => {
            const err = new Error('Blocked');
            err.code = 215;
            throw err;
        };
        const res215 = await gateway.sendFriendRequest({phone: '0987654321'});
        assert.equal(res215.status, 'BLOCKED');
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('friend-list code 0 does not block an invitation to a found UID', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let requests = 0;
    const api = {
        findUser: async () => ({uid: '987654321'}),
        getAllFriends: async () => { throw Object.assign(new Error('friend list unavailable'), {code: 0}); },
        sendFriendRequest: async () => { requests++; return {data: true}; }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'), 'sender-1');
        const result = await gateway.sendFriendRequest({phone: '0912345678', msg: 'Xin chào'});
        assert.equal(result.status, 'REQUEST_SENT');
        assert.equal(requests, 1);
        assert.equal((await gateway.sendFriendRequest({phone: '0912345678'})).status, 'ALREADY_REQUESTED');
        assert.equal(requests, 1, 'journal prevents a second invitation');
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('accepted friend request is rechecked by UID despite an old invitation journal and broken friend list', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let requests = 0;
    let accepted = false;
    const api = {
        findUser: async () => ({uid: '987654321'}),
        getFriendRequestStatus: async uid => {
            assert.equal(uid, '987654321');
            return {is_friend: accepted ? 1 : 0, is_requested: accepted ? 0 : 1};
        },
        getAllFriends: async () => { throw Object.assign(new Error('friend list unavailable'), {code: 0}); },
        sendFriendRequest: async () => { requests++; return {data: true}; }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'), 'sender-1');
        assert.equal((await gateway.sendFriendRequest({phone: '0912345678'})).status, 'REQUEST_SENT');
        accepted = true;
        assert.equal((await gateway.sendFriendRequest({phone: '0912345678'})).status, 'ALREADY_FRIEND');
        assert.equal((await gateway.resolve('0912345678')).status, 'READY');
        assert.equal(requests, 1, 'the accepted contact must not receive another invitation');
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('friend-request code 225 confirms friendship despite friend-list failure', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let sends = 0;
    const api = {
        findUser: async () => ({uid: '987654321'}),
        getAllFriends: async () => { throw Object.assign(new Error('friend list unavailable'), {code: 0}); },
        sendFriendRequest: async () => { throw Object.assign(new Error('already friends'), {code: 225}); },
        sendMessage: async () => { sends++; return {message: {msgId: 123}}; }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'), 'sender-1');
        assert.equal((await gateway.sendFriendRequest({phone: '0912345678'})).status, 'ALREADY_FRIEND');
        assert.equal((await gateway.send({phone: '0912345678', body: 'Xin chào', key: 'f'.repeat(64)})).status,
            'API_ACCEPTED');
        assert.equal(sends, 1);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('uncertain friend request is not repeated automatically', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let calls = 0;
    const api = {
        findUser: async () => ({uid: '987654321'}),
        getAllFriends: async () => [],
        sendFriendRequest: async () => { calls++; throw new Error('network lost'); }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'), 'sender-1');
        const input = {phone: '0912345678', msg: 'Xin chào'};
        assert.equal((await gateway.sendFriendRequest(input)).status, 'UNKNOWN_OUTCOME');
        assert.equal((await gateway.sendFriendRequest(input)).status, 'UNKNOWN_OUTCOME');
        assert.equal(calls, 1);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('friend request journal is isolated by sender account', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    let calls = 0;
    const api = {
        findUser: async () => ({uid: '987654321'}),
        getAllFriends: async () => [],
        sendFriendRequest: async () => { calls++; return {data: true}; }
    };
    try {
        const journal = join(dir, 'journal.json');
        assert.equal((await new PersonalGateway(api, journal, 'sender-1')
            .sendFriendRequest({phone: '0912345678'})).status, 'REQUEST_SENT');
        assert.equal((await new PersonalGateway(api, journal, 'sender-2')
            .sendFriendRequest({phone: '0912345678'})).status, 'REQUEST_SENT');
        assert.equal(calls, 2);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('stranger messaging allowed vs blocked by recipient', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    const api = {
        findUser: async () => ({uid: '555666777', displayName: 'Người lạ'}),
        getAllFriends: async () => [], // Not in friend list!
        sendMessage: async () => ({message: {msgId: 999}})
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'));
        const inputWithoutStranger = {
            phone: '0912345678',
            body: 'Tin nhắn chào hỏi',
            key: 'd'.repeat(64),
            allowStranger: false
        };
        // Without allowStranger: returns NOT_FRIEND
        const resWithout = await gateway.send(inputWithoutStranger);
        assert.equal(resWithout.status, 'NOT_FRIEND');

        // With allowStranger: sends message successfully
        const inputWithStranger = {
            phone: '0912345678',
            body: 'Tin nhắn chào hỏi',
            key: 'e'.repeat(64),
            allowStranger: true
        };
        const resWith = await gateway.send(inputWithStranger);
        assert.equal(resWith.status, 'API_ACCEPTED');
        assert.equal(resWith.message_id, '999');

        // Test stranger blocked by recipient privacy (error code 220)
        api.sendMessage = async () => {
            const err = new Error('Người lạ chặn nhận tin');
            err.code = 220;
            throw err;
        };
        const inputBlocked = {
            phone: '0912345678',
            body: 'Tin nhắn chào hỏi',
            key: 'f'.repeat(64),
            allowStranger: true
        };
        const resBlocked = await gateway.send(inputBlocked);
        assert.equal(resBlocked.status, 'STRANGER_BLOCKED');
        assert.equal(resBlocked.reason, 'RECIPIENT_BLOCKED_STRANGER');
        api.getAllFriends = async () => { throw new Error('friend list unavailable'); };
        assert.equal((await gateway.resolve('0987654321', {allowStranger: true})).status, 'READY');
        assert.equal((await gateway.resolve('0987654321', {allowStranger: false})).status, 'LOOKUP_FAILED');
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});

test('batch sending executes sequentially with rate limiting', async () => {
    const dir = await mkdtemp(join(tmpdir(), 'cusc-personal-'));
    const sentUids = [];
    const api = {
        findUser: async (phone) => ({uid: phone === '0912345671' ? '1000000001' : '1000000002', displayName: 'Contact ' + phone}),
        getAllFriends: async () => [
            {userId: '1000000001', isBlocked: 0},
            {userId: '1000000002', isBlocked: 0}
        ],
        sendMessage: async (body, uid) => {
            sentUids.push(uid);
            return {message: {msgId: Date.now()}};
        }
    };
    try {
        const gateway = new PersonalGateway(api, join(dir, 'journal.json'));
        const batch = await gateway.sendBatch({
            items: [
                {phone: '0912345671', body: 'Tin nhắn 1', key: '1'.repeat(64)},
                {phone: '0912345672', body: 'Tin nhắn 2', key: '2'.repeat(64)}
            ],
            delayMs: 10 // small delay for test
        });
        assert.equal(batch.total, 2);
        assert.equal(batch.processed, 2);
        assert.equal(batch.results[0].status, 'API_ACCEPTED');
        assert.equal(batch.results[1].status, 'API_ACCEPTED');
        assert.deepEqual(sentUids, ['1000000001', '1000000002']);
    } finally {
        await rm(dir, {recursive: true, force: true});
    }
});
