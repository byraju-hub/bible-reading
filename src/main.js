import { mount } from 'svelte';
import './app.css';
import './game.css';
import App from './App.svelte';

mount(App, { target: document.getElementById('app') });

// 화면 크기 고정(글자 크기는 읽기 설정에서). iOS 사파리는 viewport 설정을 무시해서 손짓도 막는다.
const noZoom = (e) => e.preventDefault();
document.addEventListener('gesturestart', noZoom, { passive: false });
document.addEventListener('touchmove', (e) => { if (e.touches.length > 1) e.preventDefault(); }, { passive: false });

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  navigator.serviceWorker.register('sw.js').catch(() => {});
}
