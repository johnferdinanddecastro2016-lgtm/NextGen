import net from 'node:net';
import { mkdir, writeFile } from 'node:fs/promises';

const messages = [];
await mkdir('storage/app/qa-20261112', { recursive: true });
net.createServer((socket) => {
    socket.setEncoding('utf8');
    socket.write('220 localhost audit SMTP\r\n');
    let input = '', body = '', data = false, authSteps = 0;
    socket.on('data', async (chunk) => {
        input += chunk;
        while (input.includes('\r\n')) {
            const split = input.indexOf('\r\n');
            const line = input.slice(0, split);
            input = input.slice(split + 2);
            if (data) {
                if (line === '.') {
                    data = false;
                    messages.push({ receivedAt: new Date().toISOString(), body });
                    await writeFile('storage/app/qa-20261112/smtp-capture.json', JSON.stringify(messages, null, 2));
                    body = '';
                    socket.write('250 Message accepted by local audit sink\r\n');
                } else body += line + '\r\n';
            } else if (authSteps) {
                authSteps--;
                socket.write(authSteps ? '334 UGFzc3dvcmQ6\r\n' : '235 Authentication successful\r\n');
            } else if (/^(EHLO|HELO)/i.test(line)) socket.write('250-localhost\r\n250-AUTH LOGIN PLAIN\r\n250 SIZE 10485760\r\n');
            else if (/^AUTH LOGIN/i.test(line)) { authSteps = 2; socket.write('334 VXNlcm5hbWU6\r\n'); }
            else if (/^AUTH PLAIN/i.test(line)) socket.write('235 Authentication successful\r\n');
            else if (/^DATA/i.test(line)) { data = true; socket.write('354 End data with CRLF.CRLF\r\n'); }
            else if (/^QUIT/i.test(line)) socket.end('221 Goodbye\r\n');
            else socket.write('250 OK\r\n');
        }
    });
    socket.on('error', () => {});
}).listen(1026, '127.0.0.1', () => console.log('Local audit SMTP sink listening on 127.0.0.1:1026; external delivery is impossible.'));
