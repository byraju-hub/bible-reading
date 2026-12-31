// 캐릭터 버전: 열매 적립·회수·한도·보너스, 선물, 함께, 시상, 캐릭터 그림.
// 먼저 `npm run stage && bash tests/env.sh start <폴더>` (새 DB). 지난 날짜 읽음은 DB 에 직접 넣는다.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { addDays, weekday } from '../src/lib/dates.js';

const BASE = process.env.BR_URL || 'http://127.0.0.1:8090/';
const sql = (text) => execFileSync(process.env.BR_MYSQL || 'C:/xampp/mysql/bin/mysql.exe',
  ['-uroot', '-proot', '-P3307', '-h127.0.0.1', '-N', 'br_test', '-e', text], { encoding: 'utf8' });

// 열매 개수는 읽은 시각에 따라 달라서, 시험 서버의 시간대를 바꿔 원하는 시각으로 맞춘다
const CONFIG = new URL('../build/br/api/config.php', import.meta.url);
const setHour = (hour) => {
  let offset = (hour - new Date().getUTCHours() + 24) % 24;
  if (offset > 14) offset -= 24;
  const zone = `Etc/GMT${offset > 0 ? '-' : '+'}${Math.abs(offset)}`; // 부호가 반대다
  writeFileSync(CONFIG, readFileSync(CONFIG, 'utf8').replace(/'timezone' => '[^']*'/, `'timezone' => '${zone}'`));
};
setHour(18);

class Client {
  cookie = '';
  async raw(url, opts = {}) {
    const res = await fetch(BASE + url, { ...opts, headers: { ...(this.cookie && { Cookie: this.cookie }), ...opts.headers } });
    const set = res.headers.getSetCookie().filter((c) => c.startsWith('br_sid='));
    if (set.length) this.cookie = set.at(-1).split(';')[0];
    return res;
  }
  async check(method, r, data, expect) {
    const q = new URLSearchParams({ r, ...(method === 'GET' ? data : {}) });
    const res = await this.raw(`api/index.php?${q}`, {
      method,
      headers: method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-BR': '1' },
      body: method === 'GET' ? undefined : JSON.stringify(data ?? {}),
    });
    const text = await res.text();
    assert.equal(res.status, expect, `${method} ${r} ${JSON.stringify(data)?.slice(0, 200)} → ${res.status} ${text.slice(0, 400)}`);
    return JSON.parse(text);
  }
  get(r, d, expect = 200) { return this.check('GET', r, d, expect); }
  post(r, d, expect = 200) { return this.check('POST', r, d, expect); }
}

let passed = 0;
async function step(name, fn) {
  await fn();
  passed++;
  console.log(`ok  ${name}`);
}

const admin = new Client();
const a = new Client();
const b = new Client();
const c = new Client(); // 공동 통독 밖
let today, aid, bid, cid, gid, ea;

/** 한 일차를 모두 읽음으로. 마지막 응답을 돌려준다 */
async function readDay(who, e, d, on = true) {
  const { items } = await who.get('/day', { e, d });
  const replies = [];
  for (const it of items) replies.push(await who.post('/read', { enrollment_id: e, day_no: d, book: it.book, chapter: it.chapter, on, version: 'krv' }));
  return { items, replies, last: replies.at(-1), earned: replies.flatMap((x) => x.reward.earned) };
}
const toggle = (who, e, d, it, on) => who.post('/read', { enrollment_id: e, day_no: d, book: it.book, chapter: it.chapter, on, version: 'krv' });

await step('설치, 회원 셋, 공동 통독', async () => {
  const html = await (await admin.raw('install/index.php', { method: 'POST', body: new URLSearchParams({ setup_key: 'local-test-key', username: 'admin', name: '관리자', password: 'admin-pass-123' }) })).text();
  assert.match(html, /설치를 마쳤습니다/);
  today = (await admin.get('/auth/me')).today;
  await admin.post('/auth/login', { username: 'admin', password: 'admin-pass-123' });
  const join = async (who, username, name) => (await who.post('/auth/join', { username, name, password: 'password-1' })).user.id;
  aid = await join(a, 'eunhye', '김은혜');
  bid = await join(b, 'hajun', '이하준');
  cid = await join(c, 'outsider', '박바깥');
  const plan = (await a.get('/plans')).plans.find((p) => p.slug === 'd90');
  gid = (await admin.post('/admin/group', { name: '겨울 통독', plan_id: plan.id, start_date: today, weekdays: 127, pace: 'fit' })).id;
  ea = (await a.post('/enroll', { group_id: gid })).id;
  await b.post('/enroll', { group_id: gid });
  assert.deepEqual((await a.get('/auth/me')).user.prefs, {});
});

await step('화면 버전 설정 저장', async () => {
  await a.post('/me/save', { prefs: { mode: 'character', sound: true, celebrate: false, public: true } });
  await a.post('/me/save', { prefs: { mode: 'zzz', sound: 'yes' } });
  assert.deepEqual((await a.get('/auth/me')).user.prefs, { mode: 'character', celebrate: false, sound: true, public: true });
});

let first;
await step('하루 분량을 마치면 1개, 7일 연속이면 보너스 1개', async () => {
  // 지난 6일의 읽음
  for (let i = 1; i <= 6; i++) sql(`INSERT INTO br_marks (user_id, book, chapter, read_at) VALUES (${aid}, 66, ${i}, '${addDays(today, -i)} 08:00:00')`);
  const { items, replies, earned } = await readDay(a, ea, 1);
  assert.ok(items.length > 1);
  assert.ok(replies.slice(0, -1).every((r) => r.reward.earned.length === 0), '마지막 장 전에는 없다');
  assert.deepEqual(earned.map((x) => x.kind), ['day', 'bonus']);
  assert.ok(earned.every((x) => x.fruit >= 0 && x.fruit < 9));
  assert.equal(replies.at(-1).reward.streak, 7);
  assert.equal(replies.at(-1).reward.tokens, 2);
  first = earned;
});

await step('읽음을 취소하면 회수하고, 다시 마치면 같은 열매', async () => {
  const { items } = await a.get('/day', { e: ea, d: 1 });
  for (let n = 0; n < 4; n++) {
    const off = await toggle(a, ea, 1, items[0], false);
    assert.equal(off.reward.tokens, 0);
    const on = await toggle(a, ea, 1, items[0], true);
    assert.deepEqual(on.reward.earned, first);
  }
  assert.equal(sql(`SELECT COUNT(*) FROM br_tokens WHERE user_id=${aid}`).trim(), '2');
  // 이미 읽은 장을 또 읽음으로 보내도 늘지 않는다
  assert.deepEqual((await toggle(a, ea, 1, items[0], true)).reward.earned, []);
});

await step('일차 열매는 하루 3개까지', async () => {
  assert.equal((await readDay(a, ea, 2)).earned.length, 1);
  assert.equal((await readDay(a, ea, 3)).earned.length, 1);
  const four = await readDay(a, ea, 4);
  assert.equal(four.earned.length, 0);
  assert.equal(four.last.reward.capped, true);
  assert.equal((await a.get('/game/basket')).earned, 4); // 일차 3 + 보너스 1
});

await step('통독 길과 요약', async () => {
  const home = await a.get('/game/home');
  assert.equal(home.streak, 7);
  assert.equal(home.read_today, true);
  assert.equal(home.path.id, ea);
  assert.equal(home.path.current, 5);
  assert.equal(home.path.days.length, 7);
  const at = (n) => home.path.days.find((d) => d.day === n);
  assert.deepEqual([home.path.today, home.path.days[0].day, home.path.start.day, home.path.late], [1, 1, 5, null]); // 오늘(1일차)을 다 읽었으면 다음에 읽을 날
  assert.equal(at(2).left, 0);
  assert.ok(at(2).fruit !== null);
  assert.equal(at(4).left, 0);
  assert.equal(at(4).fruit, null); // 한도에 걸린 날
  assert.equal((await a.get('/game/home', { day: 1 })).path.days[0].fruit, first[0].fruit);
  assert.equal(home.enrollments[0].today_left, 0);
  assert.ok(home.enrollments[0].today_total > 0);
  assert.equal(home.enrollments[0].group.members, 2);
  const far = await a.get('/game/home', { e: ea, day: 90 });
  assert.equal(far.path.days.at(-1).day, 90);
  const cal = await a.get('/game/streak');
  assert.equal(cal.longest, 7);
  assert.equal(cal.next_bonus, 7);
  assert.ok(cal.days[today] !== null);
  assert.deepEqual(await a.get('/game/summary'), { streak: 7, tokens: 4 });
});

await step('쉬는 요일은 연속 기록을 끊지 않는다', async () => {
  const mask = 127 & ~(1 << weekday(addDays(today, -1)));
  const plan = (await c.get('/plans')).plans.find((p) => p.slug === 'd90');
  await c.post('/enroll', { plan_id: plan.id, weekdays: mask, pace: 'keep' });
  sql(`INSERT INTO br_marks (user_id, book, chapter, read_at) VALUES (${cid}, 66, 1, '${addDays(today, -2)} 08:00:00')`);
  await c.post('/read', { book: 66, chapter: 2, on: true });
  assert.equal((await c.get('/game/summary')).streak, 2);
  assert.equal((await c.get('/today')).stats.streak, 2);
  // 매일 읽는 사람은 하루 빠지면 끊기고, 끊긴 기록을 알려 준다
  sql(`INSERT INTO br_marks (user_id, book, chapter, read_at) VALUES (${bid}, 66, 1, '${addDays(today, -4)} 08:00:00'), (${bid}, 66, 2, '${addDays(today, -3)} 08:00:00')`);
  const home = await b.get('/game/home');
  assert.deepEqual([home.streak, home.broken, home.read_today], [0, 2, false]);
});

let sentFruit;
await step('선물: 가진 만큼, 같은 공동 통독에게만', async () => {
  const have = (await a.get('/game/basket')).have;
  sentFruit = have.findIndex((n) => n > 0);
  const none = have.findIndex((n) => n === 0);
  await a.post('/gift', { to: aid, fruit: sentFruit, qty: 1 }, 422);
  await a.post('/gift', { to: cid, fruit: sentFruit, qty: 1 }, 403);
  await c.post('/gift', { to: aid, fruit: 0, qty: 1 }, 403);
  await a.post('/gift', { to: bid, fruit: none, qty: 1 }, 422);
  await a.post('/gift', { to: bid, fruit: sentFruit, qty: have[sentFruit] + 1 }, 422);
  await a.post('/gift', { to: bid, fruit: sentFruit, qty: 0 }, 422);
  await a.post('/gift', { to: bid, fruit: sentFruit, qty: 1, message: 9 }, 422);
  const after = await a.post('/gift', { to: bid, fruit: sentFruit, qty: 1, message: 2 });
  assert.deepEqual([after.earned, after.sent, after.total], [4, 1, 3]);
  const got = await b.get('/game/basket');
  assert.deepEqual([got.earned, got.received, got.total, got.have[sentFruit]], [0, 1, 1, 1]);
});

await step('받은 알림과 고마워요', async () => {
  const [gift] = (await b.get('/game/home')).gifts;
  assert.deepEqual([gift.name, gift.fruit, gift.qty, gift.message], ['김은혜', sentFruit, 1, 2]);
  await c.post('/gift/seen', { id: gift.id, thank: true }); // 남의 선물은 바뀌지 않는다
  assert.equal((await b.get('/game/home')).gifts.length, 1);
  await b.post('/gift/seen', { id: gift.id, thank: true });
  assert.equal((await b.get('/game/home')).gifts.length, 0);
  const [thanks] = (await a.get('/game/home')).thanks;
  assert.equal(thanks.name, '이하준');
  await a.post('/gift/thanks_seen', { id: thanks.id });
  assert.equal((await a.get('/game/home')).thanks.length, 0);
  // 받은 열매는 다시 선물할 수 있다
  await b.post('/gift', { to: aid, fruit: sentFruit, qty: 1, message: 0 });
});

await step('함께: 참여자, 주간 목표, 소식, 숨기기', async () => {
  const t = await a.get('/game/together');
  assert.deepEqual(t.members.map((m) => m.name), ['김은혜', '이하준']);
  assert.equal(t.week, 4);
  assert.equal(t.goal, 16); // 인원 × 8 (최소 10)
  assert.ok(t.feed.some((f) => f.type === 'gift' && f.to === '이하준'));
  assert.ok(t.feed.some((f) => f.type === 'streak' && f.days === 7));
  assert.ok(t.feed.some((f) => f.type === 'idle' && f.name === '이하준' && f.days === 3));
  const [ma, mb] = t.members;
  assert.deepEqual([ma.state, ma.streak, mb.state, mb.streak], ['done', 7, 'wait', 0]);
  assert.ok(ma.percent > mb.percent);
  assert.equal((await c.get('/game/together')).group, null);
  // 참여하지 않은 공동 통독은 번호를 넣어도 보이지 않는다
  assert.deepEqual((await c.get('/game/together', { g: gid })), { groups: [], group: null });
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: true, week_goal: 200 });
  await b.post('/me/save', { prefs: { public: false } });
  const hidden = await a.get('/game/together');
  assert.equal(hidden.goal, 200);
  const off = hidden.members.find((m) => m.id === bid);
  assert.deepEqual([off.state, off.percent, off.streak], ['', null, null]);
  assert.ok(!hidden.feed.some((f) => f.name === '이하준' || f.to === '이하준'));
});

