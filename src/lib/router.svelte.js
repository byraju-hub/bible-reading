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
