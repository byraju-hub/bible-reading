// 휴대폰 알림: 기기 등록, 암호화·서명, 선물 알림, 매일 읽기 알림.
// 먼저 `npm run stage && bash tests/env.sh start <폴더>` (새 DB). 푸시 서버는 이 시험이 8091 에 가짜로 띄운다.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { createDecipheriv, createECDH, createHmac, createPublicKey, hkdfSync, randomBytes, verify } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { weekday } from '../src/lib/dates.js';

const BASE = process.env.BR_URL || 'http://127.0.0.1:8090/';
const PUSH = 'http://127.0.0.1:8091/';
const sql = (text) => execFileSync(process.env.BR_MYSQL || 'C:/xampp/mysql/bin/mysql.exe',
  ['-uroot', '-proot', '-P3307', '-h127.0.0.1', '-N', 'br_test', '-e', text], { encoding: 'utf8' }).trim();
const KEY = createHmac('sha256', 'local-test-key').update('push-tick').digest('hex');

// 시험 서버의 시간대를 바꿔 원하는 시각으로
const CONFIG = new URL('../build/br/api/config.php', import.meta.url);
{
  let offset = (12 - new Date().getUTCHours() + 24) % 24;
  if (offset > 14) offset -= 24;
  writeFileSync(CONFIG, readFileSync(CONFIG, 'utf8').replace(/'timezone' => '[^']*'/, `'timezone' => 'Etc/GMT${offset > 0 ? '-' : '+'}${Math.abs(offset)}'`));
}
const minute = new Date().getUTCMinutes();
const at = (h, m = minute) => `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;

// ---------- 가짜 푸시 서버와 기기 ----------
let inbox = [];
let answer = 201;
const server = createServer((req, res) => {
  const parts = [];
  req.on('data', (c) => parts.push(c)).on('end', () => {
    inbox.push({ path: req.url, headers: req.headers, body: Buffer.concat(parts) });
    res.writeHead(answer).end();
  });
}).listen(8091, '127.0.0.1');
const take = () => { const all = inbox; inbox = []; return all; };

class Device {
  constructor(name) {
    this.ecdh = createECDH('prime256v1');
    this.pub = this.ecdh.generateKeys();
    this.auth = randomBytes(16);
    this.path = `/${name}`;
    this.sub = { endpoint: PUSH + name, p256dh: this.pub.toString('base64url'), auth: this.auth.toString('base64url') };
  }
  /** RFC 8291 대로 풀어 본다 */
  open(body) {
    const salt = body.subarray(0, 16);
    assert.equal(body.readUInt32BE(16), 4096);
    const theirs = body.subarray(21, 21 + body[20]);
    const sealed = body.subarray(21 + body[20]);
    const h = (ikm, s, info, n) => Buffer.from(hkdfSync('sha256', ikm, s, info, n));
    const ikm = h(this.ecdh.computeSecret(theirs), this.auth, Buffer.concat([Buffer.from('WebPush: info\0'), this.pub, theirs]), 32);
    const d = createDecipheriv('aes-128-gcm', h(ikm, salt, 'Content-Encoding: aes128gcm\0', 16), h(ikm, salt, 'Content-Encoding: nonce\0', 12));
    d.setAuthTag(sealed.subarray(-16));
    const text = Buffer.concat([d.update(sealed.subarray(0, -16)), d.final()]);
    assert.equal(text.at(-1), 2);
    return JSON.parse(text.subarray(0, -1).toString());
  }
}

class Client {
  cookie = '';
  async check(method, r, data, expect) {
    const res = await fetch(`${BASE}api/index.php?${new URLSearchParams({ r, ...(method === 'GET' ? data : {}) })}`, {
      method,
      headers: { ...(this.cookie && { Cookie: this.cookie }), ...(method === 'POST' && { 'Content-Type': 'application/json', 'X-BR': '1' }) },
      body: method === 'GET' ? undefined : JSON.stringify(data ?? {}),
    });
    const set = res.headers.getSetCookie().filter((c) => c.startsWith('br_sid='));
    if (set.length) this.cookie = set.at(-1).split(';')[0];
    const text = await res.text();
    assert.equal(res.status, expect, `${method} ${r} → ${res.status} ${text.slice(0, 400)}`);
    return JSON.parse(text);
  }
  get(r, d, expect = 200) { return this.check('GET', r, d, expect); }
  post(r, d, expect = 200) { return this.check('POST', r, d, expect); }
}
let passed = 0;
async function step(name, fn) { await fn(); passed++; console.log(`ok  ${name}`); }

const admin = new Client();
const a = new Client();
const b = new Client();
const nobody = new Client();
const phone = new Device('phone');
const tablet = new Device('tablet');
const other = new Device('other');
const tick = async () => { const r = await nobody.post('/push/tick', { key: KEY }); return { ...r, got: take() }; };
let today, aid, bid;

await step('설치, 회원 둘, 오늘 시작하는 공동 통독', async () => {
  await fetch(`${BASE}install/index.php`, { method: 'POST', body: new URLSearchParams({ setup_key: 'local-test-key', username: 'admin', name: '관리자', password: 'admin-pass-123' }) });
  await admin.post('/auth/login', { username: 'admin', password: 'admin-pass-123' });
  today = (await admin.get('/auth/me')).today;
  aid = (await a.post('/auth/join', { username: 'grace', name: '김은혜', password: 'password-1' })).user.id;
  bid = (await b.post('/auth/join', { username: 'hajun', name: '이하준', password: 'password-1' })).user.id;
  const plan = (await admin.get('/plans')).plans[0];
  const g = await admin.post('/admin/group', { name: '겨울 통독', plan_id: plan.id, start_date: today, is_open: true, weekdays: 127 });
  await a.post('/enroll', { group_id: g.id });
  await b.post('/enroll', { group_id: g.id });
});

await step('로그인과 열쇠가 있어야 한다', async () => {
  await nobody.get('/push', {}, 401);
  await nobody.post('/push/on', phone.sub, 401);
  await nobody.post('/push/tick', {}, 403);
  await nobody.post('/push/tick', { key: 'x'.repeat(64) }, 403);
});

await step('푸시 서버가 아닌 주소와 잘못된 열쇠는 받지 않는다', async () => {
  for (const endpoint of ['http://127.0.0.1:3307/', 'http://169.254.169.254/x', 'https://example.com/x', 'https://fcm.googleapis.com.example.com/x',
    'https://fcm.googleapis.com@example.com/x', 'https://fcm.googleapis.com:444/x', 'https://evilpush.apple.com/x', 'http://fcm.googleapis.com/x', '']) {
    await a.post('/push/on', { ...phone.sub, endpoint }, 422);
  }
  await a.post('/push/on', { ...phone.sub, p256dh: 'AAAA' }, 422);
  await a.post('/push/on', { ...phone.sub, p256dh: Buffer.concat([Buffer.from([4]), Buffer.alloc(64, 1)]).toString('base64url') }, 422);
  await a.post('/push/on', { ...phone.sub, auth: 'AAAA' }, 422);
  for (const host of ['fcm.googleapis.com/fcm/send', 'web.push.apple.com', 'updates.push.services.mozilla.com/wpush/v2']) {
    const s = { ...new Device('x').sub, endpoint: `https://${host}/abc` };
    assert.ok((await a.post('/push/on', s)).devices.includes(s.endpoint));
    assert.deepEqual((await a.post('/push/off', s)).devices, []);
  }
});

