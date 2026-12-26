'use strict';
// Guarda só a página "sem internet". Telas e dados do sistema nunca ficam no aparelho.
const CACHE = 'gf-offline-1';
const PAGE = 'assets/offline.html';

self.addEventListener('install', (ev) => {
  ev.waitUntil(caches.open(CACHE).then((c) => c.add(new Request(PAGE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (ev) => {
  ev.waitUntil(caches.keys()
    .then((keys) => Promise.all(keys.filter((k) => k.startsWith('gf-offline-') && k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener('fetch', (ev) => {
  const { request } = ev;
  // Envios de formulário, arquivos e downloads seguem direto para o servidor.
  if (request.mode !== 'navigate' || request.method !== 'GET' || /[?&]r=[a-z.]+\.(csv|pdf)\b/.test(request.url)) return;
  ev.respondWith(fetch(request).catch(async () => (await caches.match(PAGE)) ?? Response.error()));
});
