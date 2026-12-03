import {randomBytes} from 'node:crypto';
import {mkdir, writeFile} from 'node:fs/promises';
import {fileURLToPath} from 'node:url';
import {dirname, resolve} from 'node:path';

const directory = resolve(dirname(fileURLToPath(import.meta.url)), '../local');
await mkdir(directory, {recursive: true, mode: 0o700});
const file = resolve(directory, 'personal-bridge.json');
const config = {port: 18765, secret: randomBytes(32).toString('hex'), send_enabled: false};
try {
    await writeFile(file, JSON.stringify(config, null, 2) + '\n', {flag: 'wx', mode: 0o600});
    console.log('Đã tạo cấu hình local tại automessage/local/personal-bridge.json. Gửi thật đang tắt.');
} catch (error) {
    if (error.code !== 'EEXIST') throw error;
    console.log('Cấu hình local đã có; không ghi đè secret.');
}