let vapid;
await step('켜고 시험 알림: 기기만 내용을 풀 수 있고 서명이 맞다', async () => {
  const first = await a.get('/push');
  assert.deepEqual([first.daily, first.daily_at, first.gift, first.devices, first.scheduled, 'last_tick' in first], [true, '08:00', true, [], false, false]);
  vapid = first.key;
  await a.post('/push/on', phone.sub);
  assert.equal(sql(`SELECT daily_at FROM br_push_prefs WHERE user_id=${aid}`), '08:00');
  await a.post('/push/on', phone.sub); // 두 번 눌러도 하나
  assert.equal((await a.post('/push/on', tablet.sub)).devices.length, 2);
  await a.post('/push/test');
  const got = take();
  assert.deepEqual(got.map((x) => x.path).sort(), ['/phone', '/tablet']);
  const m = got.find((x) => x.path === '/phone');
  assert.equal(phone.open(m.body).title, '알림이 잘 와요');
  assert.throws(() => tablet.open(m.body));
  assert.deepEqual([m.headers['content-encoding'], m.headers.ttl], ['aes128gcm', '300']);
  const [, t, k] = m.headers.authorization.match(/^vapid t=(.+), k=(.+)$/);
  assert.equal(k, vapid);
  const [h, p, s] = t.split('.');
  const claims = JSON.parse(Buffer.from(p, 'base64url'));
  assert.equal(claims.aud, 'http://127.0.0.1:8091');
  assert.ok(claims.exp > Date.now() / 1000 && claims.exp < Date.now() / 1000 + 86400);
  const raw = Buffer.from(k, 'base64url');
  const pub = createPublicKey({ format: 'jwk', key: { kty: 'EC', crv: 'P-256', x: raw.subarray(1, 33).toString('base64url'), y: raw.subarray(33).toString('base64url') } });
  assert.ok(verify('sha256', Buffer.from(`${h}.${p}`), { key: pub, dsaEncoding: 'ieee-p1363' }, Buffer.from(s, 'base64url')));
});

