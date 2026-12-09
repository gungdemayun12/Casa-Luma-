const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function worker(fetcher = async () => { throw new Error('offline'); }) {
    const handlers = {};
    const removed = [];
    const context = {
        self: { location: { origin: 'https://hadir.test' }, addEventListener: (name, handler) => { handlers[name] = handler; }, clients: { claim: async () => {} } },
        URL, Response,
        fetch: fetcher,
        caches: { keys: async () => ['hadir-v1-shell', 'hadir-v1-runtime', 'unrelated-cache'], delete: async (key) => removed.push(key), match: async () => undefined },
    };
    vm.runInNewContext(fs.readFileSync('public/sw.js', 'utf8'), context);
    return { handlers, removed };
}

test('upgrade removes private legacy caches without touching unrelated caches', async () => {
    const { handlers, removed } = worker();
    let task;
    handlers.activate({ waitUntil: (value) => { task = value; } });
    await task;
    assert.deepEqual(removed.sort(), ['hadir-v1-runtime', 'hadir-v1-shell']);
});

test('offline navigation returns a generic no-store page, never cached account HTML', async () => {
    const { handlers } = worker();
    let task;
    handlers.fetch({ request: { method: 'GET', url: 'https://hadir.test/m', mode: 'navigate' }, respondWith: (value) => { task = value; } });
    const response = await task;
    assert.equal(response.status, 503);
    assert.equal(response.headers.get('Cache-Control'), 'no-store');
    assert.match(await response.text(), /Halaman pribadi tidak disimpan/);
});

for (const path of ['/selfies/private.jpg', '/api/v1/me', '/payroll/1', '/build/assets/app.js?signature=secret']) {
    test(`private or signed resource bypasses cache: ${path}`, () => {
        const { handlers } = worker();
        let intercepted = false;
        handlers.fetch({ request: { method: 'GET', url: `https://hadir.test${path}`, mode: 'cors', headers: new Headers() }, respondWith: () => { intercepted = true; } });
        assert.equal(intercepted, false);
    });
}
