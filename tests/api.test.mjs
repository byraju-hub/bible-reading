// API 전체 흐름 시험. 먼저 `npm run stage && bash tests/env.sh start <폴더>` (새 DB)
import assert from 'node:assert/strict';
import { addDays, nthReadingDate, countReadingDays, isReadingDate, weekday } from '../src/lib/dates.js';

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

await step('본문 다섯 역본, 개역개정이 기본', async () => {
  const { bible } = await member.get('/auth/me');
  assert.equal(bible.base, 'krv');
  assert.deepEqual(bible.versions.map((v) => v.code), ['krv', 'easy', 'niv', 'kor61', 'web']);
  assert.equal((await member.get('/bible/books')).books.length, 66);
  for (const ver of ['krv', 'easy', 'niv', 'kor61', 'web']) {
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
  // 회원에게는 인원과 평균만
  const adminE = (await admin.post('/enroll', { group_id: g })).id;
  const d0 = await admin.get('/admin/group', { id: g });
  const avg = Math.round((d0.members.reduce((n, m) => n + m.percent, 0) / 2) * 10) / 10;
  assert.ok(avg > 0);
  const card = (await member.get('/plans')).groups[0];
  assert.deepEqual([card.members, card.average], [2, avg]);
  const mine = (await member.get('/today')).enrollments.find((x) => x.id === e);
  assert.deepEqual(mine.group, { members: 2, average: avg });
  assert.deepEqual((await member.get('/plans')).enrollments.find((x) => x.id === e).group, mine.group);
  assert.ok((await member.get('/today')).enrollments.filter((x) => !x.group_id).every((x) => !x.group));
  // 참여하지 않은 회원도 인원·평균만 본다(이름은 내려가지 않음)
  const text = JSON.stringify(await admin.get('/plans'));
  assert.ok(!text.includes('김은혜') && !text.includes('eunhye'));
  await admin.post('/enroll/update', { id: adminE, action: 'remove' });
  const d = await admin.get('/admin/group', { id: g });
  assert.equal(d.members.length, 1);
  assert.equal(d.members[0].done, 3); // 마태 1장 + 앞서 읽은 요한복음 3장, 요한삼서(다른 읽기의 표시도 반영)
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
  // 번역은 고른 순서대로 1~3개. 모르는 코드·중복은 빼고, 빈 목록이나 4개는 받지 않는다
  await member.post('/me/save', { prefs: { versions: ['niv', 'krv', 'niv', 'zzz', 'easy'] } });
  for (const versions of [[], ['zzz'], ['krv', 'easy', 'niv', 'web']]) await member.post('/me/save', { prefs: { versions } });
  assert.deepEqual((await member.get('/auth/me')).user.prefs.versions, ['niv', 'krv', 'easy']);
  await admin.post('/admin/user', { id: memberId, action: 'block' });
  await member.get('/today', undefined, 401);
  const meId = (await admin.get('/auth/me')).user.id;
  for (const action of ['block', 'delete', 'reset', 'role']) await admin.post('/admin/user', { id: meId, action, role: 'member' }, 422);
  await admin.post('/admin/user', { id: memberId, action: 'delete' });
});

const reader = new Client();
const key = ([b, c]) => `${b}-${c}`;

await step('읽는 요일: 기간 그대로면 분량을 다시 나누고, 날짜와 일차가 맞는다', async () => {
  await admin.post('/admin/settings', { site_name: '우리 통독', join_mode: 'open', notice: '' });
  await reader.post('/auth/join', { username: 'reader1', name: '독자', password: 'password-1' });
  const p = Object.fromEntries((await reader.get('/plans')).plans.map((x) => [x.slug, x]));
  await reader.post('/enroll', { plan_id: p['canon-1y'].id, weekdays: 0 }, 422);
  await reader.post('/enroll', { plan_id: p['canon-1y'].id, weekdays: 126, pace: 'xx' }, 422);
  const start = addDays(today, -20);
  const id = (await reader.post('/enroll', { plan_id: p['canon-1y'].id, start_date: start, weekdays: 126, pace: 'fit' })).id;
  const { schedule, enrollment: e } = await reader.get('/plans/show', { e: id });
  assert.equal(e.days, countReadingDays(start, 365, 126));
  assert.ok(e.days >= 312 && e.days <= 314, `${e.days}`);
  assert.equal(schedule.length, e.days);
  assert.equal(schedule.flat().length, 1189);
  assert.equal(new Set(schedule.flat().map(key)).size, 1189);
  assert.ok(schedule.every((d) => d.length > 0));
  assert.equal(e.today_day, countReadingDays(start, 21, 126));
  assert.ok(nthReadingDate(e.first_date, 126, e.days) <= addDays(start, 364));
  // 서버의 날짜→일차와 화면의 일차→날짜가 같다
  for (const n of [1, 2, 6, 7, 8, 15, e.today_day]) {
    const t = await reader.get('/today', { date: nthReadingDate(e.first_date, 126, n) });
    assert.equal(t.enrollments[0].show_day, n, `n=${n}`);
    assert.equal(t.enrollments[0].date_state, 'read');
  }
  let sunday = start;
  while (weekday(sunday) !== 0) sunday = addDays(sunday, 1);
  const rest = (await reader.get('/today', { date: sunday })).enrollments[0];
  assert.ok(['rest', 'before'].includes(rest.date_state));
  assert.equal(rest.items.length, 0);
  assert.equal((await reader.get('/today', { date: addDays(start, -3) })).enrollments[0].date_state, 'before');
  assert.equal((await reader.get('/today', { date: addDays(start, 500) })).enrollments[0].date_state, 'after');
  await reader.get('/today', { date: '2026-13-01' }, 422);
  await reader.post('/enroll/update', { id, action: 'remove' });
});

await step('맥체인도 6일 일정에 모두 담기고 같은 날 같은 장은 한 번', async () => {
  const p = (await reader.get('/plans')).plans;
  for (const slug of ['mccheyne', 'horner', 'nt-260', 'chronological']) {
    const plan = p.find((x) => x.slug === slug);
    const base = (await reader.get('/plans/show', { id: plan.id })).schedule.flat();
    const id = (await reader.post('/enroll', { plan_id: plan.id, weekdays: 62 })).id;
    const { schedule } = await reader.get('/plans/show', { e: id });
    assert.ok(schedule.length < plan.days, slug);
    for (const d of schedule) assert.equal(new Set(d.map(key)).size, d.length, slug);
    assert.deepEqual(new Set(schedule.flat().map(key)), new Set(base.map(key)), slug);
    await reader.post('/enroll/update', { id, action: 'remove' });
  }
});

await step('요일을 중간에 바꿔도 읽은 장이 남는다 (두 방식)', async () => {
  const p = (await reader.get('/plans')).plans.find((x) => x.slug === 'canon-1y');
  const start = addDays(today, -10);
  const id = (await reader.post('/enroll', { plan_id: p.id, start_date: start })).id;
  const before = (await reader.get('/plans/show', { e: id })).schedule;
  const read = [];
  for (const d of [1, 2, 3]) {
    for (const [b, c] of before[d - 1]) {
      await reader.post('/read', { enrollment_id: id, day_no: d, book: b, chapter: c, on: true });
      read.push(`${b}-${c}`);
    }
  }
  const done = (schedule) => schedule.flat().filter((x) => x[4]).map(key).sort();
  await reader.post('/enroll/update', { id, action: 'weekdays', weekdays: 126, pace: 'fit' });
  let r = await reader.get('/plans/show', { e: id });
  assert.deepEqual(done(r.schedule), [...read].sort());
  assert.equal(r.enrollment.weekdays, 126);
  const position = r.enrollment.today_day;
  await reader.post('/enroll/update', { id, action: 'weekdays', weekdays: 62, pace: 'keep' });
  r = await reader.get('/plans/show', { e: id });
  assert.deepEqual(done(r.schedule), [...read].sort());
  assert.equal(r.schedule.length, 365);
  // 하루 분량 그대로: 바꾸기 직전의 일차가 이어진다
  assert.equal(r.enrollment.today_day, isReadingDate(today, 62) ? position : position - 1);
  await reader.post('/enroll/update', { id, action: 'weekdays', weekdays: 127, pace: 'fit' });
  assert.deepEqual(done((await reader.get('/plans/show', { e: id })).schedule), [...read].sort());
  // 일정 다시 짜기: 못 끝낸 첫 날이 오늘(쉬는 날이면 다음 읽는 날)
  for (const mask of [126, 1 << ((weekday(today) + 1) % 7), 1 << weekday(today)]) {
    await reader.post('/enroll/update', { id, action: 'weekdays', weekdays: mask, pace: 'keep' });
    await reader.post('/enroll/update', { id, action: 'reschedule' });
    const e = (await reader.get('/today')).enrollments[0];
    assert.equal(e.today_day, isReadingDate(today, mask) ? e.first_open : e.first_open - 1, `mask=${mask}`);
    assert.equal(e.behind, 0, `mask=${mask}`);
    await reader.post('/enroll/update', { id, action: 'pause' });
    await reader.post('/enroll/update', { id, action: 'resume' });
    assert.equal((await reader.get('/today')).enrollments[0].today_day, e.today_day);
  }
  await reader.post('/enroll/update', { id, action: 'remove' });
});

await step('공동 통독의 요일은 참여자에게 이어지고 바꿀 수 없다', async () => {
  const p = (await reader.get('/plans')).plans.find((x) => x.slug === 'nt-260');
  const g = (await admin.post('/admin/group', { name: '주일 쉼', plan_id: p.id, start_date: today, weekdays: 126, pace: 'keep' })).id;
  const id = (await reader.post('/enroll', { group_id: g })).id;
  const e = (await reader.get('/plans/show', { e: id })).enrollment;
  assert.deepEqual([e.weekdays, e.pace, e.days], [126, 'keep', 260]);
  await reader.post('/enroll/update', { id, action: 'weekdays', weekdays: 127 }, 422);
  assert.equal((await admin.get('/admin/group', { id: g })).days, 260);
  await admin.post('/admin/group', { id: g, action: 'delete' });
});

await step('형광펜: 칠하기·바꾸기·지우기, 회원별', async () => {
  let r = await reader.post('/highlight', { book: 19, chapter: 23, verses: [1, 4, 4], color: 2 });
  assert.deepEqual(r.highlights, [[1, 2], [4, 2]]);
  r = await reader.post('/highlight', { book: 19, chapter: 23, verses: [4], color: 5 });
  assert.deepEqual(r.highlights, [[1, 2], [4, 5]]);
  r = await reader.post('/highlight', { book: 19, chapter: 23, verses: [1], color: 0 });
  assert.deepEqual(r.highlights, [[4, 5]]);
  assert.deepEqual((await admin.get('/highlights', { book: 19, ch: 23 })).highlights, []);
  await reader.post('/highlight', { book: 19, chapter: 23, verses: [1], color: 6 }, 422);
  await reader.post('/highlight', { book: 19, chapter: 23, verses: [], color: 1 }, 422);
  await reader.post('/highlight', { book: 19, chapter: 151, verses: [1], color: 1 }, 422);
  await guest.get('/highlights', { book: 19, ch: 23 }, 401);
});

await step('읽음 표시는 회원마다 하나: 어디서 바꿔도 같다', async () => {
  const c = new Client();
  await c.post('/auth/join', { username: 'onebible', name: '한권', password: 'password-1' });
  const p = Object.fromEntries((await c.get('/plans')).plans.map((x) => [x.slug, x]));
  const a = (await c.post('/enroll', { plan_id: p['canon-1y'].id })).id;
  const day = (await c.get('/day', { e: a, d: 1 })).items.slice(0, 3);
  for (const i of day) await c.post('/read', { enrollment_id: a, day_no: 1, book: i.book, chapter: i.chapter, on: true });
  const state = async (ch) => (await c.get('/read/state', { book: 1, ch })).done;
  const todayDone = async () => (await c.get('/today')).enrollments.find((e) => e.id === a).items.slice(0, 3).map((i) => i.done);
  // 1장을 통독 화면에서 해제해도 2장은 어디서나 읽음
  await c.post('/read', { enrollment_id: a, day_no: 1, book: 1, chapter: 1, on: false });
  assert.deepEqual([await state(1), await state(2), await state(3)], [false, true, true]);
  assert.deepEqual(await todayDone(), [false, true, true]);
  // 통독 밖에서 바꿔도 오늘 화면에 반영
  await c.post('/read', { book: 1, chapter: 2, on: false });
  await c.post('/read', { book: 1, chapter: 1, on: true });
  assert.deepEqual(await todayDone(), [true, false, true]);
  // 다른 통독표에도 같은 표시
  const b = (await c.post('/enroll', { plan_id: p.mccheyne.id })).id;
  assert.equal((await c.get('/day', { e: b, d: 1 })).items[0].done, true);
  assert.equal((await c.get('/progress')).stats.chapters, 2);
});

await step('두 번 읽는 통독표와 절 범위 읽기', async () => {
  const c = new Client();
  await c.post('/auth/join', { username: 'twice1', name: '두번', password: 'password-1' });
  const plan = (await c.get('/plans')).plans.find((x) => x.slug === 'mccheyne');
  const e = (await c.post('/enroll', { plan_id: plan.id })).id;
  const { schedule } = await c.get('/plans/show', { e });
  const find = (b, ch) => schedule.flatMap((d, i) => d.filter((x) => x[0] === b && x[1] === ch).map((x) => ({ d: i + 1, vf: x[2] })));
  // 마태복음 1장은 두 번: 첫 번째를 읽어도 두 번째는 남는다
  const matt = find(40, 1);
  assert.equal(matt.length, 2);
  await c.post('/read', { enrollment_id: e, day_no: matt[0].d, book: 40, chapter: 1, on: true });
  const day = async (d, b, ch) => (await c.get('/day', { e, d })).items.find((i) => i.book === b && i.chapter === ch);
  assert.equal((await day(matt[1].d, 40, 1)).done, false);
  assert.equal((await day(matt[1].d, 40, 1)).round, 2);
  // 누가복음 1장은 반씩: 앞 절반만 읽으면 장은 아직, 둘 다 읽으면 읽음
  const luke = find(42, 1).slice(0, 2);
  assert.ok(luke[0].vf === 1 && luke[1].vf > 1, JSON.stringify(luke));
  const toggle = (i, on) => c.post('/read', { enrollment_id: e, day_no: luke[i].d, book: 42, chapter: 1, on });
  await toggle(0, true);
  assert.equal((await c.get('/read/state', { book: 42, ch: 1 })).done, false);
  assert.equal((await day(luke[1].d, 42, 1)).done, false);
  await toggle(1, true);
  assert.equal((await c.get('/read/state', { book: 42, ch: 1 })).done, true);
  await toggle(0, false);
  assert.equal((await day(luke[0].d, 42, 1)).done, false);
  assert.equal((await day(luke[1].d, 42, 1)).done, true);
  // 장 전체를 따로 읽으면 두 절반 모두 읽음, 절반만 해제하면 나머지는 남는다
  await c.post('/read', { book: 42, chapter: 1, on: false });
  await c.post('/read', { book: 42, chapter: 1, on: true });
  await toggle(1, false);
  assert.equal((await day(luke[0].d, 42, 1)).done, true);
  assert.equal((await day(luke[1].d, 42, 1)).done, false);
});

await step('처음부터 다시 읽기: 기간을 기록하고 쌓인다', async () => {
  const c = new Client();
  const uidc = (await c.post('/auth/join', { username: 'cycle1', name: '회독', password: 'password-1' })).user.id;
  await c.post('/cycle/restart', { chapters: 0 }, 422);
  const p = (await c.get('/plans')).plans;
  const { id: custom } = await c.post('/plans/custom', { scope: 'books', books: [64, 65], days: 2 });
  const g = (await admin.post('/admin/group', { name: '짧은 공동', plan_id: p.find((x) => x.slug === 'nt-260').id, start_date: today })).id;
  const ge = (await c.post('/enroll', { group_id: g })).id;
  const ce = (await c.post('/enroll', { plan_id: custom })).id;
  await c.post('/read', { enrollment_id: ce, day_no: 1, book: 64, chapter: 1, on: true });
  await c.post('/read', { enrollment_id: ce, day_no: 2, book: 65, chapter: 1, on: true });
  let r = await c.get('/progress');
  assert.deepEqual(r.current, { from: today, to: today, chapters: 2 });
  await c.post('/cycle/restart', { chapters: 1 }, 409);
  const first = (await c.post('/cycle/restart', { chapters: 2 })).cycles;
  assert.equal(first.length, 1);
  assert.deepEqual([first[0].from, first[0].to, first[0].chapters, first[0].nth, first[0].plans], [today, today, 2, 0, '내 통독표']);
  await c.post('/cycle/restart', { chapters: 2 }, 422);
  r = await c.get('/progress');
  assert.equal(r.stats.chapters, 0);
  assert.equal(r.current, null);
  assert.equal(r.calendar[today], 2, '달력은 지난 기록도 보여 준다');
  assert.equal(r.stats.days, 1);
  // 완주한 통독은 보관, 진행 중인 공동 통독은 남는다
  assert.deepEqual(r.enrollments.map((e) => e.id), [ge]);
  await c.get('/day', { e: ce, d: 1 }, 404);
  assert.equal((await c.get('/read/state', { book: 64, ch: 1 })).done, false);
  // 같은 장을 다시 읽을 수 있고 기록이 쌓인다
  await c.post('/read', { book: 64, chapter: 1, on: true });
  const second = (await c.post('/cycle/restart', { chapters: 1 })).cycles;
  assert.equal(second.length, 2);
  assert.equal((await admin.get('/admin/user', { id: uidc })).cycles.length, 2);
  await admin.post('/admin/group', { id: g, action: 'delete' });
});

await step('완독하면 1독, 2독으로 센다', async () => {
  const c = new Client();
  await c.post('/auth/join', { username: 'whole1', name: '완독', password: 'password-1' });
  const readAll = async () => {
    const { id } = await c.post('/plans/custom', { name: '요삼', scope: 'books', books: [64], days: 1 });
    const e = (await c.post('/enroll', { plan_id: id })).id;
    await c.post('/read', { enrollment_id: e, day_no: 1, book: 64, chapter: 1, on: true });
  };
  // 1189장 모두: 시험에서는 요청 수를 줄이려고 병렬로
  const books = (await c.get('/bible/books')).books;
  const all = books.flatMap((b) => Array.from({ length: b.chapters }, (_, i) => [b.id, i + 1]));
  const markAll = async () => {
    for (let i = 0; i < all.length; i += 1) await c.post('/read', { book: all[i][0], chapter: all[i][1], on: true });
  };
  await markAll();
  let r = await c.get('/progress');
  assert.deepEqual([r.current.chapters, r.stats.completions], [1189, 1]);
  let cycles = (await c.post('/cycle/restart', { chapters: 1189 })).cycles;
  assert.equal(cycles[0].nth, 1);
  await readAll();
  r = await c.get('/progress');
  assert.deepEqual([r.current.chapters, r.stats.completions, r.cycles.length], [1, 1, 1]);
});

await step('묵상 메모: 여러 절, 500자, 본인만', async () => {
  const write = (body, extra = {}) => ({ book: 19, chapter: 23, verses: [3, 1, 2, 2], body, ...extra });
  await reader.post('/note', write('   '), 422);
  await reader.post('/note', write('가'.repeat(501)), 422);
  await reader.post('/note', write('내용', { verses: [] }), 422);
  await reader.post('/note', write('내용', { chapter: 151 }), 422);
  let r = await reader.post('/note', write('가'.repeat(499) + '🙏'));
  assert.equal(r.notes.length, 1);
  assert.deepEqual(r.notes[0].verses, [1, 2, 3]);
  assert.equal([...r.notes[0].body].length, 500);
  const id = r.notes[0].id;
  r = await reader.post('/note', { id, body: '첫 줄\r\n둘째 줄 <b>태그</b>' });
  assert.equal(r.notes[0].body, '첫 줄\n둘째 줄 <b>태그</b>');
  r = await reader.post('/note', write('두 번째', { verses: [6] }));
  assert.equal(r.notes.length, 2);
  const all = await reader.get('/notes/all');
  assert.deepEqual([all.total, all.more, all.notes.length], [2, false, 2]);
  assert.deepEqual((await admin.get('/notes', { book: 19, ch: 23 })).notes, []);
  await admin.post('/note', { id, body: '남의 것' }, 404);
  await admin.post('/note/delete', { id }, 404);
  await guest.get('/notes/all', undefined, 401);
  r = await reader.post('/note/delete', { id });
  assert.equal(r.notes.length, 1);
});

await step('로그인 5번 실패하면 잠금, 로그아웃', async () => {
  const c = new Client();
  for (let i = 0; i < 5; i++) await c.post('/auth/login', { username: 'admin', password: 'no' }, 401);
  await c.post('/auth/login', { username: 'admin', password: 'admin-pass-123' }, 429);
  await admin.post('/auth/logout');
  await admin.get('/today', undefined, 401);
});

console.log(`\n${passed}개 통과`);
