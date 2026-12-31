import { get, post, setUnauthorized } from './api.js';
import { resumeInvite } from './router.svelte.js';
import { disablePush, restorePush } from './push.js';

const ME_KEY = 'br-me';
const PREF_DEFAULT = { font: 17, theme: 'system', mode: 'character', celebrate: true, sound: true, public: true };
const BIBLE_DEFAULT = { base: 'kor61', versions: [] };

export const app = $state({
  ready: false,
  error: '',
  user: null,
  site: { site_name: '성경통독', join_mode: 'open', notice: '' },
  today: '',
  books: [],
  bible: BIBLE_DEFAULT,
  characters: {}, // 서버에 올린 캐릭터 그림 [표정 → 바뀐 시각]
  game: { streak: 0, tokens: 0 },
  toast: '',
  fresh: 0, // 날짜가 바뀌거나 오래 있다 돌아오면 늘어난다: 보기 화면을 새로 읽는다
});

export const MAX_VERSIONS = 3;
export const versionOf = (code) => app.bible.versions.find((v) => v.code === code);

/** 고른 순서대로 1~3개. 첫 번째가 본문이고 나머지는 대조 */
function chosenVersions(p) {
  const have = app.bible.versions.map((v) => v.code);
  const list = Array.isArray(p.versions)
    ? p.versions.filter((c, i, all) => have.includes(c) && all.indexOf(c) === i).slice(0, MAX_VERSIONS)
    : [];
  if (list.length) return list;
  // 고른 적이 없으면 예전 설정(대조 하나)을 이어받고, 그것도 없으면 쉬운성경 → WEB → 첫 번째와 대조
  const base = app.bible.base;
  if (p.compare === 'none') return [base];
  const others = have.filter((c) => c !== base);
  const second = others.includes(p.compare) ? p.compare : ['easy', 'web'].find((c) => others.includes(c)) ?? others[0];
  return second ? [base, second] : [base];
}

export function prefs() {
  const p = { ...PREF_DEFAULT, ...(app.user?.prefs ?? {}) };
  p.versions = chosenVersions(p);
  return p;
}

export const isCharacter = () => !!app.user && prefs().mode === 'character';

export function applyLook() {
  const p = prefs();
  const root = document.documentElement;
  const character = isCharacter();
  if (character) {
    root.dataset.mode = 'character';
    root.dataset.theme = 'light'; // 캐릭터 버전은 밝은 화면
    loadGameFont();
  } else {
    delete root.dataset.mode;
    if (p.theme === 'system') delete root.dataset.theme;
    else root.dataset.theme = p.theme;
  }
  root.style.setProperty('--verse-size', `${p.font}px`);
  syncChrome(character, root.dataset.theme);
}

/**
 * 상태 표시줄·시작 화면 색을 지금 배경색에 맞춘다. 색이 조금만 달라도 홈 화면 앱 위쪽이 흐려 보인다.
 * 다음에 열 때는 인터넷 응답을 기다리기 전에 같은 색으로 시작하도록 index.html 이 이 값을 읽는다.
 */
function syncChrome(character, theme) {
  const paper = getComputedStyle(document.documentElement).getPropertyValue('--paper').trim();
  if (!paper) return;
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', paper);
  try { localStorage.setItem('br-look', JSON.stringify({ m: character ? 1 : 0, t: theme ?? '', c: paper })); } catch { /* 저장할 수 없어도 괜찮다 */ }
}
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
  const root = document.documentElement;
  syncChrome(root.dataset.mode === 'character', root.dataset.theme);
});

function loadGameFont() {
  if (document.getElementById('game-font')) return;
  const link = document.createElement('link');
  link.id = 'game-font';
  link.rel = 'stylesheet';
  link.href = 'https://fonts.googleapis.com/css2?family=Jua&display=swap';
  document.head.append(link);
}

/** 머리의 연속일·열매 수를 새로 읽는다 */
export async function refreshGame() {
  if (!isCharacter()) return;
  try { app.game = await get('/game/summary'); } catch { /* 다음에 다시 */ }
}