await step('시상 현황: 관리자만, 선물해도 모은 수는 그대로', async () => {
  await a.get('/admin/awards', undefined, 403);
  await admin.get('/admin/awards', { from: today, to: addDays(today, -1) }, 422);
  const r = await admin.get('/admin/awards', { from: addDays(today, -30), to: today, group: gid });
  assert.equal(r.rows.length, 2);
  const [top, second] = r.rows;
  assert.deepEqual([top.name, top.earned, top.sent, top.received, top.streak], ['김은혜', 4, 1, 1, 7]);
  assert.deepEqual([second.name, second.earned, second.sent, second.received], ['이하준', 0, 1, 1]);
  assert.equal((await admin.get('/admin/awards')).rows.length, 4);
});

await step('선물한 뒤 취소해도 가진 수는 음수가 되지 않는다', async () => {
  for (let d = 1; d <= 4; d++) await readDay(a, ea, d, false);
  const bag = await a.get('/game/basket');
  assert.equal(bag.earned, 0);
  assert.ok(bag.have.every((n) => n >= 0));
  assert.equal((await admin.get('/admin/awards', { group: gid })).rows.find((x) => x.id === aid).earned, 0);
});

await step('처음부터 다시 읽어도 모은 열매는 남고, 같은 분량에서 다시 받는다', async () => {
  await readDay(a, ea, 1);
  const kept = (await a.get('/game/basket')).earned;
  assert.ok(kept >= 1);
  const { current } = await a.get('/progress');
  await a.post('/cycle/restart', { chapters: current.chapters });
  assert.equal((await a.get('/game/basket')).earned, kept);
  sql(`UPDATE br_tokens SET earn_date='${addDays(today, -1)}' WHERE user_id=${aid}`); // 하루 한도를 비운다
  assert.ok((await readDay(a, ea, 1)).earned.some((x) => x.kind === 'day'));
});

