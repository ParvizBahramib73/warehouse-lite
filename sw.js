const PREFIX = 'warehouse-lite-v02-shell-';
const CACHE = `${PREFIX}v029-20261130a`;
const LEGACY_PREFIX = 'warehouse-lite-shell-v';
const SCOPE_PATH = new URL(self.registration.scope).pathname;
const SHELL=['./','./index.html','./app.css','./src/app.js','./src/domain.js','./src/data.js','./src/backup.js','./src/utils.js','./src/jalali.js','./src/rial-input.js','./src/returns.js','./src/contacts.js','./src/customer-statement.js','./src/rial-words.js','./src/share-card.js','./manifest.webmanifest','./icons/icon-192.png','./icons/icon-512.png'];
const SHELL_URLS = new Set(SHELL.map(file => new URL(file, self.registration.scope).href));
function cacheable(response) {
  const cacheControl = response.headers.get('Cache-Control') || '';
  return response.ok && !response.redirected && !/\b(?:private|no-store)\b/i.test(cacheControl);
}
self.addEventListener('install', event => event.waitUntil((async () => {
  const responses = await Promise.all([...SHELL_URLS].map(async url => {
    const response = await fetch(url, { cache: 'reload', redirect: 'error' });
    if (!cacheable(response)) throw new Error('Shell response cannot be cached.');
    return [url, response];
  }));
  const cache = await caches.open(CACHE);
  await Promise.all(responses.map(([url, response]) => cache.put(url, response)));
  await self.skipWaiting();
})()));
self.addEventListener('activate', event => event.waitUntil(Promise.all([
  caches.keys().then(keys => Promise.all(keys
    .filter(key => (key.startsWith(PREFIX) || key.startsWith(LEGACY_PREFIX)) && key !== CACHE)
    .map(key => caches.delete(key)))),
  self.clients.claim(),
])));
self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin || !url.pathname.startsWith(SCOPE_PATH) || !SHELL_URLS.has(url.href)) return;
  event.respondWith(caches.open(CACHE).then(cache => cache.match(event.request).then(cached =>
    cached || fetch(event.request).then(response => {
      if (cacheable(response)) {
        return cache.put(event.request, response.clone()).catch(() => undefined).then(() => response);
      }
      return response;
    })
  )));
});
