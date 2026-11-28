// 날짜는 'YYYY-MM-DD' 문자열로 다룬다(시간대 영향을 피하려고 UTC 로 계산).
const parse = (s) => new Date(`${s}T00:00:00Z`);
const WEEK = '일월화수목금토';

export function addDays(s, n) {
  const d = parse(s);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}
export function shortDate(s) {
  const d = parse(s);
  return `${d.getUTCMonth() + 1}월 ${d.getUTCDate()}일 ${WEEK[d.getUTCDay()]}`;
}
export const longDate = (s) => `${shortDate(s)}요일`;
export const weekday = (s) => parse(s).getUTCDay();

export const ALL_DAYS = 127;
export const isReadingDate = (s, mask) => (mask & (1 << weekday(s))) !== 0;

/** from 부터 length 일 안의 읽는 날 수 */
export function countReadingDays(from, length, mask) {
  let n = 0;
  for (let i = 0; i < length; i++) if (isReadingDate(addDays(from, i), mask)) n++;
  return n;
}
/** first 이후 n 번째 읽는 날(n >= 1). 서버의 일차 계산과 같다. */
export function nthReadingDate(first, mask, n) {
  const perWeek = [0, 1, 2, 3, 4, 5, 6].filter((i) => mask & (1 << i)).length;
  if (!perWeek || n < 1) return first;
  const weeks = Math.floor((n - 1) / perWeek);
  let d = addDays(first, weeks * 7);
  let left = n - weeks * perWeek;
  for (;;) {
    if (isReadingDate(d, mask) && --left === 0) return d;
    d = addDays(d, 1);
  }
}
export function weekdayText(mask) {
  if (mask === ALL_DAYS) return '매일';
  if (mask === 126) return '주일 쉼 (월–토)';
  if (mask === 62) return '평일 (월–금)';
  return [...WEEK].filter((_, i) => mask & (1 << i)).join('·');
}
export const monthDay = (s) => `${parse(s).getUTCMonth() + 1}월 ${parse(s).getUTCDate()}일`;
export const weekdayName = (s) => WEEK[weekday(s)];
export const diffDays = (a, b) => Math.round((parse(b) - parse(a)) / 86400000);
export function ago(datetime, today) {
  if (!datetime) return '없음';
  const day = datetime.slice(0, 10);
  const diff = Math.round((parse(today) - parse(day)) / 86400000);
  if (diff === 0) return `오늘 ${datetime.slice(11, 16)}`;
  if (diff === 1) return '어제';
  return shortDate(day).slice(0, -2);
}
export const fullDate = (s) => `${s.slice(0, 4)}년 ${monthDay(s)}`;
