// API 전체 흐름 시험. 먼저 `npm run stage && bash tests/env.sh start <폴더>` (새 DB)
import assert from 'node:assert/strict';

const BASE = process.env.BR_URL || 'http://127.0.0.1:8090/';

class Client {
  cookie = '';
  async raw(url, opts = {}) {
    const res = await fetch(BASE + url, { redirect: 'manual', ...opts, headers: { ...(this.cookie && { Cookie: this.cookie }), ...opts.headers } });
    const set = res.headers.getSetCookie().filter((c) => c.startsWith('br_sid='));
    if (set.length) this.cookie = set.at(-1).split(';')[0];
    return res;
  }
  async call(method, r, data, headers) {
    const q = new URLSearchParams({ r, ...(method === 'GET' ? data : {}) });
    const res = await this.raw(`api/index.php?${q}`, {
      method,
      headers: headers ?? (method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-BR': '1' }),
      body: method === 'GET' ? undefined : JSON.stringify(data ?? {}),
    });
    const text = await res.text();
    let body;
    try { body = JSON.parse(text); } catch { throw new Error(`${method} ${r} → ${res.status}: ${text.slice(0, 400)}`); }
    return { status: res.status, body };
  }
  async get(r, d, expect = 200) { return this.check('GET', r, d, expect); }
  async post(r, d, expect = 200) { return this.check('POST', r, d, expect); }
  async check(method, r, d, expect) {
    const { status, body } = await this.call(method, r, d);
    assert.equal(status, expect, `${method} ${r} ${JSON.stringify(d)} → ${status} ${JSON.stringify(body).slice(0, 300)}`);
    return body;
  }
}

let passed = 0;
async function step(name, fn) {
  await fn();
  passed++;
  console.log(`ok  ${name}`);
}
const addDays = (s, n) => new Date(Date.parse(`${s}T00:00:00Z`) + n * 86400000).toISOString().slice(0, 10);

const admin = new Client();
const member = new Client();
const guest = new Client();
let today, plans, enr, memberId;

await step('설치: 틀린 키는 거절, 맞는 키로 설치', async () => {
  const form = (key) => new URLSearchParams({ setup_key: key, username: 'admin', name: '관리자', password: 'admin-pass-123' });
  const bad = await (await guest.raw('install/index.php', { method: 'POST', body: form('wrong-key') })).text();
  assert.match(bad, /설치 키가 맞지 않습니다/);
  const ok = await (await guest.raw('install/index.php', { method: 'POST', body: form('local-test-key') })).text();
  assert.match(ok, /설치를 마쳤습니다\. 새로 넣은 통독표 9개/, ok);
  assert.doesNotMatch(ok, /본문 파일이 없습니다/);
  const again = await (await guest.raw('install/index.php', { method: 'POST', body: form('local-test-key') })).text();
  assert.match(again, /새로 넣은 통독표 0개/);
});

await step('로그인 전에는 본문·관리 접근 불가, CSRF 머리글 필수', async () => {
  const me = await guest.get('/auth/me');
  assert.equal(me.user, null);
  today = me.today;
  await guest.get('/bible/chapter', { ver: 'krv', book: 1, ch: 1 }, 401);
  await guest.get('/admin/users', undefined, 401);
  const r = await guest.call('POST', '/auth/login', { username: 'admin', password: 'x' }, { 'Content-Type': 'application/json' });
  assert.equal(r.status, 403);
});

await step('관리자 로그인, 회원 가입', async () => {
  await admin.post('/auth/login', { username: 'ADMIN', password: 'admin-pass-123' });
  await member.post('/auth/join', { username: 'ab', name: 'x', password: 'password-1' }, 422);
  await member.post('/auth/join', { username: 'eunhye', name: '김은혜', password: 'short' }, 422);
  const r = await member.post('/auth/join', { username: 'eunhye', name: '김은혜', password: 'password-1', group_name: '1교구' });
  assert.equal(r.user.role, 'member');
  memberId = r.user.id;
  await member.get('/admin/users', undefined, 403);
  await new Client().post('/auth/join', { username: 'eunhye', name: '다른', password: 'password-1' }, 409);
});

await step('본문 세 역본', async () => {
  assert.equal((await member.get('/bible/books')).books.length, 66);
  for (const ver of ['krv', 'easy', 'niv']) {
    const c = await member.get('/bible/chapter', { ver, book: 19, ch: 23 });
    assert.equal(c.vs.length, 6);
  }
  await member.get('/bible/chapter', { ver: 'xx', book: 1, ch: 1 }, 404);
  await member.get('/bible/chapter', { ver: 'krv', book: 1, ch: 51 }, 404);
  const first = await member.raw('api/index.php?r=/bible/chapter&ver=krv&book=1&ch=1');
  const cached = await member.raw('api/index.php?r=/bible/chapter&ver=krv&book=1&ch=1', { headers: { 'If-None-Match': first.headers.get('etag') } });
  assert.equal(cached.status, 304);
});

await step('통독표 9종: 일정이 빠짐없이 성경을 덮는다', async () => {
  plans = Object.fromEntries((await member.get('/plans')).plans.map((p) => [p.slug, p]));
  assert.equal(Object.keys(plans).length, 9);
  const expect = { 'canon-1y': [1189, 1189], 'canon-2y': [1189, 1189], d90: [1189, 1189], chronological: [1189, 1189], 'otnt-1y': [1189, 1189], 'nt-90': [260, 260], 'nt-260': [260, 260] };
  for (const [slug, p] of Object.entries(plans)) {
    const { schedule } = await member.get('/plans/show', { id: p.id });
    assert.equal(schedule.length, p.days, slug);
    const all = schedule.flat();
    const uniq = new Set(all.map(([b, c]) => `${b}-${c}`)).size;
    if (expect[slug]) assert.deepEqual([all.length, uniq], expect[slug], slug);
    if (slug === 'mccheyne') { assert.ok(schedule.every((d) => d.length >= 4)); assert.equal(uniq, 1189); }
    if (slug === 'horner') assert.ok(schedule.every((d) => d.length === 10));
    if (slug !== 'horner') assert.ok(schedule.every((d) => d.length > 0), `${slug}: 빈 날`);
  }
});

await step('통독 시작·읽음 체크·취소', async () => {
  enr = (await member.post('/enroll', { plan_id: plans.mccheyne.id, start_date: addDays(today, -2) })).id;
  await member.post('/enroll', { plan_id: plans.mccheyne.id }, 409);
  let t = await member.get('/today');
  let e = t.enrollments[0];
  assert.equal(e.today_day, 3);
  assert.equal(e.behind, 2);
  assert.equal(e.first_open, 1);
  assert.equal(e.items.length, 4);
  const it = e.items[0];
  const body = { enrollment_id: enr, day_no: 3, book: it.book, chapter: it.chapter, version: 'niv', on: true };
  let r = await member.post('/read', body);
  assert.equal(r.items[0].done, true);
  assert.equal(r.enrollment.done, 1);
  await member.post('/read', body); // 두 번 눌러도 하나
  r = await member.post('/read', { ...body, on: false });
  assert.equal(r.enrollment.done, 0);
  await member.post('/read', { ...body, chapter: 40 }, 422);
  await member.post('/read', body);
  // 자유 읽기
  await member.post('/read', { enrollment_id: 0, book: 43, chapter: 3, version: 'krv', on: true });
  assert.equal((await member.get('/read/state', { book: 43, ch: 3 })).done, true);
  const p = await member.get('/progress');
  assert.equal(p.stats.chapters, 2);
  assert.equal(p.stats.streak, 1);
  assert.equal(p.calendar[today], 2);
});

await step('밀린 일정 다시 짜기·일시정지·다시 시작', async () => {
  await member.post('/enroll/update', { id: enr, action: 'reschedule' });
  let e = (await member.get('/today')).enrollments[0];
  assert.equal(e.today_day, 1);
  assert.equal(e.behind, 0);
  await member.post('/enroll/update', { id: enr, action: 'pause' });
  await member.post('/enroll/update', { id: enr, action: 'pause' }, 422);
  await member.post('/enroll/update', { id: enr, action: 'resume' });
  e = (await member.get('/today')).enrollments[0];
  assert.equal(e.status, 'active');
  assert.equal(e.today_day, 1);
});

await step('다른 회원의 통독은 건드릴 수 없다', async () => {
  await admin.get('/day', { e: enr, d: 1 }, 404);
  await admin.post('/enroll/update', { id: enr, action: 'remove' }, 404);
  await admin.post('/read', { enrollment_id: enr, day_no: 1, book: 1, chapter: 1 }, 404);
});

await step('직접 만든 통독표: 완주하면 완료, 취소하면 다시 진행', async () => {
  await member.post('/plans/custom', { scope: 'books', books: [64, 65], days: 5 }, 422);
  const { id } = await member.post('/plans/custom', { name: '짧은 서신', scope: 'books', books: [64, 65], days: 2 });
  await admin.get('/plans/show', { id });
  const other = new Client();
  await other.post('/auth/join', { username: 'other1', name: '다른이', password: 'password-1' });
  await other.get('/plans/show', { id }, 404);
  await other.post('/enroll', { plan_id: id }, 404);
  const e = (await member.post('/enroll', { plan_id: id })).id;
  await member.post('/read', { enrollment_id: e, day_no: 1, book: 64, chapter: 1, on: true });
  let r = await member.post('/read', { enrollment_id: e, day_no: 2, book: 65, chapter: 1, on: true });
  assert.equal(r.enrollment.status, 'done');
  assert.equal(r.enrollment.percent, 100);
  r = await member.post('/read', { enrollment_id: e, day_no: 2, book: 65, chapter: 1, on: false });
  assert.equal(r.enrollment.status, 'active');
  await member.post('/plans/delete', { id });
  assert.ok(!(await member.get('/plans')).plans.some((p) => p.id === id));
});

await step('공동 통독: 만들기·참여·현황, 일정 변경 불가', async () => {
  const g = (await admin.post('/admin/group', { name: '신년 통독', plan_id: plans['nt-260'].id, start_date: addDays(today, -1) })).id;
  const list = (await member.get('/plans')).groups;
  assert.equal(list[0].enrollment_id, null);
  const e = (await member.post('/enroll', { group_id: g })).id;
  assert.equal((await member.post('/enroll', { group_id: g })).id, e);
  await member.post('/enroll/update', { id: e, action: 'reschedule' }, 422);
  await member.post('/enroll/update', { id: e, action: 'pause' }, 422);
  await member.post('/read', { enrollment_id: e, day_no: 1, book: 40, chapter: 1, on: true });
  await member.post('/enroll/update', { id: e, action: 'remove' });
  assert.equal((await member.post('/enroll', { group_id: g })).id, e);
  const d = await admin.get('/admin/group', { id: g });
  assert.equal(d.members.length, 1);
  assert.equal(d.members[0].done, 1);
  assert.equal(d.members[0].idle_days, 0);
  assert.equal(d.today_day, 2);
  await admin.post('/admin/group', { id: g, action: 'delete' });
  assert.equal((await member.get('/day', { e, d: 1 })).enrollment.group_id, null);
});

await step('CSV 올리기: 검사와 저장', async () => {
  await admin.post('/admin/plan/upload', { name: '나쁜', csv: '1,1,창세기,99' }, 422);
  await admin.post('/admin/plan/upload', { name: '겹침', csv: '1,1,창,1\n1,2,창,1' }, 422);
  const r = await admin.post('/admin/plan/upload', { name: '교회 통독표', csv: '﻿day,seq,book,chapter,v_from,v_to,label\n1,1,창세기,1,,,\n2,1,마,5,1,12,\n' });
  assert.equal(r.days, 2);
  const s = await member.get('/plans/show', { id: r.id });
  assert.deepEqual(s.schedule[1][0].slice(0, 4), [40, 5, 1, 12]);
  await admin.post('/admin/plan', { id: r.id, is_public: false });
  assert.ok(!(await member.get('/plans')).plans.some((p) => p.id === r.id));
  assert.ok((await admin.get('/admin/plans')).plans.some((p) => p.id === r.id));
});

await step('관리자: 현황·설정·승인 가입', async () => {
  const s = await admin.get('/admin/stats');
  assert.equal(s.members, 3);
  assert.equal(s.today_readers, 1);
  await admin.post('/admin/settings', { site_name: '우리 통독', join_mode: 'approve', notice: '공지' });
  const w = new Client();
  assert.equal((await w.post('/auth/join', { username: 'waiting', name: '대기', password: 'password-1' })).pending, true);
  await w.post('/auth/login', { username: 'waiting', password: 'password-1' }, 403);
  const u = (await admin.get('/admin/users')).users.find((x) => x.username === 'waiting');
  await admin.post('/admin/user', { id: u.id, action: 'activate' });
  await w.post('/auth/login', { username: 'waiting', password: 'password-1' });
  await admin.post('/admin/settings', { site_name: '우리 통독', join_mode: 'closed', notice: '' });
  await new Client().post('/auth/join', { username: 'nobody1', name: 'n', password: 'password-1' }, 403);
});

await step('비밀번호 초기화·정지는 기존 로그인을 끊는다, 자기 계정 보호', async () => {
  const { password } = await admin.post('/admin/user', { id: memberId, action: 'reset' });
  await member.get('/today', undefined, 401);
  await member.post('/auth/login', { username: 'eunhye', password, remember: true });
  const second = new Client();
  await second.post('/auth/login', { username: 'eunhye', password });
  await member.post('/auth/password', { current: password, password: 'new-password-9' });
  await member.get('/today');
  await second.get('/today', undefined, 401);
  await member.post('/me/save', { prefs: { compare: 'niv', font: 99 } });
  assert.deepEqual((await member.get('/auth/me')).user.prefs, { compare: 'niv', font: 24 });
  await admin.post('/admin/user', { id: memberId, action: 'block' });
  await member.get('/today', undefined, 401);
  const meId = (await admin.get('/auth/me')).user.id;
  for (const action of ['block', 'delete', 'reset', 'role']) await admin.post('/admin/user', { id: meId, action, role: 'member' }, 422);
  await admin.post('/admin/user', { id: memberId, action: 'delete' });
});

await step('로그인 5번 실패하면 잠금, 로그아웃', async () => {
  const c = new Client();
  for (let i = 0; i < 5; i++) await c.post('/auth/login', { username: 'admin', password: 'no' }, 401);
  await c.post('/auth/login', { username: 'admin', password: 'admin-pass-123' }, 429);
  await admin.post('/auth/logout');
  await admin.get('/today', undefined, 401);
});

console.log(`\n${passed}개 통과`);