await step('오후 2시 전에 마치면 2개, 그 뒤에는 1개. 다시 마치면 처음 개수대로', async () => {
  const d = new Client();
  await d.post('/auth/join', { username: 'earlybird', name: '이른새', password: 'password-1' });
  const plan = (await d.get('/plans')).plans.find((p) => p.slug === 'd90');
  setHour(13);
  const e = (await d.post('/enroll', { plan_id: plan.id })).id;
  const early = await readDay(d, e, 1);
  assert.deepEqual(early.earned.map((x) => x.kind), ['day', 'early']);
  assert.equal(early.last.reward.tokens, 2);
  assert.equal((await toggle(d, e, 1, early.items[0], false)).reward.tokens, 0);
  setHour(14);
  assert.deepEqual((await toggle(d, e, 1, early.items[0], true)).reward.earned, early.earned);
  const late = await readDay(d, e, 2);
  assert.deepEqual(late.earned.map((x) => x.kind), ['day']);
  await toggle(d, e, 2, late.items[0], false);
  setHour(9);
  assert.deepEqual((await toggle(d, e, 2, late.items[0], true)).reward.earned, late.earned);
  // 한도는 분량 수: 세 번째 분량도 2개, 네 번째는 없다
  setHour(13);
  sql("UPDATE br_tokens t JOIN br_users u ON u.id=t.user_id SET t.earn_date='" + (await d.get('/auth/me')).today + "' WHERE u.username='earlybird'");
  assert.equal((await readDay(d, e, 3)).earned.length, 2);
  const four = await readDay(d, e, 4);
  assert.deepEqual([four.earned.length, four.last.reward.capped], [0, true]);
  assert.equal((await d.get('/game/basket')).earned, 5);
  setHour(18);
});

