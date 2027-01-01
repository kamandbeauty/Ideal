// Generate a versioned, allowlisted service worker after the production build.
// It never caches API calls, signed image URLs, authenticated pages or user data.
import { mkdir, readdir, readFile, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
const root = new URL('../dist/', import.meta.url);
const directory = new URL('assets/', root);
const names = (await readdir(directory)).filter(name => /\.(js|css|woff2|woff|png|webp|svg|jpe?g)$/.test(name)).sort();
const staticPaths = [
  '/offline.html',
  '/icons/apple-touch-icon.png',
  '/icons/icon-192.png',
  '/icons/icon-512.png',
  '/icons/icon-maskable-512.png',
  '/icons/app.svg',
  '/images/building-illustration.jpg',
  ...names.map(name => '/assets/' + name),
];
// Optional illustrations must not compete with the first usable screen on a
// slow connection. They remain public and cached only when actually requested.
const precachePaths = staticPaths.filter(path =>
  path !== '/images/building-illustration.jpg' &&
  !/^\/assets\/emerald-(building|safe)-[^/]+\.webp$/.test(path)
);
const digest = createHash('sha256');
digest.update(JSON.stringify(precachePaths));
for (const path of staticPaths) digest.update(await readFile(new URL(path.slice(1), root)));
const version = digest.digest('hex').slice(0, 16);
const worker = `const CACHE = 'apartment-yar-static-${version}';
const STATIC = new Set(${JSON.stringify(staticPaths)});
const PRECACHE = ${JSON.stringify(precachePaths)};
self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(PRECACHE)));
});
self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('apartment-yar-static-') && key !== CACHE).map(key => caches.delete(key)))).then(() => self.clients.claim()));
});
self.addEventListener('push', event => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch {}
  const title = typeof data.title === 'string' ? data.title.slice(0,100) : 'آپارتمان‌یار';
  const body = typeof data.body === 'string' ? data.body.slice(0,160) : 'اعلان جدیدی دارید.';
  event.waitUntil(self.registration.showNotification(title,{body,icon:'/icons/icon-192.png',badge:'/icons/icon-192.png',tag:'ideal-update',renotify:true}));
});
self.addEventListener('notificationclick', event => {
  event.notification.close();
  event.waitUntil(self.clients.matchAll({type:'window',includeUncontrolled:true}).then(clients => {
    if(clients.length) return clients[0].focus();
    return self.clients.openWindow('/');
  }));
});
self.addEventListener('fetch', event => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin) return;
  // Only the explicitly known SPA routes get the generic connection screen.
  // A normal navigation always comes from the server, never from a stored session.
  if (request.mode === 'navigate' && ['/', '/resident', '/resident/', '/index.html'].includes(url.pathname)) {
    event.respondWith(fetch(request).catch(async () => {
      const offline = await caches.open(CACHE).then(cache => cache.match('/offline.html'));
      return offline || new Response('Connection unavailable', {status: 503, headers: {'Content-Type': 'text/plain; charset=utf-8'}});
    }));
    return;
  }
  if (url.search || !STATIC.has(url.pathname)) return;
  event.respondWith(caches.open(CACHE).then(async cache => {
    const existing = await cache.match(url.pathname);
    if (existing) return existing;
    const response = await fetch(request);
    if (response.ok && response.type === 'basic') await cache.put(url.pathname, response.clone());
    return response;
  }));
});
`;
await writeFile(new URL('sw.js', root), worker);
// Serve direct app links on static hosts without rewrite rules.
const index = await readFile(new URL('index.html', root));
for (const route of ['resident']) {
  await mkdir(new URL(route + '/', root), {recursive: true});
  await writeFile(new URL(route + '/index.html', root), index);
}
console.log('PWA prepared: ' + precachePaths.length + ' essential public assets, ' + (staticPaths.length-precachePaths.length) + ' optional public assets on demand, version ' + version);
