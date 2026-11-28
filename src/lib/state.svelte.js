import { get, post, setUnauthorized } from './api.js';

const ME_KEY = 'br-me';
const PREF_DEFAULT = { font: 17, theme: 'system' };
const BIBLE_DEFAULT = { base: 'kor61', versions: [] };

export const app = $state({
  ready: false,
  error: '',
  user: null,
  site: { site_name: '성경통독', join_mode: 'open', notice: '' },
  today: '',
  books: [],
  bible: BIBLE_DEFAULT,
  toast: '',
});

/** 대조로 고를 수 있는 역본(기본 본문 제외) */
export const compareVersions = () => app.bible.versions.filter((v) => v.code !== app.bible.base);
export const versionOf = (code) => app.bible.versions.find((v) => v.code === code);

export function prefs() {
  const p = { ...PREF_DEFAULT, ...(app.user?.prefs ?? {}) };
  // 고른 적이 없거나 서버에 없는 역본이면 쉬운성경 → WEB → 첫 번째 순으로
  const list = compareVersions().map((v) => v.code);
  if (p.compare !== 'none' && !list.includes(p.compare)) {
    p.compare = ['easy', 'web'].find((c) => list.includes(c)) ?? list[0] ?? 'none';
  }
  return p;
}

export function applyLook() {
  const p = prefs();
  const root = document.documentElement;
  if (p.theme === 'system') delete root.dataset.theme;
  else root.dataset.theme = p.theme;
  root.style.setProperty('--verse-size', `${p.font}px`);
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
  remember(user ? { user, site: app.site, bible: app.bible, today: app.today } : null);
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
    app.today = me.today;
    document.title = me.site.site_name;
    await setUser(me.user);
    app.ready = true;
  } catch (e) {
    app.error = e.message;
  }
}

async function forget() {
  app.user = null;
  remember(null);
  applyLook();
  if ('caches' in window) await caches.delete('br-bible-v1').catch(() => {});
}
setUnauthorized(() => { if (app.user) forget(); });

export async function logout() {
  await post('/auth/logout');
  await forget();
}

export async function savePrefs(change) {
  // 화면은 바로 바꾸고 서버 저장은 뒤따른다
  app.user.prefs = { ...app.user.prefs, ...change };
  applyLook();
  try {
    await setUser((await post('/me/save', { prefs: change })).user);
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