await step('캐릭터 그림: 관리자만 올리고 회원만 본다', async () => {
  const png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
  await a.post('/admin/character', { mood: 'point', image: png }, 403);
  await admin.post('/admin/character', { mood: '../x', image: png }, 422);
  await admin.post('/admin/character', { mood: 'point', image: 'data:image/png;base64,aGVsbG8=' }, 422);
  await admin.post('/admin/character', { mood: 'point', image: 'data:text/html;base64,aGVsbG8=' }, 422);
  const { characters } = await admin.post('/admin/character', { mood: 'point', image: png });
  assert.ok(characters.point);
  const img = await a.raw('api/index.php?r=/character&m=point');
  assert.equal(img.headers.get('content-type'), 'image/png');
  assert.equal((await new Client().raw('api/index.php?r=/character&m=point')).status, 401);
  assert.equal((await a.raw('api/index.php?r=/character&m=../config')).status, 404);
  assert.ok(!(await admin.post('/admin/character', { mood: 'point' })).characters.point);
  assert.equal((await a.raw('api/index.php?r=/character&m=point')).status, 404);
});

await step('통독방: 관리자가 회원을 넣고 빼도 읽은 기록은 이어진다, 가입 링크용 안내', async () => {
  // 모집 중인 방만 로그인 없이 안내를 볼 수 있다
  const anon = new Client();
  assert.equal((await anon.get('/rooms/public', { id: gid })).room.name, '겨울 통독');
  await anon.get('/rooms/public', { id: 9999 }, 404);
  await c.post('/admin/group/members', { id: gid, add: [cid] }, 403);
  const before = (await admin.get('/admin/group', { id: gid })).members.length;
  const r = await admin.post('/admin/group/members', { id: gid, add: [cid, cid, 99999] });
  assert.deepEqual([r.added, r.skipped], [1, []]);
  assert.equal((await admin.get('/admin/group', { id: gid })).members.length, before + 1);
  assert.equal((await c.get('/game/together')).group.id, gid);
  // 다시 넣어도 두 줄이 되지 않는다
  await admin.post('/admin/group/members', { id: gid, add: [cid] });
  assert.equal((await admin.get('/admin/group', { id: gid })).members.length, before + 1);
  // 읽은 기록은 회원에게 속해서 빼도 남고, 다시 넣으면 이어진다
  const mine = (await c.get('/plans')).enrollments.find((e) => e.group_id === gid);
  const day = await readDay(c, mine.id, 1);
  assert.ok(day.items.length);
  const percent = (await admin.get('/admin/group', { id: gid })).members.find((m) => m.user_id === cid).percent;
  assert.ok(percent > 0);
  await admin.post('/admin/group/members', { id: gid, remove: [cid] });
  assert.equal((await c.get('/game/together')).group, null);
  await admin.post('/admin/group/members', { id: gid, add: [cid] });
  assert.equal((await admin.get('/admin/group', { id: gid })).members.find((m) => m.user_id === cid).percent, percent);
  // 모집을 마감하면 안내는 사라지지만 관리자는 직접 넣을 수 있다
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: false });
  await anon.get('/rooms/public', { id: gid }, 404);
  await admin.post('/admin/group/members', { id: gid, remove: [cid] });
  assert.equal((await admin.post('/admin/group/members', { id: gid, add: [cid] })).added, 1);
  await admin.post('/admin/group/members', { id: gid, remove: [cid] });
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: true });
});

