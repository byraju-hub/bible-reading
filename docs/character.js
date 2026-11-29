{
const { FRUITS, MESSAGES } = window.GAME;
const $ = (id) => document.getElementById(id);
const icon = (i, size) => `<svg width="${size}" height="${size}" viewBox="0 0 64 64" aria-hidden="true">${FRUITS[i].svg}</svg>`;

$('nine').innerHTML = FRUITS.map((f, i) => `<li>${icon(i, 64)}<b>${f.name}</b><span>${f.fruit}</span></li>`).join('');
$('messages').innerHTML = MESSAGES.map((m) => `<li>${m}</li>`).join('');

// ---------- 열매 받고 보내기 체험 ----------
const mine = Array(9).fill(0);
const theirs = Array(9).fill(0);
let earned = 0;
let sent = 0;
let picked = -1;

function basket(el, counts, pickable, fresh) {
  const list = counts.map((n, i) => [i, n]).filter(([, n]) => n);
  el.innerHTML = list.length ? list.map(([i, n]) => {
    const inner = `${icon(i, 40)}<small>${FRUITS[i].name} ${n}</small>`;
    const cls = i === fresh ? ' class="fresh"' : '';
    return pickable ? `<li${cls}><button type="button" data-fruit="${i}" aria-pressed="${i === picked}">${inner}</button></li>` : `<li${cls}><span>${inner}</span></li>`;
  }).join('') : `<li class="empty">아직 비어 있어요</li>`;
}
function render(freshMine, freshTheirs) {
  basket($('mine'), mine, true, freshMine);
  basket($('theirs'), theirs, false, freshTheirs);
  $('earned').textContent = earned;
  $('sent').textContent = sent;
  $('have').textContent = mine.reduce((a, b) => a + b, 0);
  $('gift').disabled = picked < 0 || !mine[picked];
}
function say(mood, text) {
  $('face').src = `img/char/${mood}.webp`;
  $('say').textContent = text;
}
$('read').addEventListener('click', () => {
  const i = Math.floor(Math.random() * 9);
  mine[i]++;
  earned++;
  if (picked < 0 || !mine[picked]) picked = i;
  render(i);
  const all = mine.every((n, k) => n + theirs[k] > 0);
  say(all ? 'crown' : 'rocket', all ? '아홉 가지를 모두 만났어요!' : `${FRUITS[i].name} 열매를 받았어요. 하준에게 보내 볼까요?`);
});
$('mine').addEventListener('click', (e) => {
  const b = e.target.closest('button[data-fruit]');
  if (!b) return;
  picked = Number(b.dataset.fruit);
  render();
  $('mine').querySelector(`[data-fruit="${picked}"]`).focus();
});
$('gift').addEventListener('click', () => {
  const i = picked;
  if (i < 0 || !mine[i]) return;
  mine[i]--;
  theirs[i]++;
  sent++;
  if (!mine[i]) picked = mine.findIndex((n) => n);
  render(undefined, i);
  say('love', `하준에게 ${FRUITS[i].name} 열매가 도착했어요. “${MESSAGES[0]}”`);
});
render();
}
