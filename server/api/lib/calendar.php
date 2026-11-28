<?php
// 읽는 요일: weekdays 는 비트(일=1, 월=2, 화=4 … 토=64), 127 = 매일.

define('BR_ALL_DAYS', 127);

function date_add_days($date, $n)
{
    return (new DateTime($date))->modify(($n >= 0 ? '+' : '') . (int)$n . ' days')->format('Y-m-d');
}
function weekday_of($date) { return (int)(new DateTime($date))->format('w'); }
function is_reading_date($date, $mask) { return (bool)($mask & (1 << weekday_of($date))); }
function weekday_count($mask)
{
    $n = 0;
    for ($i = 0; $i < 7; $i++) if ($mask & (1 << $i)) $n++;
    return $n;
}

/** from ~ to(포함) 사이의 읽는 날 수. to < from 이면 0 */
function count_reading_days($from, $to, $mask)
{
    $len = days_between($from, $to) + 1;
    if ($len <= 0) return 0;
    $n = intdiv($len, 7) * weekday_count($mask);
    $w = weekday_of($from);
    for ($i = 0; $i < $len % 7; $i++) if ($mask & (1 << (($w + $i) % 7))) $n++;
    return $n;
}

/** to 를 포함해 거꾸로 센 k 번째 읽는 날. k <= 0 이면 to 다음 날 */
function reading_day_back($to, $mask, $k)
{
    if ($k <= 0) return date_add_days($to, 1);
    $d = $to;
    while (true) {
        if (is_reading_date($d, $mask) && --$k === 0) return $d;
        $d = date_add_days($d, -1);
    }
}

/** 요일·분량 방식 입력값 확인 */
function weekday_input()
{
    $mask = int_input('weekdays', BR_ALL_DAYS);
    if ($mask < 1 || $mask > BR_ALL_DAYS) throw new ApiError('읽는 요일을 하나 이상 고르세요.', 422);
    $pace = str_input('pace', 4) ?: 'fit';
    if (!in_array($pace, ['fit', 'keep'], true)) throw new ApiError('분량 방식을 고르세요.', 422);
    return [$mask, $pace];
}
