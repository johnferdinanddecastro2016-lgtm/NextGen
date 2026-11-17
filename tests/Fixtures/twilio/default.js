const http = require('http');
const sid = 'SM' + 'a'.repeat(32);
http.createServer(async (req, res) => {
    res.setHeader('Content-Type', 'application/json');
    if (!req.headers.authorization?.startsWith('Basic ')) {
        res.writeHead(401); res.end(JSON.stringify({ code: 20003, message: 'Authentication required' })); return;
    }
    const path = req.url.split('?')[0];
    if (req.method === 'POST' && path === '/2010-04-01/Accounts/ACtest/Messages.json') {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const parsed = typeof req.body === 'string' || Buffer.isBuffer(req.body) ? Object.fromEntries(new URLSearchParams(String(req.body))) : req.body;
        const body = parsed && Object.keys(parsed).length ? parsed : Object.fromEntries(new URLSearchParams(raw));
        if (!String(req.headers['content-type']).includes('application/x-www-form-urlencoded') || !body.To || !body.From || !body.Body) {
            console.log('Form contract mismatch', JSON.stringify({ contentType: req.headers['content-type'], bodyType: typeof req.body, keys: Object.keys(body) }));
            res.writeHead(400); res.end(JSON.stringify({ code: 21604, message: 'Required form fields missing' })); return;
        }
        if (body.Body.includes('reject-test')) {
            res.writeHead(400); res.end(JSON.stringify({ code: 21608, message: 'Destination not verified' })); return;
        }
        res.writeHead(201); res.end(JSON.stringify({ sid, status: 'queued' })); return;
    }
    if (req.method === 'GET' && path === `/2010-04-01/Accounts/ACtest/Messages/${sid}.json`) {
        res.end(JSON.stringify({ sid, status: 'delivered' })); return;
    }
    res.writeHead(501); res.end(JSON.stringify({ message: 'Outside the tested contract' }));
}).listen(process.env.PORT || 4011);