await step('통독방: 최고 관리자가 회원을 다른 방으로 옮겨도 읽은 기록은 이어진다', async () => {
  const plan = (await admin.get('/admin/groups')).plans[0];
  const g2 = (await admin.post('/admin/group', { name: '봄 통독', plan_id: plan.id, start_date: today, weekdays: 127, pace: 'fit' })).id;
  await admin.post('/admin/group/members', { id: gid, add: [cid] });
  const percent = (await admin.get('/admin/group', { id: gid })).members.find((m) => m.user_id === cid).percent;
  await c.post('/admin/group/move', { from: gid, to: g2, users: [cid] }, 403);
  await admin.post('/admin/group/move', { from: gid, to: gid, users: [cid] }, 422);
  await admin.post('/admin/group/move', { from: gid, to: 99999, users: [cid] }, 404);
  const r = await admin.post('/admin/group/move', { from: gid, to: g2, users: [cid, cid, 99999] });
  assert.deepEqual([r.moved, r.skipped], [1, []]);
  assert.ok(!(await admin.get('/admin/group', { id: gid })).members.some((m) => m.user_id === cid));
  assert.equal((await c.get('/game/together')).group.id, g2);
  // 이미 그 방에 없는 사람은 건너뛴다
  assert.equal((await admin.post('/admin/group/move', { from: gid, to: g2, users: [cid] })).moved, 0);
  // 읽은 기록은 회원에게 속해서 이어진다(같은 통독표라 같은 진도)
  assert.equal((await admin.get('/admin/group', { id: g2 })).members.find((m) => m.user_id === cid).percent, percent);
  await admin.post('/admin/group/move', { from: g2, to: gid, users: [cid] });
  await admin.post('/admin/group/members', { id: gid, remove: [cid] });
  await admin.post('/admin/group', { id: g2, action: 'delete' });
});

await step('통독방 노출: 비공개는 회원 목록에 안 보이고 링크로만, 마감은 둘 다 막힌다', async () => {
  const listed = async () => (await c.get('/plans')).groups.some((g) => g.id === gid);
  const anon = new Client();
  assert.equal(await listed(), true);
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: 2 });
  assert.equal(await listed(), false);
  // 방 번호만으로는 이름도 볼 수 없고 들어올 수도 없다
  const { code } = (await admin.get('/admin/group', { id: gid })).group;
  assert.match(code, /^[0-9a-f]{12}$/);
  await anon.get('/rooms/public', { id: gid }, 404);
  await anon.get('/rooms/public', { id: gid, code: 'x' }, 404);
  await anon.get('/rooms/public', { id: gid, 'code[]': code }, 404);
  await c.post('/enroll', { group_id: gid }, 404);
  await c.post('/enroll', { group_id: gid, code: [code] }, 404);
  await c.post('/enroll', { group_id: gid, code: '000000000000' }, 404);
  assert.equal((await anon.get('/rooms/public', { id: gid, code })).room.name, '겨울 통독');
  assert.equal((await admin.get('/admin/groups')).groups.find((g) => g.id === gid).is_open, 2);
  // 가입 링크(코드 포함)를 받은 회원은 비공개 방에도 들어온다. 이미 참여 중이면 코드가 없어도 된다
  const eid = (await c.post('/enroll', { group_id: gid, code })).id;
  assert.equal((await c.post('/enroll', { group_id: gid })).id, eid);
  assert.ok(eid);
  await admin.post('/admin/group/members', { id: gid, remove: [cid] });
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: 0 });
  assert.equal(await listed(), false);
  await anon.get('/rooms/public', { id: gid }, 404);
  await c.post('/enroll', { group_id: gid, code }, 404);
  // 주간 목표를 저장해도 노출 설정은 그대로
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: 2, week_goal: 200 });
  await admin.post('/admin/group', { id: gid, name: '겨울 통독', is_open: 1, week_goal: 200 });
  assert.equal(await listed(), true);
});

