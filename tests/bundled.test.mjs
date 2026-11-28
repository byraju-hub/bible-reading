// 함께 배포하는 본문만 있는 설치. 먼저 `npm run stage` 후
// build/br/data/bible 에서 krv·easy·niv 를 지우고 `bash tests/env.sh start <폴더>`.
import assert from 'node:assert/strict';

const BASE = process.env.BR_URL || 'http://127.0.0.1:8090/';
let cookie = '';
async function call(method, r, data = {}) {
  const q = new URLSearchParams({ r, ...(method === 'GET' ? data : {}) });
  const res = await fetch(`${BASE}api/index.php?${q}`, {
    method,
    headers: { Cookie: cookie, ...(method === 'POST' && { 'X-BR': '1', 'Content-Type': 'application/json' }) },
    body: method === 'POST' ? JSON.stringify(data) : undefined,
  });
  const set = res.headers.getSetCookie().filter((c) => c.startsWith('br_sid='));
  if (set.length) cookie = set.at(-1).split(';')[0];
  return { status: res.status, body: await res.json() };
}

const install = await (await fetch(`${BASE}install/index.php`, {
  method: 'POST',
  body: new URLSearchParams({ setup_key: 'local-test-key', username: 'admin', name: 'admin', password: 'admin-pass-123' }),
})).text();
assert.match(install, /설치를 마쳤습니다/);
assert.match(install, /서버에 있는 역본: 개역한글, WEB/);
assert.doesNotMatch(install, /본문 파일이 없습니다/);

assert.equal((await call('POST', '/auth/login', { username: 'admin', password: 'admin-pass-123' })).status, 200);
const me = (await call('GET', '/auth/me')).body;
assert.equal(me.bible.base, 'kor61');
assert.deepEqual(me.bible.versions.map((v) => v.code), ['kor61', 'web']);
const ko = (await call('GET', '/bible/chapter', { ver: 'kor61', book: 19, ch: 23 })).body.vs;
const en = (await call('GET', '/bible/chapter', { ver: 'web', book: 19, ch: 23 })).body.vs;
assert.equal(ko[0].t, '여호와는 나의 목자시니 내가 부족함이 없으리로다');
assert.match(en[0].t, /The LORD is my shepherd/);
assert.equal((await call('GET', '/bible/chapter', { ver: 'krv', book: 1, ch: 1 })).status, 503);
assert.equal((await call('POST', '/read', { book: 1, chapter: 1, on: true, version: 'krv' })).status, 200);
console.log('ok  함께 배포하는 본문만으로 설치·읽기');