await step('암호화를 여러 번 해도 늘 풀린다(앞자리가 0인 열쇠 포함)', async () => {
  for (let i = 0; i < 60; i++) await a.post('/push/test');
  const got = take();
  assert.equal(got.length, 120);
  for (const m of got) (m.path === '/phone' ? phone : tablet).open(m.body);
});

await step('매일 알림: 정한 시각이 되면 안 읽은 사람에게 하루 한 번', async () => {
  assert.deepEqual((await tick()).got, []); // 08:00 은 이미 지난 시각이라 오늘은 없다(지금 12시)
  assert.equal((await a.get('/push')).scheduled, true);
  await a.post('/push/prefs', { daily_at: at(13) });
  assert.equal((await tick()).got.length, 0); // 아직
  sql(`UPDATE br_push_prefs SET daily_at='${at(11)}' WHERE user_id=${aid}`);
  const r = await tick();
  assert.deepEqual([r.sent, r.got.length], [1, 2]);
  const msg = phone.open(r.got.find((x) => x.path === '/phone').body);
  assert.equal(msg.title, '오늘 읽을 말씀');
  assert.match(msg.body, /^\S+ \d+(–\d+)?[장편]/);
  console.log(`    ${msg.body}`);
  assert.equal((await tick()).got.length, 0); // 두 번 보내지 않는다
});

await step('세 시간 넘게 늦으면, 끄면, 다 읽었으면 보내지 않는다', async () => {
  const reset = (t) => sql(`UPDATE br_push_prefs SET daily_at='${t}', daily_done=NULL WHERE user_id=${aid}`);
  reset(at(8));
  assert.equal((await tick()).got.length, 0);
  reset(at(11));
  sql(`UPDATE br_push_prefs SET daily=0 WHERE user_id=${aid}`);
  assert.equal((await tick()).got.length, 0);
  sql(`UPDATE br_push_prefs SET daily=1 WHERE user_id=${aid}`);
  sql(`UPDATE br_enrollments SET weekdays=${127 & ~(1 << weekday(today))} WHERE user_id=${aid}`); // 오늘은 쉬는 날
  assert.equal((await tick()).got.length, 0);
  sql(`UPDATE br_enrollments SET weekdays=127 WHERE user_id=${aid}`);
  const e = (await a.get('/plans')).enrollments[0].id;
  const { items } = await a.get('/day', { e, d: 1 });
  for (const it of items) await a.post('/read', { enrollment_id: e, day_no: 1, book: it.book, chapter: it.chapter, on: true, version: 'krv' });
  reset(at(11));
  assert.equal((await tick()).got.length, 0);
});