await step('쉬는 요일이 다른 방으로 옮기거나 빼도 지난 연속일이 줄지 않는다', async () => {
  const d = new Client();
  const id = (await d.post('/auth/join', { username: 'streaker', name: '연속이', password: 'password-1' })).user.id;
  const plan = (await admin.get('/admin/groups')).plans[0];
  const room = async (name, weekdays) => (await admin.post('/admin/group', { name, plan_id: plan.id, start_date: addDays(today, -30), weekdays, pace: 'fit' })).id;
  // 이틀 전 요일만 쉬는 방: 그날(9일 전도 같은 요일)은 안 읽었다
  const rest = await room('쉬는 날 있는 방', 127 & ~(1 << weekday(addDays(today, -2))));
  const daily = await room('매일 방', 127);
  await d.post('/enroll', { group_id: rest });
  for (let i = 1; i <= 12; i++) if (i !== 2 && i !== 9) sql(`INSERT INTO br_marks (user_id, book, chapter, read_at) VALUES (${id}, 66, ${i}, '${addDays(today, -i)} 08:00:00')`);
  const streak = async () => (await d.get('/game/summary')).streak;
  const seen = async () => { const s = await d.get('/game/streak'); return [s.streak, s.longest, (await d.get('/today')).stats.streak]; };
  assert.equal(await streak(), 10);
  await admin.post('/admin/group/move', { from: rest, to: daily, users: [id] });
  assert.deepEqual(await seen(), [10, 10, 10]);
  assert.equal((await admin.get('/admin/group', { id: daily })).members[0].streak, 10);
  await admin.post('/admin/group/members', { id: daily, remove: [id] });
  assert.equal(await streak(), 10);
  // 옮긴 뒤에 매일 방에서 빠진 날은 끊긴다: 옮긴 날을 6일 전으로 돌리면 이틀 전이 빠진 날이 된다
  await admin.post('/admin/group/members', { id: daily, add: [id] });
  sql(`UPDATE br_settings SET v=REPLACE(v, '${today}', '${addDays(today, -6)}') WHERE k='mask_log_${id}'`);
  assert.equal(await streak(), 1);
  assert.equal((await d.get('/game/streak')).longest, 9);
  // 매일 방에서 끊긴 기록은 쉬는 방으로 옮겨도 되살아나지 않는다
  await admin.post('/admin/group/move', { from: daily, to: rest, users: [id] });
  assert.equal(await streak(), 1);
  await admin.post('/admin/user', { id, action: 'delete' });
  assert.equal(sql(`SELECT COUNT(*) FROM br_settings WHERE k='mask_log_${id}'`).trim(), '0');
  for (const g of [rest, daily]) await admin.post('/admin/group', { id: g, action: 'delete' });
});

await step('방 이름만 고치면 노출 설정은 그대로, 일시정지 중에 다 읽으면 재개할 때 완주, 동시에 참여해도 한 번만', async () => {
  const d = new Client();
  await d.post('/auth/join', { username: 'pauser', name: '쉬는이', password: 'password-1' });
  const plan = (await admin.get('/admin/groups')).plans[0];
  const r = (await admin.post('/admin/group', { name: '새 방', plan_id: plan.id, start_date: today, weekdays: 127, pace: 'fit', is_open: 2 })).id;
  await admin.post('/admin/group', { id: r, name: '고친 방', description: '안내' });
  const { group } = await admin.get('/admin/group', { id: r });
  assert.deepEqual([group.name, group.description, Number(group.is_open)], ['고친 방', '안내', 2]);
  const ids = await Promise.all([1, 2, 3, 4].map(() => d.post('/enroll', { group_id: r, code: group.code })));
  assert.equal(new Set(ids.map((x) => x.id)).size, 1);
  assert.equal((await admin.get('/admin/group', { id: r })).members.length, 1);
  const own = (await d.post('/plans/custom', { name: '짧은', scope: 'books', books: [65], days: 1 })).id;
  const e = (await d.post('/enroll', { plan_id: own })).id;
  await d.post('/enroll/update', { id: e, action: 'pause' });
  await d.post('/read', { book: 65, chapter: 1, on: true });
  await d.post('/enroll/update', { id: e, action: 'resume' });
  assert.equal((await d.get('/plans')).enrollments.find((x) => x.id === e).status, 'done');
  await admin.post('/admin/group', { id: r, action: 'delete' });
});

