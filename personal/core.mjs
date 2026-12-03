import {createHash} from 'node:crypto';
import {mkdir, readFile, rename, writeFile} from 'node:fs/promises';
import {dirname} from 'node:path';

export function normalizePhone(value) {
    if (typeof value !== 'string') throw new Error('INVALID_PHONE');
    const digits = value.replace(/[\s.()-]/g, '');
    const local = digits.startsWith('84') ? '0' + digits.slice(2)
        : /^[35789][0-9]{8}$/.test(digits) ? '0' + digits : digits;
    if (!/^0(?:3|5|7|8|9)[0-9]{8}$/.test(local)) throw new Error('INVALID_PHONE');
    return local;
}

export class PersonalGateway {
    constructor(api, journalFile, accountId = '') {
        this.api = api;
        this.journalFile = journalFile;
        this.accountId = accountId;
        this.busy = false;
        this.readyRecipients = new Map();
    }

    async resolve(phone, options = {}) {
        const allowStranger = options.allowStranger === true;
        const normalized = normalizePhone(phone);
        const cacheKey = `${normalized}:${allowStranger ? 'stranger' : 'friend'}`;
        const cached = this.readyRecipients.get(cacheKey);
        if (cached && cached.expiresAt > Date.now()) {
            return {
                status: 'READY',
                uid: cached.uid,
                is_friend: cached.is_friend,
                display_name: cached.display_name
            };
        }
        this.readyRecipients.delete(cacheKey);

        let user;
        try {
            user = await this.api.findUser(normalized);
        } catch (error) {
            if (Number(error?.code) === 216) return {status: 'NOT_FOUND'};
            const code = Number(error?.code);
            return {status: 'LOOKUP_FAILED', reason: Number.isInteger(code) && code >= 0
                ? `FIND_USER_CODE_${code}` : 'FIND_USER_FAILED'};
        }

        const uid = String(user?.uid || '');
        if (!/^\d{5,30}$/.test(uid)) return {status: 'NOT_FOUND'};

        // The per-user relationship is authoritative for this UID. The bulk
        // friend-list API can fail (including code 0) while the user is a friend.
        let isFriend = false;
        if (typeof this.api.getFriendRequestStatus === 'function') {
            try {
                const relationship = await this.api.getFriendRequestStatus(uid);
                isFriend = Number(relationship?.is_friend) === 1;
            } catch (_) { /* Fall back to the friend list below. */ }
        }
        if (!isFriend) {
            try {
                const friends = await this.api.getAllFriends();
                isFriend = Array.isArray(friends) && friends.some(
                    friend => String(friend.userId) === uid && Number(friend.isBlocked) !== 1
                );
            } catch (error) {
                const code = Number(error?.code);
                if (!allowStranger) return {status: 'LOOKUP_FAILED', reason: Number.isInteger(code) && code >= 0
                    ? `FRIEND_LIST_CODE_${code}` : 'FRIEND_LIST_FAILED'};
            }
        }
        const displayName = String(user?.displayName || user?.zName || '');

        if (!isFriend && !allowStranger) {
            return {
                status: 'NOT_FRIEND',
                uid,
                is_friend: false,
                display_name: displayName
            };
        }

        const result = {
            status: 'READY',
            uid,
            is_friend: isFriend,
            display_name: displayName
        };

        // Cache recipient verification for 120s
        this.readyRecipients.set(cacheKey, {...result, expiresAt: Date.now() + 120000});
        return result;
    }

    async sendFriendRequest({phone, msg}) {
        if (this.busy) return {status: 'BUSY'};
        const normalized = normalizePhone(phone);
        const messageText = typeof msg === 'string' && msg.trim() ? msg.trim() : 'Xin chào, mình kết nối qua Zalo nhé!';
        if ([...messageText].length > 500) throw new Error('MESSAGE_TOO_LONG');

        this.busy = true;
        try {
            this.readyRecipients.delete(`${normalized}:stranger`);
            // A friend-list lookup can fail even after findUser returned a valid UID.
            // sendFriendRequest itself reports an existing friend (code 225), so a
            // failed friend-list lookup must not prevent the invitation attempt.
            const recipient = await this.resolve(normalized, {allowStranger: true});
            if (recipient.status !== 'READY') return {status: recipient.status, reason: recipient.reason};
            if (recipient.is_friend === true) {
                this.readyRecipients.set(`${normalized}:friend`,
                    {...recipient, expiresAt: Date.now() + 120000});
                return {status: 'ALREADY_FRIEND'};
            }

            const key = createHash('sha256').update('friend-request|' + this.accountId + '|' + normalized).digest('hex');
            const journal = await this.readJournal();
            if (journal[key]) {
                const previous = journal[key].status;
                return {status: previous === 'REQUEST_SENT' || previous === 'REQUEST_ACCEPTED'
                    ? 'ALREADY_REQUESTED' : previous === 'ATTEMPTED' ? 'UNKNOWN_OUTCOME' : previous,
                    reason: journal[key].reason || null};
            }
            journal[key] = {status: 'ATTEMPTED', at: new Date().toISOString(),
                phone_hash: createHash('sha256').update(normalized).digest('hex')};
            await this.writeJournal(journal);

            try {
                await this.api.sendFriendRequest(messageText, recipient.uid);
                journal[key].status = 'REQUEST_SENT';
            } catch (error) {
                const code = Number(error?.code);
                journal[key].status = code === 225 ? 'ALREADY_FRIEND' : code === 222 ? 'REQUEST_ACCEPTED'
                    : code === 215 ? 'BLOCKED' : 'UNKNOWN_OUTCOME';
                if (Number.isInteger(code) && code >= 0) journal[key].reason = `ZALO_CODE_${code}`;
            }
            if (journal[key].status === 'ALREADY_FRIEND' || journal[key].status === 'REQUEST_ACCEPTED') {
                this.readyRecipients.set(`${normalized}:friend`, {
                    uid: recipient.uid, is_friend: true, display_name: recipient.display_name,
                    expiresAt: Date.now() + 120000
                });
            }
            await this.writeJournal(journal);
            return {status: journal[key].status, reason: journal[key].reason || null};
        } finally {
            this.busy = false;
        }
    }

