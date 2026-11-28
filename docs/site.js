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

// ---------- 통독표 지도 ----------
const BOOKS = '창세기:50 출애굽기:40 레위기:27 민수기:36 신명기:34 여호수아:24 사사기:21 룻기:4 사무엘상:31 사무엘하:24 열왕기상:22 열왕기하:25 역대상:29 역대하:36 에스라:10 느헤미야:13 에스더:10 욥기:42 시편:150 잠언:31 전도서:12 아가:8 이사야:66 예레미야:52 예레미야애가:5 에스겔:48 다니엘:12 호세아:14 요엘:3 아모스:9 오바댜:1 요나:4 미가:7 나훔:3 하박국:3 스바냐:3 학개:2 스가랴:14 말라기:4 마태복음:28 마가복음:16 누가복음:24 요한복음:21 사도행전:28 로마서:16 고린도전서:16 고린도후서:13 갈라디아서:6 에베소서:6 빌립보서:4 골로새서:4 데살로니가전서:5 데살로니가후서:3 디모데전서:6 디모데후서:4 디도서:3 빌레몬서:1 히브리서:13 야고보서:5 베드로전서:5 베드로후서:3 요한일서:5 요한이서:1 요한삼서:1 유다서:1 요한계시록:22'
  .split(' ').map((s) => { const [name, n] = s.split(':'); return [name, Number(n)]; });
const CHAPTERS = BOOKS.flatMap(([name, n], b) => Array.from({ length: n }, (_, c) => ({ b, name, c: c + 1 })));
// 세로축 구분: [이름, 첫 책 번호(0부터)]
const PARTS = [['모세오경', 0], ['역사서', 5], ['시가서', 17], ['선지서', 22], ['복음서·행전', 39], ['서신·계시록', 44]];
const partStart = PARTS.map(([, b]) => CHAPTERS.findIndex((x) => x.b === b));

const canvas = $('chart');
const ctx = canvas.getContext('2d');
let plan = null;
let cursor = -1;
const PAD = { left: 84, right: 8, top: 8, bottom: 24 };

function draw() {
  const { width: w, height: h } = canvas.getBoundingClientRect();
  const dpr = window.devicePixelRatio || 1;
  canvas.width = Math.round(w * dpr);
  canvas.height = Math.round(h * dpr);
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  const plotW = w - PAD.left - PAD.right;
  const plotH = h - PAD.top - PAD.bottom;
  const x = (day) => PAD.left + ((day + 0.5) / plan.days) * plotW;
  const y = (ch) => PAD.top + (ch / CHAPTERS.length) * plotH;
  const css = getComputedStyle(document.documentElement);
  const color = (n) => css.getPropertyValue(n).trim();

  ctx.font = `12px ${color('--sans')}`;
  ctx.textBaseline = 'top';
  PARTS.forEach(([label], i) => {
    const top = y(partStart[i]);
    ctx.fillStyle = color('--line');
    ctx.fillRect(PAD.left, Math.round(top), plotW, 1);
    ctx.fillStyle = color('--muted');
    ctx.fillText(label, 0, top + 5);
  });
  ctx.fillStyle = color('--line');
  ctx.fillRect(PAD.left, PAD.top + plotH, plotW, 1);
  ctx.fillStyle = color('--muted');
  ctx.fillText('1일', PAD.left, PAD.top + plotH + 7);
  ctx.textAlign = 'right';
  ctx.fillText(`${plan.days}일`, w - PAD.right, PAD.top + plotH + 7);
  ctx.textAlign = 'left';

  if (cursor >= 0) {
    ctx.fillStyle = color('--hl1');
    ctx.fillRect(x(cursor) - 3, PAD.top, 6, plotH);
  }
  const size = Math.max(1.6, Math.min(3.2, plotW / plan.days));
  ctx.fillStyle = color('--accent');
  plan.items.forEach((list, day) => {
    for (const ch of list) ctx.fillRect(x(day) - size / 2, y(ch) - 0.5, size, Math.max(1.6, plotH / CHAPTERS.length * 1.6));
  });
}

