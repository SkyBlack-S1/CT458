import {createServer} from 'node:http';
import {createHash, timingSafeEqual} from 'node:crypto';
import {mkdir, readFile, rm, stat, writeFile} from 'node:fs/promises';
import {dirname, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {PersonalGateway} from './core.mjs';

const base = resolve(dirname(fileURLToPath(import.meta.url)), '../local');
const config = JSON.parse(await readFile(resolve(base, 'personal-bridge.json'), 'utf8'));
if (!Number.isInteger(config.port) || config.port < 1024 || config.port > 65535
    || typeof config.secret !== 'string' || !/^[a-f0-9]{64}$/.test(config.secret)) {
    throw new Error('Cấu hình bridge không hợp lệ. Chạy npm run configure.');
}
const sessionFile = resolve(base, 'personal-session.json');
const qrFile = resolve(base, 'personal-login-qr.png');
const journalFile = resolve(base, 'personal-send-journal.json');
const inboxFile = resolve(base, 'personal-inbox.json');
const forceQr = process.argv.includes('--login-qr');
let phase = 'CONNECTING', ownId = '', gateway = null, currentApi = null;
let loginTask = null;

function reply(res, status, value) {
    res.writeHead(status, {'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store',
        'X-Content-Type-Options': 'nosniff'});
    res.end(JSON.stringify(value));
}
function authorized(req) {
    const token = req.headers.authorization?.replace(/^Bearer /, '') || '';
    const expected = createHash('sha256').update(config.secret).digest();
    const actual = createHash('sha256').update(token).digest();
    return token.length === config.secret.length && timingSafeEqual(expected, actual);
}

const server = createServer(async (req, res) => {
    if (!authorized(req)) { reply(res, 401, {error: 'UNAUTHORIZED'}); return; }
    const allowedPaths = [
        '/status', '/login', '/qr', '/resolve', '/send', '/receipt', '/disconnect',
        '/friend-request', '/friend-request-status', '/inbox'
    ];
    if (req.method !== 'POST' || !allowedPaths.includes(req.url)) {
        reply(res, 404, {error: 'NOT_FOUND'}); return;
    }
    let raw = '';
    try {
        for await (const chunk of req) {
            raw += chunk.toString('utf8');
            if (raw.length > 65536) throw new Error('REQUEST_TOO_LARGE');
        }
        const input = raw ? JSON.parse(raw) : {};
        if (req.url === '/status') {
            reply(res, 200, {
                phase,
                connected: !!gateway,
                send_enabled: config.send_enabled === true,
                account_id: gateway ? ownId : null,
                features: {
                    friend_request: true,
                    stranger_messaging: true,
                    batch_send: false,
                    listener: true,
                    auto_reply: Boolean(config.auto_reply?.enabled)
                }
            });
        } else if (req.url === '/login') {
            if (!gateway && !loginTask) {
                await rm(qrFile, {force: true});
                phase = 'QR_PENDING';
                loginTask = runConnect(true);
            }
            reply(res, 200, {phase, connected: !!gateway, send_enabled: config.send_enabled === true});
        } else if (req.url === '/qr') {
            if (phase !== 'QR_PENDING') { reply(res, 200, {phase, image: null}); return; }
            try {
                const qrStat = await stat(qrFile);
                if (qrStat.size > 100000) throw new Error('QR_TOO_LARGE');
                const image = (await readFile(qrFile)).toString('base64');
                reply(res, 200, {phase, image});
            } catch (_) { reply(res, 200, {phase, image: null}); }
        } else if (req.url === '/disconnect') {
            if (gateway?.busy || loginTask) { reply(res, 409, {error: 'BUSY'}); return; }
            try { currentApi?.listener?.stop(); } catch (_) {}
            gateway = null;
            currentApi = null;
            ownId = '';
            phase = 'LOGIN_REQUIRED';
            await rm(sessionFile, {force: true});
            await rm(qrFile, {force: true});
            reply(res, 200, {phase, connected: false, send_enabled: false});
        } else if (!gateway) {
            reply(res, 503, {error: 'NOT_CONNECTED'});
        } else if (req.url === '/resolve') {
            reply(res, 200, await gateway.resolve(input.phone, {allowStranger: input.allow_stranger === true}));
        } else if (req.url === '/receipt') {
            reply(res, 200, await gateway.receipt(input.key));
        } else if (req.url === '/friend-request-status') {
            reply(res, 200, await gateway.getFriendRequestStatus(input.phone));
        } else if (req.url === '/inbox') {
            let messages = [];
            try {
                const data = JSON.parse(await readFile(inboxFile, 'utf8'));
                if (Array.isArray(data)) messages = data.slice(0, Number(input.limit) || 50);
            } catch (_) {}
            reply(res, 200, {messages});
        } else if (config.send_enabled !== true) {
            reply(res, 403, {error: 'SEND_DISABLED'});
        } else if (req.url === '/friend-request') {
            reply(res, 200, await gateway.sendFriendRequest(input));
        } else {
            reply(res, 200, await gateway.send({
                phone: input.phone,
                body: input.body,
                key: input.key,
                attachment: input.attachment || null,
                allowStranger: input.allow_stranger === true
            }));
        }
    } catch (error) {
        const category = String(error?.name || 'Error').replace(/[^A-Za-z0-9_]/g, '').slice(0, 40);
        const code = String(error?.cause?.code || error?.code || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 40);
        console.error(`Bridge ${req.url} failed (${category}${code ? ', ' + code : ''}).`);
        reply(res, 400, {error: 'REQUEST_FAILED', details: category});
    }
});

server.listen(config.port, '127.0.0.1', () => {
    console.log(`Zalo cá nhân local bridge: http://127.0.0.1:${config.port} (${phase}).`);
});

async function connect(useQr) {
    const {Zalo} = await import('zca-js');
    const zalo = new Zalo({logging: false, checkUpdate: false});
    let api;
    if (useQr) {
        await mkdir(base, {recursive: true, mode: 0o700});
        phase = 'QR_PENDING';
        await rm(qrFile, {force: true});
        console.log(`Mở file QR trên máy này và quét bằng Zalo của bạn: ${qrFile}`);
        api = await zalo.loginQR({qrPath: qrFile});
    } else {
        const session = JSON.parse(await readFile(sessionFile, 'utf8'));
        api = await zalo.login(session);
    }
    const context = api.getContext();
    ownId = String(api.getOwnId());
    currentApi = api;
    gateway = new PersonalGateway(api, journalFile, ownId);
    phase = 'CONNECTED';
    const session = {cookie: api.getCookie().toJSON(), imei: context.imei, userAgent: context.userAgent};
    await writeFile(sessionFile, JSON.stringify(session), {mode: 0o600});
    await rm(qrFile, {force: true}).catch(() => {});
    console.log('Đã kết nối Zalo cá nhân. Không ghi cookie vào log.');

    // Initialize listener for incoming messages & optional auto-reply
    if (api.listener) {
        try {
            api.listener.on('message', async (message) => {
                try {
                    const data = message?.data;
                    if (!data) return;
                    const item = {
                        msgId: String(data.msgId || ''),
                        uidFrom: String(data.uidFrom || ''),
                        content: typeof data.content === 'string' ? data.content : JSON.stringify(data.content),
                        ts: Number(data.ts || Date.now()),
                        receivedAt: new Date().toISOString()
                    };
                    let inbox = [];
                    try {
                        inbox = JSON.parse(await readFile(inboxFile, 'utf8'));
                        if (!Array.isArray(inbox)) inbox = [];
                    } catch (_) {}
                    inbox.unshift(item);
                    if (inbox.length > 200) inbox = inbox.slice(0, 200);
                    await writeFile(inboxFile, JSON.stringify(inbox, null, 2) + '\n', {mode: 0o600});

                    // Auto-reply when enabled
                    if (config.auto_reply?.enabled && typeof config.auto_reply?.message === 'string'
                        && item.uidFrom && item.uidFrom !== ownId) {
                        await api.sendMessage(config.auto_reply.message, item.uidFrom);
                    }
                } catch (err) {
                    console.error('Error handling incoming message:', err?.message || err);
                }
            });
            api.listener.start().catch(() => {});
        } catch (_) {}
    }
}

function runConnect(useQr) {
    const task = connect(useQr).catch(error => {
        gateway = null;
        currentApi = null;
        phase = useQr ? 'LOGIN_FAILED' : 'LOGIN_REQUIRED';
        const category = String(error?.name || 'Error').replace(/[^A-Za-z0-9_]/g, '').slice(0, 40);
        const code = String(error?.cause?.code || error?.code || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 40);
        console.error((useQr ? 'Đăng nhập QR thất bại' : 'Chưa có phiên hợp lệ')
            + ` (${category}${code ? ', ' + code : ''}).`
            + (useQr ? ' Bấm Kết nối lại trong CRM.' : ' Bấm Kết nối trong CRM để quét QR.'));
    }).finally(() => { if (loginTask === task) loginTask = null; });
    return task;
}
loginTask = runConnect(forceQr);
