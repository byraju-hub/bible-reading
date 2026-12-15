// 캐릭터 버전에서 함께 쓰는 것: 열매 9가지, 응원 문구, 표정, 효과음

const LEAF = '<path d="M33 13c2-8 10-10 16-8-2 8-9 11-16 8z" fill="#3fae52" stroke="#1d2b3a" stroke-width="2.5" stroke-linejoin="round"/>';
const STEM = '<path d="M32 18c-1-5 0-9 3-12" fill="none" stroke="#1d2b3a" stroke-width="3" stroke-linecap="round"/>';
const SHINE = '<path d="M17 30c1-5 4-8 8-9" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" opacity=".75"/>';
const body = (d, fill) => `<path d="${d}" fill="${fill}" stroke="#1d2b3a" stroke-width="3" stroke-linejoin="round"/>`;
const dot = (x, y, r, fill, w = 2.5) => `<circle cx="${x}" cy="${y}" r="${r}" fill="${fill}" stroke="#1d2b3a" stroke-width="${w}"/>`;

/** 성령의 열매(갈라디아서 5:22-23). 번호는 서버에 저장되므로 순서를 바꾸지 않는다 */
export const FRUITS = [
  { name: '사랑', fruit: '딸기', svg: STEM + body('M32 19c13-7 25 2 22 15-3 14-14 24-22 26-8-2-19-12-22-26-3-13 9-22 22-15z', '#ef4455')
    + [[22, 30], [33, 35], [44, 29], [26, 43], [39, 45], [32, 52]].map(([x, y]) => `<circle cx="${x}" cy="${y}" r="1.8" fill="#ffe08a"/>`).join('')
    + body('M20 20l7-1 5-7 5 7 7 1-7 5-5-3-5 3z', '#3fae52') },
  { name: '희락', fruit: '귤', svg: STEM + body('M32 17c16 0 26 9 26 22S48 59 32 59 6 52 6 39s10-22 26-22z', '#ff9f1c') + LEAF + SHINE },
  { name: '화평', fruit: '포도', svg: STEM + [[19, 26], [35, 25], [49, 28], [26, 39], [42, 40], [33, 52]].map(([x, y]) => dot(x, y, 9, '#8457c9')).join('') + LEAF },
  { name: '오래 참음', fruit: '감', svg: body('M12 26c4-8 36-8 40 0 8 8 8 20 0 27-8 8-32 8-40 0-8-7-8-19 0-27z', '#f4731f')
    + body('M18 21c5-8 9-4 14-8 5 4 9 0 14 8-5 6-9 2-14 6-5-4-9 0-14-6z', '#7a9a35') + SHINE },
  { name: '자비', fruit: '복숭아', svg: STEM + body('M32 20c12-9 27 2 25 18-2 15-15 22-25 22S9 53 7 38c-2-16 13-27 25-18z', '#ff9aa8')
    + '<path d="M32 21c-6 10-6 22-1 32" fill="none" stroke="#d9566e" stroke-width="2.5" stroke-linecap="round"/>' + LEAF + SHINE },
  { name: '양선', fruit: '사과', svg: STEM + body('M32 20c8-7 26-3 25 15-1 16-11 25-17 24-3 0-5-2-8-2s-5 2-8 2c-6 1-16-8-17-24C6 17 24 13 32 20z', '#dc3545') + LEAF + SHINE },
  { name: '충성', fruit: '배', svg: STEM + body('M32 15c8 0 8 9 11 15 5 7 12 10 12 17 0 9-11 13-23 13S9 56 9 47c0-7 7-10 12-17 3-6 3-15 11-15z', '#b9d646') + LEAF + SHINE },
  { name: '온유', fruit: '바나나', svg: body('M47 8l8 3c4 26-14 47-42 46-5-1-6-7-1-8 22-5 35-19 35-41z', '#ffd234')
    + '<path d="M47 8l8 3" stroke="#6b4b16" stroke-width="5" stroke-linecap="round"/><path d="M20 49c16-5 27-17 30-31" fill="none" stroke="#e0a80f" stroke-width="2.5" stroke-linecap="round"/>' },
  { name: '절제', fruit: '체리', svg: '<path d="M21 40C24 24 32 14 44 8M45 42C47 28 46 17 44 8" fill="none" stroke="#1d2b3a" stroke-width="3" stroke-linecap="round"/>'
    + dot(20, 46, 13, '#b8173c', 3) + dot(45, 47, 13, '#d6204a', 3) + LEAF
    + '<path d="M13 43c1-3 3-5 6-6M38 44c1-3 3-5 6-6" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".75"/>' },
];

/** 번호는 서버에 저장된다 */
/** 함께 읽는 사람의 오늘 상태(보이지 않기로 한 회원은 빈 값) */
export const memberState = (m) =>
  m.state === 'behind' ? `${m.behind}일 밀림`
    : { done: '오늘 완료', wait: '오늘 아직', finish: '완주', rest: '쉬는 날', before: '시작 전' }[m.state] ?? '';

export const MESSAGES = ['힘내요, 같이 가요!', '오늘도 잘했어요', '기도하고 있어요', '축하해요!'];

export const MOODS = [
  ['point', '오늘 분량 안내'], ['peek', '저녁까지 안 읽었을 때'], ['wait', '읽는 중·쉬는 날'], ['rocket', '하루 완료'],
  ['crown', '연속 보너스·완주'], ['love', '선물을 주고받을 때'], ['shock', '3일 넘게 밀렸을 때'], ['cry', '연속 기록이 끊겼을 때'],
  ['wonder', '통독표 고르기 전·오류'],
];

let audio = null;
/** 소리 장치를 만들고 켠다. 화면을 누른 순간에 불러야 아이폰에서 나중에 소리가 난다 */
export function unlockAudio() {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    audio ??= new Ctx();
    if (audio.state !== 'running') audio.resume();
  } catch { /* 소리를 쓸 수 없음 */ }
}

/** 받은 직후의 짧은 소리. 소리를 못 내는 환경에서는 조용히 넘어간다 */
export function chime() {
  try {
    unlockAudio();
    const ctx = audio;
    if (!ctx) return;
    [523.25, 659.25, 783.99, 1046.5].forEach((f, i) => {
      const o = ctx.createOscillator();
      const g = ctx.createGain();
      const t = ctx.currentTime + i * 0.09;
      o.type = 'triangle';
      o.frequency.value = f;
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(0.16, t + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
      o.connect(g).connect(ctx.destination);
      o.start(t);
      o.stop(t + 0.4);
    });
  } catch { /* 소리를 쓸 수 없음 */ }
}
