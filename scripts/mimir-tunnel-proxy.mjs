import http from 'node:http';

const server = http.createServer((request, response) => {
    if (request.method !== 'POST' || request.url !== '/api/mimir_stream') {
        response.writeHead(404, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ message: 'Not found.' }));
        return;
    }

    const upstream = http.request({
        hostname: '127.0.0.1',
        port: 8000,
        path: '/api/mimir_stream',
        method: 'POST',
        headers: {
            'Content-Type': request.headers['content-type'] ?? 'application/json',
            Accept: 'application/json',
        },
    }, (upstreamResponse) => {
        response.writeHead(upstreamResponse.statusCode ?? 502, {
            'Content-Type': upstreamResponse.headers['content-type'] ?? 'application/json',
        });
        upstreamResponse.pipe(response);
    });

    upstream.on('error', () => {
        if (! response.headersSent) {
            response.writeHead(502, { 'Content-Type': 'application/json' });
        }
        response.end(JSON.stringify({ message: 'Local API unavailable.' }));
    });

    request.pipe(upstream);
});

server.listen(18081, '127.0.0.1');