/** 장 번호 목록 → "창세기 1-3장, 마태복음 1장" */
function describe(list) {
  const groups = [];
  for (const i of list) {
    const cur = CHAPTERS[i];
    const last = groups[groups.length - 1];
    if (last && last.b === cur.b && cur.c === last.to + 1) last.to = cur.c;
    else groups.push({ b: cur.b, name: cur.name, from: cur.c, to: cur.c });
  }
  return groups.map((g) => `${g.name} ${g.from}${g.to > g.from ? `-${g.to}` : ''}${g.b === 18 ? '편' : '장'}`).join(', ');
}

function show(p) {
  plan = p;
  cursor = -1;
  $('plan-name').textContent = p.name;
  $('plan-desc').textContent = p.desc;
  $('plan-days').textContent = `${p.days}일`;
  $('plan-per').textContent = `${p.perDay}장`;
  $('plan-first').innerHTML = p.first.map((t) => `<span>${t}</span>`).join(' ');
  $('readout').textContent = '그림 위를 누르거나 마우스를 올리면 그날의 분량이 나옵니다';
  canvas.setAttribute('aria-label', `${p.name}: ${p.days}일 동안 읽는 장의 위치를 점으로 찍은 그림`);
  draw();
}

const tabs = $('tabs');
let swapTimer;
window.PLANS.forEach((p, i) => {
  const b = Object.assign(document.createElement('button'), { type: 'button', textContent: p.name });
  b.setAttribute('role', 'tab');
  b.setAttribute('aria-controls', 'panel');
  b.setAttribute('aria-selected', i === 1);
  b.tabIndex = i === 1 ? 0 : -1;
  b.addEventListener('click', () => select(i));
  tabs.append(b);
});
function select(i) {
  [...tabs.children].forEach((b, k) => {
    b.setAttribute('aria-selected', k === i);
    b.tabIndex = k === i ? 0 : -1;
  });
  canvas.classList.add('swap');
  clearTimeout(swapTimer);
  swapTimer = setTimeout(() => { show(window.PLANS[i]); canvas.classList.remove('swap'); }, 120);
}
tabs.addEventListener('keydown', (e) => {
  const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
  if (!step) return;
  e.preventDefault();
  const now = [...tabs.children].indexOf(document.activeElement);
  const next = (now + step + tabs.children.length) % tabs.children.length;
  tabs.children[next].focus();
  select(next);
});

function point(e) {
  const r = canvas.getBoundingClientRect();
  const ratio = (e.clientX - r.left - PAD.left) / (r.width - PAD.left - PAD.right);
  const day = Math.max(0, Math.min(plan.days - 1, Math.floor(ratio * plan.days)));
  if (day === cursor) return;
  cursor = day;
  $('readout').textContent = `${day + 1}일차: ${describe(plan.items[day]) || '쉬는 날'}`;
  draw();
}
canvas.addEventListener('pointermove', point);
canvas.addEventListener('pointerdown', point);

show(window.PLANS[1]); // 길의 모양이 잘 보이는 맥체인부터
new ResizeObserver(() => draw()).observe(canvas);
document.fonts?.ready.then(draw);

// ---------- 이메일 복사 ----------
let copyTimer;
$('copy').addEventListener('click', async () => {
  const email = $('email');
  let ok = false;
  try {
    await navigator.clipboard.writeText(email.textContent);
    ok = true;
  } catch {
    // 클립보드 권한이 없는 브라우저: 주소를 선택해 두고 옛 방식으로 시도
    getSelection().selectAllChildren(email);
    ok = document.execCommand('copy');
  }
  $('copy').textContent = ok ? '복사했어요' : '복사하기';
  $('copy-state').textContent = ok ? '이메일 주소를 복사했습니다' : '주소를 길게 눌러 직접 복사해 주세요';
  clearTimeout(copyTimer);
  copyTimer = setTimeout(() => { $('copy').textContent = '복사하기'; $('copy-state').textContent = ''; }, 2400);
});
