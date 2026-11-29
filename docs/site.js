const $ = (id) => document.getElementById(id);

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

// ---------- 지금 보고 있는 버전을 위 단추에 표시 ----------
const switches = [...document.querySelectorAll('.vswitch a')];
const zones = ['character', 'plain', 'plans'].map((id) => document.getElementById(id));
function markZone() {
  const line = window.innerHeight * 0.4;
  const now = zones.filter((z) => z.getBoundingClientRect().top <= line).pop()?.id;
  for (const a of switches) {
    if (a.hash === `#${now}`) a.setAttribute('aria-current', 'true');
    else a.removeAttribute('aria-current');
  }
}
addEventListener('scroll', markZone, { passive: true });
markZone();
