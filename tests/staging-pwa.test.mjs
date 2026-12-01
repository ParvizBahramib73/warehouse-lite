import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { openDb } from '../src/data.js';

const origin = 'https://staging-anbar.parvizbahrami.ir';

test('staging opens only its clean IndexedDB namespace', async () => {
  const opened = [];
  const previous = Object.getOwnPropertyDescriptor(globalThis, 'location');
  const previousDb = Object.getOwnPropertyDescriptor(globalThis, 'indexedDB');
  Object.defineProperty(globalThis, 'location', { configurable: true, value: new URL(origin) });
  Object.defineProperty(globalThis, 'indexedDB', { configurable: true, value: {
    open(name, version) {
      opened.push([name, version]);
      const request = { result: {} };
      queueMicrotask(() => request.onsuccess());
      return request;
    },
  } });
  try {
    await openDb();
    assert.deepEqual(opened, [['anbar-saas-staging-v1', 2]]);
  } finally {
    if (previous) Object.defineProperty(globalThis, 'location', previous);
    else delete globalThis.location;
    if (previousDb) Object.defineProperty(globalThis, 'indexedDB', previousDb);
    else delete globalThis.indexedDB;
  }
});

test('the offline worker keeps API, admin and arbitrary responses out of shell cache', async () => {
  const events = {};
  const cached = [];
  const state = { cacheControl: '', redirected: false, ok: true };
  runInNewContext(readFileSync(new URL('../sw.js', import.meta.url), 'utf8'), {
    URL,
    self: { location: { origin }, registration: { scope: origin+'/' }, addEventListener(event, callback) { events[event] = callback; } },
    caches: { async open() { return { async match() {}, async put(request) { cached.push(request.url); } }; } },
    async fetch() { return { ...state, headers: new Headers({ 'Cache-Control': state.cacheControl }), clone: () => ({}) }; },
  });
  function intercept(path, method = 'GET') {
    let response;
    events.fetch({ request: { url: new URL(path, origin).href, method }, respondWith(value) { response = value; } });
    return response;
  }
  for (const path of ['/admin/', '/admin/api/v1/users', '/api/v1/auth/me', '/api/v1/health', '/download/abc', '/index.html?private=1', 'https://other.invalid/app.css']) {
    assert.equal(intercept(path), undefined, path);
  }
  assert.equal(intercept('/app.css', 'POST'), undefined);
  await intercept('/app.css');
  state.cacheControl = 'private, max-age=30';
  await intercept('/src/app.js');
  state.cacheControl = 'no-store';
  await intercept('/icons/icon-192.png');
  state.cacheControl = '';
  state.redirected = true;
  await intercept('/manifest.webmanifest');
  assert.deepEqual(cached, [origin+'/app.css']);
});
