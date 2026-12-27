// 해시 라우팅: #/read/19/23?e=1&d=3
function parse() {
  const raw = location.hash.replace(/^#\/?/, '');
  const [path, query = ''] = raw.split('?');
  return { parts: path.split('/').filter(Boolean), query: Object.fromEntries(new URLSearchParams(query)) };
}

export const route = $state(parse());

addEventListener('hashchange', () => {
  const next = parse();
  const samePage = next.parts.join('/') === route.parts.join('/');
  route.parts = next.parts;
  route.query = next.query;
  if (!samePage) scrollTo(0, 0);
});

export function go(hash, replace = false) {
  if (replace) location.replace(hash);
  else location.hash = hash;
}

// 통합 로그인은 다른 화면에 다녀오므로 통독방 가입 링크(번호·코드)를 이 기기에 적어 두었다가 돌아오면 잇는다.
// 담당자 허가를 기다렸다가 들어오는 사람도 있어 7일 동안 둔다.
const INVITE_KEY = 'br-invite';
const INVITE_DAYS = 7;

export function keepInvite(g, k) {
  try { localStorage.setItem(INVITE_KEY, JSON.stringify({ g, k, at: Date.now() })); } catch { /* 저장 공간을 못 쓰는 환경 */ }
}

export function dropInvite() {
  try { localStorage.removeItem(INVITE_KEY); } catch { /* 저장 공간을 못 쓰는 환경 */ }
}

/** 적어 둔 초대가 있으면 그 링크로 들어온 것처럼 주소를 되돌린다. 첫 화면이나 로그인 화면으로 왔을 때만 */
export function resumeInvite() {
  if (!['', 'login', 'join'].includes(route.parts[0] ?? '') || route.query.g) return;
  let saved = null;
  try { saved = JSON.parse(localStorage.getItem(INVITE_KEY) || 'null'); } catch { /* 없는 것으로 본다 */ }
  if (!saved) return;
  if (!(Number(saved.g) > 0) || !(Date.now() - saved.at < INVITE_DAYS * 86400000)) return dropInvite();
  history.replaceState(null, '', `#/login?${new URLSearchParams({ g: saved.g, k: saved.k ?? '' })}`);
  Object.assign(route, parse());
}