await step('시각을 지난 때로 바꾸면 내일부터', async () => {
  sql(`UPDATE br_push_prefs SET daily_done=NULL WHERE user_id=${aid}`);
  await a.post('/push/prefs', { daily_at: at(11, 0) });
  assert.equal(sql(`SELECT daily_done FROM br_push_prefs WHERE user_id=${aid}`), today);
  assert.equal((await a.post('/push/prefs', { gift: false })).daily_at, at(11, 0));
  await a.post('/push/prefs', { gift: true });
  for (const daily_at of ['24:00', '7:00', '12:60', "1' OR"]) await a.post('/push/prefs', { daily_at }, 422);
});

await step('선물하면 받은 사람에게만, 껐거나 일반 버전이면 안 간다', async () => {
  await b.post('/push/on', other.sub);
  const have = async () => (await a.get('/game/basket')).have.findIndex((n) => n > 0);
  sql(`UPDATE br_tokens SET earn_date=earn_date; INSERT INTO br_tokens (user_id,fruit,kind,ref,items,earn_date,created_at) VALUES (${aid},1,'day','t1','[]','${today}',NOW()),(${aid},1,'day','t2','[]','${today}',NOW()),(${aid},1,'day','t3','[]','${today}',NOW())`);
  const gift = async () => a.post('/gift', { to: bid, fruit: await have(), qty: 1 });
  await gift();
  const got = take();
  assert.deepEqual(got.map((x) => x.path), ['/other']);
  assert.equal(other.open(got[0].body).body, '김은혜 님이 열매 1개를 보냈어요.');
  await b.post('/push/prefs', { gift: false });
  await gift();
  assert.equal(take().length, 0);
  await b.post('/push/prefs', { gift: true });
  await b.post('/me/save', { prefs: { mode: 'plain' } });
  await gift();
  assert.equal(take().length, 0);
});

await step('푸시 서버가 안 되면 다음에 다시, 없어진 기기는 지운다', async () => {
  sql(`UPDATE br_push_prefs SET daily_at='${at(11)}', daily_done=NULL WHERE user_id=${bid}`);
  answer = 503;
  assert.deepEqual([(await tick()).sent, sql(`SELECT daily_done FROM br_push_prefs WHERE user_id=${bid}`)], [0, 'NULL']);
  await b.post('/push/test', {}, 502);
  answer = 410;
  take();
  await tick();
  answer = 201;
  assert.deepEqual((await b.get('/push')).devices, []);
  assert.equal((await tick()).got.length, 0);
});

await step('같은 기기를 다른 회원이 켜면 옮겨 가고, 남의 기기는 끌 수 없다', async () => {
  await b.post('/push/on', tablet.sub);
  assert.deepEqual((await a.get('/push')).devices, [phone.sub.endpoint]);
  await b.post('/push/off', phone.sub);
  assert.equal((await a.get('/push')).devices.length, 1);
  for (let i = 0; i < 12; i++) await b.post('/push/on', new Device(`many${i}`).sub);
  assert.equal((await b.get('/push')).devices.length, 10);
});

await step('관리자는 마지막 실행을 보고, 회원을 지우면 기기도 지워진다', async () => {
  assert.match((await admin.get('/push')).last_tick, /^\d{4}-/);
  await admin.post('/admin/user', { id: bid, action: 'delete' });
  assert.equal(sql(`SELECT (SELECT COUNT(*) FROM br_push_devices WHERE user_id=${bid}) + (SELECT COUNT(*) FROM br_push_prefs WHERE user_id=${bid})`), '0');
});

server.close();
console.log(`\n${passed}개 통과`);
