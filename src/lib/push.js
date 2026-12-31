// 휴대폰 알림(웹 푸시) 켜고 끄기. 기기마다 따로 켠다.
import { get, post } from './api.js';

const KEY = 'br-push'; // 이 기기에서 켠 회원 번호
const supported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const isIOS = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const installed = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

/** 켤 수 없는 까닭: 'install'(아이폰은 홈 화면 앱에서만) | 'browser' | 'denied' | '' */
export function blocked() {
  if (!supported()) return isIOS && !installed() ? 'install' : 'browser';
  return Notification.permission === 'denied' ? 'denied' : '';
}

const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
async function subscription() {
  const reg = await navigator.serviceWorker.getRegistration();
  return (await reg?.pushManager.getSubscription()) ?? null;
}
async function register(key) {
  const reg = await navigator.serviceWorker.ready;
  const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
  const { endpoint, keys } = sub.toJSON();
  return post('/push/on', { endpoint, ...keys });
}

let restoring = Promise.resolve();

/** 서버 설정과 이 기기가 켜져 있는지. 다시 잇는 중이면 끝난 뒤에 본다 */
export const pushState = () => restoring.then(readState);
async function readState() {
  const state = await get('/push');
  const sub = supported() ? await subscription() : null;
  return { ...state, on: !!sub && Notification.permission === 'granted' && state.devices.includes(sub.endpoint) };
}

/** 단추를 누른 때 바로 불러야 한다(아이폰은 손짓 없이 허용 창을 띄우지 못한다) */
export async function enablePush(key, userId) {
  if ((await Notification.requestPermission()) !== 'granted') throw new Error('알림이 허용되지 않았습니다. 휴대폰 설정에서 허용해 주세요.');
  // 서버가 모르는 옛 등록은 버리고 새로
  await (await subscription())?.unsubscribe();
  await register(key);
  remember(userId);
}
export async function disablePush() {
  remember(null);
  if (!supported()) return;
  const sub = await subscription();
  if (!sub) return;
  await post('/push/off', { endpoint: sub.endpoint });
  await sub.unsubscribe();
}

function remember(userId) {
  try {
    if (userId) localStorage.setItem(KEY, String(userId));
    else localStorage.removeItem(KEY);
  } catch { /* 저장할 수 없으면 자동 복구만 안 된다 */ }
}
/** 앱을 열 때: 이 기기에서 켜 둔 알림이 휴대폰 쪽에서 끊겼으면 다시 잇는다 */
export function restorePush(userId) { restoring = restore(userId); }
async function restore(userId) {
  try {
    if (localStorage.getItem(KEY) !== String(userId) || blocked() || Notification.permission !== 'granted') return;
    const state = await readState();
    if (state.on) return;
    await (await subscription())?.unsubscribe();
    await register(state.key);
  } catch { /* 다음에 열 때 다시 */ }
}