    async getFriendRequestStatus(phone) {
        const normalized = normalizePhone(phone);
        let user;
        try {
            user = await this.api.findUser(normalized);
        } catch (error) {
            if (Number(error?.code) === 216) return {status: 'NOT_FOUND'};
            return {status: 'LOOKUP_FAILED', reason: 'FIND_USER_FAILED'};
        }
        const uid = String(user?.uid || '');
        if (!/^\d{5,30}$/.test(uid)) return {status: 'NOT_FOUND'};

        try {
            const data = await this.api.getFriendRequestStatus(uid);
            return {
                status: 'SUCCESS',
                uid,
                data,
                display_name: String(user?.displayName || user?.zName || '')
            };
        } catch (error) {
            return {status: 'LOOKUP_FAILED', reason: error?.message || 'REQ_STATUS_FAILED'};
        }
    }

    async send({phone, body, key, attachment = null, allowStranger = false}) {
        if (this.busy) return {status: 'BUSY'};
        const hasBody = typeof body === 'string' && body.trim().length > 0;
        const hasAttachment = Boolean(attachment);
        if ((!hasBody && !hasAttachment) || (hasBody && [...body].length > 2000)
            || typeof key !== 'string' || !/^[a-f0-9]{64}$/.test(key)) {
            throw new Error('INVALID_REQUEST');
        }

        this.busy = true;
        try {
            const normalized = normalizePhone(phone);
            const journal = await this.readJournal();
            if (journal[key]) {
                return {
                    status: 'ALREADY_ATTEMPTED',
                    previous_status: journal[key].status,
                    message_id: journal[key].message_id || null
                };
            }

            const recipient = await this.resolve(normalized, {allowStranger});
            const cacheKey = `${normalized}:${allowStranger ? 'stranger' : 'friend'}`;
            this.readyRecipients.delete(cacheKey);

            if (recipient.status !== 'READY') return recipient;

            journal[key] = {
                status: 'ATTEMPTED',
                at: new Date().toISOString(),
                phone_hash: createHash('sha256').update(normalized).digest('hex')
            };
            await this.writeJournal(journal);

            try {
                let reply;
                if (hasAttachment) {
                    reply = await this.api.sendMessage({
                        msg: body || '',
                        attachments: [attachment]
                    }, recipient.uid);
                } else {
                    reply = await this.api.sendMessage(body, recipient.uid);
                }

                const messageId = reply?.message?.msgId;
                journal[key].status = messageId !== undefined && messageId !== null ? 'API_ACCEPTED' : 'UNKNOWN_OUTCOME';
                if (messageId !== undefined && messageId !== null) {
                    journal[key].message_id = String(messageId);
                }
            } catch (error) {
                const code = Number(error?.code);
                const msg = String(error?.message || '').toLowerCase();
                if (code === 220 || msg.includes('stranger') || msg.includes('người lạ')) {
                    journal[key].status = 'STRANGER_BLOCKED';
                    journal[key].reason = 'RECIPIENT_BLOCKED_STRANGER';
                } else {
                    journal[key].status = 'UNKNOWN_OUTCOME';
                }
            }

            await this.writeJournal(journal);
            const res = {
                status: journal[key].status,
                message_id: journal[key].message_id || null
            };
            if (journal[key].reason) res.reason = journal[key].reason;
            return res;
        } finally {
            this.busy = false;
        }
    }

    async sendBatch({items, delayMs = 3000, allowStranger = false}) {
        if (!Array.isArray(items) || items.length === 0) {
            throw new Error('INVALID_BATCH_ITEMS');
        }
        if (items.length > 50) {
            throw new Error('BATCH_TOO_LARGE'); // Safe maximum for personal account
        }

        const results = [];
        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            const result = await this.send({
                phone: item.phone,
                body: item.body,
                key: item.key,
                attachment: item.attachment || null,
                allowStranger
            });
            results.push({
                phone: item.phone,
                key: item.key,
                ...result
            });

            // Add delay between automated messages to protect account from rate-limit / checkpoint
            if (i < items.length - 1 && delayMs > 0) {
                const jitter = Math.floor(Math.random() * 500);
                await new Promise(resolve => setTimeout(resolve, delayMs + jitter));
            }
        }

        return {
            total: items.length,
            processed: results.length,
            results
        };
    }

    async receipt(key) {
        if (typeof key !== 'string' || !/^[a-f0-9]{64}$/.test(key)) throw new Error('INVALID_REQUEST');
        const entry = (await this.readJournal())[key];
        if (!entry) return {status: 'NOT_ATTEMPTED'};
        const res = {status: entry.status, message_id: entry.message_id || null};
        if (entry.reason) res.reason = entry.reason;
        return res;
    }

    async readJournal() {
        try {
            const value = JSON.parse(await readFile(this.journalFile, 'utf8'));
            if (!value || typeof value !== 'object' || Array.isArray(value)) throw new Error('JOURNAL_INVALID');
            return value;
        } catch (error) {
            if (error.code === 'ENOENT') return {};
            throw error;
        }
    }

    async writeJournal(value) {
        await mkdir(dirname(this.journalFile), {recursive: true, mode: 0o700});
        const temp = this.journalFile + '.tmp';
        await writeFile(temp, JSON.stringify(value) + '\n', {mode: 0o600});
        await rename(temp, this.journalFile);
    }
}
