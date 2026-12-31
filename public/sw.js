// 화면 파일은 오프라인 대비 캐시, 읽은 장은 저장해 두었다가 연결이 없을 때 보여 준다.
const SHELL = 'br-shell-v1';
const BIBLE = 'br-bible-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    for (const k of await caches.keys()) {
      // 같은 도메인의 다른 앱 캐시는 건드리지 않는다
      if (k.startsWith('br-') && k !== SHELL && k !== BIBLE) await caches.delete(k);
    }
    await self.clients.claim();
  })());
});

async function networkFirst(req, name, key = req) {
  const cache = await caches.open(name);
  try {
    const res = await fetch(req);
    if (res.ok) cache.put(key, res.clone());
    // 로그인이 풀렸으면 저장해 둔 본문도 지운다
    if (res.status === 401 && name === BIBLE) await caches.delete(BIBLE);
    return res;
  } catch (err) {
    const hit = await cache.match(key);
    if (hit) return hit;
    throw err;
  }
}
async function cacheFirst(req) {
  const cache = await caches.open(SHELL);
  const hit = await cache.match(req);
  if (hit) return hit;
  const res = await fetch(req);
  if (res.ok) cache.put(req, res.clone());
  return res;
}

// 휴대폰 알림. 아이폰은 푸시를 받고 알림을 띄우지 않으면 등록을 끊으므로 항상 띄운다
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data.json(); } catch { /* 내용이 없으면 기본 문구 */ }
  e.waitUntil(self.registration.showNotification(d.title || '성경통독', { body: d.body || '', tag: d.tag || 'br', icon: 'icon-192.png', lang: 'ko' }));
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window' });
    const win = wins.find((w) => w.url.startsWith(self.registration.scope));
    if (!win) return self.clients.openWindow(self.registration.scope);
    win.postMessage('br-home');
    return win.focus();
  })());
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin || !url.href.startsWith(self.registration.scope)) return;
  const path = url.href.slice(self.registration.scope.length);
  if (path.startsWith('api/')) {
    const r = url.searchParams.get('r');
    if (r === '/bible/chapter' || r === '/bible/books') e.respondWith(networkFirst(req, BIBLE));
    return;
  }
  if (path.startsWith('install/')) return;
  if (req.mode === 'navigate') e.respondWith(networkFirst(req, SHELL, self.registration.scope));
  else if (path.startsWith('assets/')) e.respondWith(cacheFirst(req));
  else e.respondWith(networkFirst(req, SHELL));
});
