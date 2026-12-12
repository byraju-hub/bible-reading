import { mount } from 'svelte';
import './app.css';
import './game.css';
import App from './App.svelte';

mount(App, { target: document.getElementById('app') });

// 화면 크기 고정(글자 크기는 읽기 설정에서). iOS 사파리는 viewport 설정을 무시해서 손짓도 막는다.
const noZoom = (e) => e.preventDefault();
document.addEventListener('gesturestart', noZoom, { passive: false });
document.addEventListener('touchmove', (e) => { if (e.touches.length > 1) e.preventDefault(); }, { passive: false });

// 홈 화면 앱(iOS 26 이상): 실행하거나 돌아올 때 화면이 음수 위치에 머무는 '팬텀 스크롤'을 맨 위로 되돌린다.
// overflow: hidden 만으로는 막히지 않는다. 손가락으로 당기는 중에는 건드리지 않는다.
if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) {
  let touching = false;
  let timer = 0;
  const unstick = () => { if (!touching && scrollY < 0) scrollTo(0, 0); };
  const later = () => { clearTimeout(timer); timer = setTimeout(unstick, 250); };
  addEventListener('touchstart', () => { touching = true; }, { passive: true });
  addEventListener('touchend', () => { touching = false; later(); }, { passive: true });
  addEventListener('touchcancel', () => { touching = false; later(); }, { passive: true });
  addEventListener('scroll', later, { passive: true });
  for (const type of ['pageshow', 'focus', 'resize', 'orientationchange']) addEventListener(type, later);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { unstick(); later(); } });
  scrollTo(0, 0); // 실행 직후, 웹뷰 위치가 자리를 잡은 뒤에도 한 번 더
  for (const ms of [100, 400, 1200]) setTimeout(unstick, ms);
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}