await step('옮기는 도중 오류가 나면 원래 방에 그대로 남는다', async () => {
  const plan = (await admin.get('/admin/groups')).plans[0];
  const room = async (name) => (await admin.post('/admin/group', { name, plan_id: plan.id, start_date: today, weekdays: 127, pace: 'fit' })).id;
  const [x, y] = [await room('가방'), await room('나방')];
  await admin.post('/admin/group/members', { id: x, add: [cid] });
  sql(`CREATE TRIGGER br_fail BEFORE INSERT ON br_enrollments FOR EACH ROW SIGNAL SQLSTATE '45000'`);
  await admin.post('/admin/group/move', { from: x, to: y, users: [cid] }, 500);
  sql('DROP TRIGGER br_fail');
  assert.ok((await admin.get('/admin/group', { id: x })).members.some((m) => m.user_id === cid));
  for (const g of [x, y]) await admin.post('/admin/group', { id: g, action: 'delete' });
});

await step('통독 길은 밀려 있어도 오늘 일차부터 보인다', async () => {
  const d = new Client();
  await d.post('/auth/join', { username: 'walker', name: '걷는이', password: 'password-1' });
  const plan = (await d.get('/plans')).plans.find((p) => p.slug === 'd90');
  const e = (await d.post('/enroll', { plan_id: plan.id, start_date: addDays(today, -6) })).id;
  const see = async () => { const { path: p } = await d.get('/game/home'); return [p.today, p.days[0].day, p.days.length, p.start?.day, p.late?.day]; };
  assert.deepEqual(await see(), [7, 6, 7, 7, 1]);
  for (const n of [1, 2]) await readDay(d, e, n);
  assert.deepEqual(await see(), [7, 6, 7, 7, 3]);
  await readDay(d, e, 7); // 오늘을 다 읽으면 밀린 날로
  assert.deepEqual(await see(), [7, 6, 7, 3, 3]);
  assert.equal((await d.get('/game/home', { day: 2 })).path.days[0].day, 1); // 이전 길 보기
  sql(`UPDATE br_enrollments SET start_date='${addDays(today, -88)}' WHERE id=${e}`);
  assert.deepEqual((await see()).slice(0, 3), [89, 88, 3]);
  sql(`UPDATE br_enrollments SET start_date='${addDays(today, -200)}' WHERE id=${e}`);
  assert.equal((await see())[0], 90);
  sql(`UPDATE br_enrollments SET start_date='${addDays(today, 5)}' WHERE id=${e}`);
  assert.deepEqual((await see()).slice(0, 2), [1, 1]);
  // 오늘이 쉬는 요일이면 다음 읽는 날
  sql(`UPDATE br_enrollments SET pace='keep', weekdays=${127 & ~(1 << weekday(today))}, start_date='${addDays(today, -6)}' WHERE id=${e}`);
  assert.equal((await see())[0], 7);
});

await step('방을 지울 때 참여자의 통독을 남기거나 함께 정리한다', async () => {
  const d = new Client();
  const id = (await d.post('/auth/join', { username: 'leftover', name: '남은이', password: 'password-1' })).user.id;
  const plan = (await admin.get('/admin/groups')).plans[0];
  const own = (await d.post('/enroll', { plan_id: plan.id })).id;
  const room = async () => {
    const g = (await admin.post('/admin/group', { name: '지울 방', plan_id: plan.id, start_date: today, weekdays: 127, pace: 'fit' })).id;
    await admin.post('/admin/group/members', { id: g, add: [id] });
    return g;
  };
  const mine = async () => (await d.get('/plans')).enrollments.map((e) => [e.id, e.group_id]);
  await d.post('/read', { book: 1, chapter: 1, on: true });
  const g1 = await room();
  await d.post('/admin/group', { id: g1, action: 'delete', members: 'remove' }, 403);
  await admin.post('/admin/group', { id: g1, action: 'delete', members: 'remove' });
  assert.deepEqual(await mine(), [[own, null]]); // 개인 통독은 그대로
  assert.equal((await d.get('/today')).stats.chapters, 1);
  const g2 = await room();
  await admin.post('/admin/group', { id: g2, action: 'delete', members: 'keep' });
  assert.equal((await mine()).length, 2);
  // 완주한 통독은 함께 정리해도 남는다
  const g3 = await room();
  sql(`UPDATE br_enrollments SET status='done', finished_at=NOW() WHERE group_id=${g3}`);
  await admin.post('/admin/group', { id: g3, action: 'delete', members: 'remove' });
  assert.equal((await d.get('/plans')).enrollments.filter((e) => e.status === 'done').length, 1);
});

