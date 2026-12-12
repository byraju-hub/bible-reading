import { mount } from 'svelte';
import './app.css';
import './game.css';
import App from './App.svelte';

mount(App, { target: document.getElementById('app') });

// 화면 크기 고정(글자 크기는 읽기 설정에서). iOS 사파리는 viewport 설정을 무시해서 손짓도 막는다.
const noZoom = (e) => e.preventDefault();
document.addEventListener('gesturestart', noZoom, { passive: false });
document.addEventListener('touchmove', (e) => { if (e.touches.length > 1) e.preventDefault(); }, { passive: false });

// 홈 화면 앱(iOS 26 이상): 실행하거나 돌아올 때 문서가 음수 위치(약 -64px)에 머무는 '팬텀 스크롤'로 위쪽에 빈자리가 생긴다.
// CSS(overflow, position: fixed)로는 막히지 않아서, 밀린 것을 알아채면 맨 위로 되돌린다. (참고: summerz.net/blog/2026/10/20)
// 입력란을 눌러 키보드가 올라올 때 화면이 위로 밀리는 것(body 위쪽이 음수)은 정상이라 건드리지 않는다.
if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) {
  let touching = false;
  const pushedDown = () => scrollY < 0 || document.body.getBoundingClientRect().top > 0.5;
  const reset = () => { if (!touching && pushedDown()) scrollTo(0, 0); };
  // 되돌릴 때 웹뷰가 여러 프레임에 걸쳐 자리를 잡으므로 바로 한 번, 조금 뒤에 두 번 더 본다
  const check = () => { reset(); setTimeout(reset, 150); setTimeout(reset, 600); };
  for (const type of ['pageshow', 'resize', 'orientationchange', 'focus']) addEventListener(type, check);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
  visualViewport?.addEventListener('resize', check);
  // 손가락으로 당기는 중에는 두고, 놓은 뒤에도 남아 있으면 되돌린다
  addEventListener('touchstart', () => { touching = true; }, { passive: true });
  addEventListener('touchend', () => { touching = false; setTimeout(reset, 300); }, { passive: true });
  addEventListener('touchcancel', () => { touching = false; setTimeout(reset, 300); }, { passive: true });
  scrollTo(0, 0);
  check();
  for (const ms of [1200, 2500]) setTimeout(reset, ms);

  // 진단: 화면 맨 위 왼쪽 모서리를 5번 빠르게 누르면 측정값을 띄웁니다. (다시 5번 누르면 닫힘)
  let taps = [], box = null, timer = 0;
  const show = () => {
    const vv = visualViewport;
    const r = (n) => Math.round(n * 10) / 10;
    box.textContent = [
      `scrollY ${r(scrollY)}`, `body.top ${r(document.body.getBoundingClientRect().top)}`,
      `html.top ${r(document.documentElement.getBoundingClientRect().top)}`,
      `vv.offsetTop ${r(vv?.offsetTop ?? 0)}`, `vv.h ${r(vv?.height ?? 0)}`,
      `inner.h ${innerHeight}`, `screen.h ${screen.height}`,
      `safe-top ${getComputedStyle(document.body, '::before').height}`,
    ].join('\n');
  };
  addEventListener('touchstart', (e) => {
    const t = e.touches[0];
    if (t.clientY > 90 || t.clientX > 90) return;
    const now = Date.now();
    taps = taps.filter((x) => now - x < 2500).concat(now);
    if (taps.length < 5) return;
    taps = [];
    if (box) { clearInterval(timer); box.remove(); box = null; return; }
    box = document.createElement('pre');
    box.style.cssText = 'position:fixed;left:8px;top:60px;z-index:99;margin:0;padding:8px 10px;background:#000c;color:#fff;font:12px/1.4 monospace;border-radius:8px;pointer-events:none';
    document.body.append(box);
    show();
    timer = setInterval(show, 500);
  }, { passive: true });
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}
