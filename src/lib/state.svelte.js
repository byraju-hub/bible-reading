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