await step('방의 통독표를 바꾸면 참여자에게도 적용되고 기록·완주는 남는다', async () => {
  const plans = (await admin.get('/admin/plans')).plans;
  const [p1, p2] = ['otnt-1y', 'canon-1y'].map((s) => plans.find((p) => p.slug === s).id);
  const join = async (username) => { const c = new Client(); return [c, (await c.post('/auth/join', { username, name: username, password: 'password-1' })).user.id]; };
  const [x, xid] = await join('planx');
  const [, yid] = await join('plany');
  const [z, zid] = await join('planz');
  const g = (await admin.post('/admin/group', { name: '바꿀 방', plan_id: p1, start_date: today, weekdays: 126, pace: 'fit' })).id;
  await admin.post('/admin/group/members', { id: g, add: [xid, yid, zid] });
  const own = (await x.post('/enroll', { plan_id: p1 })).id; // 같은 통독표의 개인 통독은 바뀌지 않아야 한다
  await x.post('/read', { book: 1, chapter: 1, on: true });
  sql(`UPDATE br_enrollments SET status='archived', finished_at=NOW() WHERE group_id=${g} AND user_id=${yid}`);
  await admin.post('/admin/group/members', { id: g, remove: [zid] });
  const tokens = sql(`SELECT COUNT(*) FROM br_tokens WHERE user_id=${xid} AND active=1`);
  const change = (plan_id, code, who = admin, id = g) => who.post('/admin/group', { id, action: 'plan', plan_id }, code);
  await change(p2, 403, x);
  await change(p1, 422);
  await change(99999, 422);
  await change(p2, 404, admin, 99999);
  assert.equal((await change(p2)).changed, 1);
  const mine = (await x.get('/plans')).enrollments;
  assert.deepEqual([mine.find((e) => e.group_id === g).plan_id, mine.find((e) => e.id === own).plan_id], [p2, p1]);
  assert.equal(mine.find((e) => e.group_id === g).done, 1);
  assert.equal(sql(`SELECT COUNT(*) FROM br_tokens WHERE user_id=${xid} AND active=1`), tokens);
  const d = await admin.get('/admin/group', { id: g });
  assert.deepEqual([d.group.plan_name, d.group.start_date, d.group.weekdays, d.members.length], ['성경 순서 1년 1독', today, 126, 2]);
  assert.ok(d.members.find((m) => m.user_id === yid).finished);
  assert.equal((await x.get('/game/together', { g })).members.length, 2);
  // 나갔던 사람이 돌아오면 새 통독표로
  await z.post('/enroll', { group_id: g });
  assert.equal((await z.get('/plans')).enrollments[0].plan_id, p2);
  await admin.post('/admin/group', { id: g, action: 'delete', members: 'remove' });
});

await step('같은 와이파이(같은 주소)에서 여러 명이 이어서 가입할 수 있다', async () => {
  for (let i = 0; i < 25; i++) await new Client().post('/auth/join', { username: `wifi${i}x`, name: `회원${i}`, password: 'password-1' });
  // 한도(10분에 100명)를 채우면 막힌다
  const ip = sql("SELECT k FROM br_attempts WHERE kind='join' LIMIT 1").trim();
  sql(`INSERT INTO br_attempts (kind, k, at) VALUES ${Array(100).fill(`('join','${ip}',(SELECT x FROM (SELECT MAX(at) AS x FROM br_attempts) y))`).join(',')}`);
  await new Client().post('/auth/join', { username: 'wifi-over', name: '초과', password: 'password-1' }, 429);
  sql("DELETE FROM br_attempts WHERE kind='join'");
});

await step('관리자의 회원 관리: 초기화·역할·정지·승인', async () => {
  for (const x of [{ action: 'reset' }, { action: 'role', role: 'member' }, { action: 'block' }, { action: 'activate' }]) await admin.post('/admin/user', { id: bid, ...x });
  const { password } = await admin.post('/admin/user', { id: bid, action: 'reset' });
  await b.post('/auth/login', { username: 'hajun', password });
});

await step('회원을 지우면 그 회원의 열매는 지우고 받은 선물은 남는다', async () => {
  const before = (await b.get('/game/basket')).received;
  await admin.post('/admin/user', { id: aid, action: 'delete' });
  assert.equal(sql(`SELECT COUNT(*) FROM br_tokens WHERE user_id=${aid}`).trim(), '0');
  assert.equal((await b.get('/game/basket')).received, before);
});

console.log(`\n${passed}개 통과`);
