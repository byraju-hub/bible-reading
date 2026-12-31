import { mount } from 'svelte';
import './app.css';
import './game.css';
import App from './App.svelte';
import { unlockAudio } from './lib/game.js';
import { app } from './lib/state.svelte.js';

mount(App, { target: document.getElementById('app') });

// 효과음: 아이폰은 사용자가 화면을 누른 때 소리 장치를 켜 두어야 나중에 소리가 난다
addEventListener('pointerdown', unlockAudio, { once: true, passive: true });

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
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
  // 앱이 열려 있을 때 알림을 누르면 첫 화면을 새로 읽는다
  navigator.serviceWorker.addEventListener('message', (e) => {
    if (e.data !== 'br-home') return;
    location.hash = '#/';
    app.fresh++;
  });
}
