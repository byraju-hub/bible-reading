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

/** 통독의 d일차 날짜. 미룬 일수는 today_day 에서 거꾸로 계산한다. */
export function dayDate(today, enrollment, d) {
  return addDays(today, d - enrollment.today_day);
}
export function ago(datetime, today) {
  if (!datetime) return '없음';
  const day = datetime.slice(0, 10);
  const diff = Math.round((parse(today) - parse(day)) / 86400000);
  if (diff === 0) return `오늘 ${datetime.slice(11, 16)}`;
  if (diff === 1) return '어제';
  return shortDate(day).slice(0, -2);
}
