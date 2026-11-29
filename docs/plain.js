{
// 체험용 본문: 함께 배포하는 개역한글(1961)과 WEB 시편 23편 (bible/ 과 같은 글자)
const PSALM = [
  ["여호와는 나의 목자시니 내가 부족함이 없으리로다", "A Psalm by David. The LORD is my shepherd; I shall lack nothing."],
  ["그가 나를 푸른 초장에 누이시며 쉴만한 물 가으로 인도하시는도다", "He makes me lie down in green pastures. He leads me beside still waters."],
  ["내 영혼을 소생시키시고 자기 이름을 위하여 의의 길로 인도하시는도다", "He restores my soul. He guides me in the paths of righteousness for his name’s sake."],
  ["내가 사망의 음침한 골짜기로 다닐찌라도 해를 두려워하지 않을 것은 주께서 나와 함께 하심이라 주의 지팡이와 막대기가 나를 안위하시나이다", "Even though I walk through the valley of the shadow of death, I will fear no evil, for you are with me. Your rod and your staff, they comfort me."],
  ["주께서 내 원수의 목전에서 내게 상을 베푸시고 기름으로 내 머리에 바르셨으니 내 잔이 넘치나이다", "You prepare a table before me in the presence of my enemies. You anoint my head with oil. My cup runs over."],
  ["나의 평생에 선하심과 인자하심이 정녕 나를 따르리니 내가 여호와의 집에 영원히 거하리로다", "Surely goodness and loving kindness shall follow me all the days of my life, and I will dwell in the LORD’s house forever."],
];

const $ = (id) => document.getElementById(id);

// ---------- 읽는 화면 체험 ----------
const picked = new Set();
const verses = $('verses');
const pens = [...document.querySelectorAll('.pens button')];

PSALM.forEach(([ko, en], i) => {
  const li = document.createElement('li');
  li.innerHTML = `<button type="button" aria-pressed="false"><span class="mark"><sup>${i + 1}</sup>${ko}</span><span class="en" lang="en" hidden><span class="mark">${en}</span></span></button>`;
  li.firstChild.addEventListener('click', () => {
    if (picked.has(i)) picked.delete(i);
    else picked.add(i);
    sync();
  });
  verses.append(li);
});

function paint(i, color) {
  for (const m of verses.children[i].querySelectorAll('.mark')) {
    if (color) {
      m.className = `mark c${color}`;
      m.getBoundingClientRect(); // 칠하는 움직임이 처음부터 보이게
      m.classList.add('on');
    } else {
      m.classList.remove('on');
    }
  }
}
function sync() {
  [...verses.children].forEach((li, i) => li.firstChild.setAttribute('aria-pressed', picked.has(i)));
  pens.forEach((b) => (b.disabled = !picked.size));
  $('pen-hint').textContent = picked.size ? `${picked.size}절 고름. 색을 누르세요` : '절을 눌러 고르세요';
}
pens.forEach((b) => b.addEventListener('click', () => {
  picked.forEach((i) => paint(i, Number(b.dataset.color)));
  picked.clear();
  sync();
}));
paint(0, 1);

for (const b of document.querySelectorAll('[data-compare]')) {
  b.addEventListener('click', () => {
    const on = b.dataset.compare === 'on';
    document.querySelectorAll('[data-compare]').forEach((x) => x.setAttribute('aria-pressed', x === b));
    verses.querySelectorAll('.en').forEach((e) => (e.hidden = !on));
  });
}

const cells = $('cells');
for (let i = 1; i <= 150; i++) {
  const c = document.createElement('i');
  if (i <= 22) c.className = 'read';
  cells.append(c);
}
$('readbtn').addEventListener('click', (e) => {
  const on = e.currentTarget.getAttribute('aria-pressed') !== 'true';
  e.currentTarget.setAttribute('aria-pressed', on);
  $('readlabel').textContent = on ? '읽었어요' : '읽음';
  cells.children[22].classList.toggle('read', on);
  $('psalm-count').textContent = `시편 150편 중 ${on ? 23 : 22}편 읽음`;
});
}