let toastTimer;
export function toast(message) {
  app.toast = message;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => (app.toast = ''), 3200);
}

function remember(me) {
  try {
    if (me?.user) localStorage.setItem(ME_KEY, JSON.stringify(me));
    else localStorage.removeItem(ME_KEY);
  } catch { /* 저장 공간을 못 쓰는 환경 */ }
}

export async function setUser(user) {
  app.user = user;
  remember(user ? { user, site: app.site, bible: app.bible, characters: app.characters, today: app.today } : null);
  applyLook();
  if (user && !app.books.length) app.books = (await get('/bible/books')).books;
}

export async function boot() {
  app.error = '';
  try {
    let me;
    try {
      me = await get('/auth/me');
      remember(me);
    } catch (e) {
      // 오프라인이면 마지막 로그인 정보로 읽기를 이어 간다
      me = e.code === 'offline' ? JSON.parse(localStorage.getItem(ME_KEY) || 'null') : null;
      if (!me) throw e;
    }
    app.site = me.site;
    app.bible = me.bible ?? BIBLE_DEFAULT;
    app.characters = me.characters ?? {};
    app.today = me.today;
    document.title = me.site.site_name;
    if (me.site.raju) resumeInvite();
    await setUser(me.user);
    app.ready = true;
    if (me.user) restorePush(me.user.id);
  } catch (e) {
    app.error = e.message;
  }
}

// 앱을 켜 둔 채 날짜가 바뀌거나 30분 넘게 있다 돌아오면 새로 읽는다
const STALE = 30 * 60000;
let day = new Date().toDateString();
let leftAt = 0;
let tries = 0;
let checking = false;
async function freshen(long) {
  const now = new Date().toDateString();
  if (document.hidden || checking || !app.user || (!long && now === day)) return;
  checking = true;
  try {
    const me = await get('/auth/me');
    if (!me.user) return await forget();
    // 기기 시계가 조금 빨라 서버는 아직 어제면 다음에 다시 본다(시간대가 다른 곳이면 몇 번만)
    const early = now !== day && me.today === app.today && ++tries < 5;
    if (!early) { day = now; tries = 0; }
    app.today = me.today;
    app.fresh++;
  } catch { /* 연결되면 다음에 다시 */ } finally { checking = false; }
}
document.addEventListener('visibilitychange', () => {
  if (document.hidden) leftAt = Date.now();
  else freshen(leftAt > 0 && Date.now() - leftAt > STALE);
});
setInterval(() => freshen(false), 60000);

async function forget() {
  app.user = null;
  remember(null);
  applyLook();
  if ('caches' in window) await caches.delete('br-bible-v1').catch(() => {});
}
setUnauthorized(() => { if (app.user) forget(); });

export async function logout() {
  await disablePush().catch(() => {}); // 로그아웃한 기기에 알림이 남지 않게
  await post('/auth/logout');
  await forget();
  // 통합 로그인을 쓰면 그쪽에서도 로그아웃해야 다시 들어올 때 바로 로그인되지 않는다
  if (app.site.raju) location.href = app.site.raju.logout_url;
}

let saving = 0;
export async function savePrefs(change) {
  // 화면은 바로 바꾸고 서버 저장은 뒤따른다
  const mine = ++saving;
  app.user.prefs = { ...app.user.prefs, ...change };
  applyLook();
  try {
    const { user } = await post('/me/save', { prefs: change });
    if (mine === saving) await setUser(user); // 연달아 누르면 마지막 응답만 반영
  } catch (e) {
    toast(e.message);
  }
}

export const bookName = (id) => app.books[id - 1]?.name ?? '';
export const unitOf = (book) => (book === 19 ? '편' : '장');
export function refText(book, chapter, from = 0, to = 0) {
  const base = `${bookName(book)} ${chapter}${unitOf(book)}`;
  return from ? `${base} ${from}-${to}절` : base;
}
