<?php
// 통독 진행 계산: 일차, 완료 여부, 밀린 날, 연속일.
// 일차(day_no)는 "읽는 날"의 순번이다. 첫 읽는 날은 시작일 + day_offset 이후의 첫 읽는 요일.

function enrollment_start(array $e) { return date_add_days($e['start_date'], (int)$e['day_offset']); }

/** 마지막 일차. 'fit' 은 원래 기간(달력 일수) 안의 읽는 날 수, 'keep' 은 통독표 일수 그대로 */
function enrollment_days(array $e, array $plan)
{
    $days = (int)$plan['days'];
    $mask = (int)$e['weekdays'];
    if ($mask === BR_ALL_DAYS || $e['pace'] !== 'fit') return $days;
    return max(1, count_reading_days($e['start_date'], date_add_days($e['start_date'], $days - 1), $mask));
}

/** [day => items] 이 통독의 실제 일정. 항목: [book, chapter, v_from, v_to, label, 회차] */
function enrollment_items(array $e, array $plan)
{
    static $cache = [];
    $n = enrollment_days($e, $plan);
    $key = "{$plan['id']}-$n";
    if (!isset($cache[$key])) {
        $cache[$key] = with_rounds($n === (int)$plan['days'] ? plan_items($plan) : redistribute($plan, $n));
    }
    return $cache[$key];
}

/** 항목마다 회차를 붙인다: 앞에서 겹치는 절을 읽은 항목이 있으면 그보다 하나 뒤 */
function with_rounds(array $days)
{
    ksort($days);
    $seen = [];
    foreach ($days as &$list) {
        foreach ($list as &$it) {
            $it += [2 => 0, 3 => 0, 4 => ''];
            [$a, $z] = verse_range($it[0], $it[1], $it[2], $it[3]);
            $k = "{$it[0]}-{$it[1]}";
            $round = 1;
            foreach ($seen[$k] ?? [] as [$x, $y, $r]) if ($x <= $z && $y >= $a) $round = max($round, $r + 1);
            $seen[$k][] = [$a, $z, $round];
            $it[5] = $round;
        }
        unset($it);
    }
    unset($list);
    return $days;
}

/** 그 날짜까지의 읽는 날 수 = 그 날짜의 일차(시작 전이면 0) */
function day_on(array $e, $date)
{
    return count_reading_days(enrollment_start($e), $date, (int)$e['weekdays']);
}

/** 기준일: 일시정지면 멈춘 날 */
function ref_date(array $e) { return $e['status'] === 'paused' && $e['paused_at'] ? $e['paused_at'] : today(); }

/**
 * 통독 요약. $e 는 br_enrollments 행, $plan 은 br_plans 행.
 * today_day: 오늘까지 온 일차, behind: 지난 읽는 날 중 못 끝낸 날 수, first_open: 못 끝낸 첫 일차(모두 끝났으면 0)
 */
function enrollment_summary(array $e, array $plan, array $marks)
{
    $items = enrollment_items($e, $plan);
    $days = enrollment_days($e, $plan);
    $mask = (int)$e['weekdays'];
    $ref = ref_date($e);
    $today = day_on($e, $ref);
    $rest = !is_reading_date($ref, $mask);
    // 쉬는 날에는 마지막 읽는 날도 지난 날이다
    $past = $rest ? $today + 1 : $today;
    $total = $done = $behind = $firstOpen = 0;
    for ($d = 1; $d <= $days; $d++) {
        $list = $items[$d] ?? [];
        $n = 0;
        foreach ($list as $it) if (item_done($marks, $it)) $n++;
        $total += count($list);
        $done += $n;
        if ($n < count($list)) {
            if (!$firstOpen) $firstOpen = $d;
            if ($d < $past) $behind++;
        }
    }
    return [
        'id' => (int)$e['id'], 'plan_id' => (int)$plan['id'], 'plan_name' => $plan['name'],
        'group_id' => $e['group_id'] ? (int)$e['group_id'] : null, 'group_name' => $e['group_name'] ?? null,
        'status' => $e['status'], 'start_date' => $e['start_date'], 'days' => $days, 'plan_days' => (int)$plan['days'],
        'weekdays' => $mask, 'pace' => $e['pace'], 'first_date' => enrollment_start($e),
        'today_day' => $today, 'rest_today' => $rest, 'total' => $total, 'done' => $done,
        // 소수 한 자리로 내림(1년 통독의 첫날도 0%로 보이지 않게)
        'percent' => $total ? floor($done * 1000 / $total) / 10 : 0,
        'behind' => $behind, 'first_open' => $firstOpen,
    ];
}

/** 공동 통독 참여자의 요약. 보관(처음부터 다시 읽기)한 통독은 완주로 본다. */
function member_summary(array $e, array $plan, array $marks)
{
    $s = enrollment_summary($e, $plan, $marks);
    if ($e['status'] === 'archived') $s = ['percent' => 100, 'done' => $s['total'], 'behind' => 0] + $s;
    return $s;
}

define('BR_STATS_CACHE_FROM', 10);  // 참여자가 이보다 많으면
define('BR_STATS_CACHE_SEC', 300);  // 평균을 5분 동안 다시 쓴다

/** 통독 목록에 붙이는 공동 통독 요약: 인원과 평균 진도(참여자별 현황은 /game/together) */
function group_stats($groupId)
{
    static $memo = [];
    if (isset($memo[$groupId])) return $memo[$groupId];
    $list = rows("SELECT * FROM br_enrollments WHERE group_id=? AND status<>'removed'", [$groupId]);
    $n = count($list);
    $key = "group_avg_$groupId";
    if ($n > BR_STATS_CACHE_FROM) {
        $saved = json_decode(setting($key, ''), true);
        if ($saved && ($saved['n'] ?? 0) === $n && time() - $saved['at'] < BR_STATS_CACHE_SEC) {
            return $memo[$groupId] = ['members' => $n, 'average' => $saved['average']];
        }
    }
    $sum = 0;
    foreach ($list as $e) $sum += member_summary($e, plan_row($e['plan_id']), load_marks($e['user_id']))['percent'];
    $average = $n ? round($sum / $n, 1) : 0;
    if ($n > BR_STATS_CACHE_FROM) set_setting($key, json_encode(['at' => time(), 'n' => $n, 'average' => $average]));
    return $memo[$groupId] = ['members' => $n, 'average' => $average];
}

/** 통독방 가입 링크의 코드. 비공개 방은 이 코드가 있어야 들어온다(방 번호만으로는 추측할 수 있어서) */
function room_code($groupId)
{
    $secret = setting('room_secret', '');
    if ($secret === '') {
        q('INSERT IGNORE INTO br_settings (k, v) VALUES (?, ?)', ['room_secret', bin2hex(random_bytes(32))]);
        $secret = setting('room_secret', '');
    }
    return substr(hash_hmac('sha256', 'room:' . (int)$groupId, $secret), 0, 12);
}
/** 공개 방은 누구나, 비공개 방은 링크의 코드가 맞을 때만 */
function room_open(array $g, $code)
{
    return (int)$g['is_open'] === 1 || ((int)$g['is_open'] === 2 && is_string($code) && hash_equals(room_code($g['id']), $code));
}

/** 한 회원의 참여를 바꾸는 일을 한 묶음으로: 도중에 오류가 나면 모두 되돌리고, 동시에 눌러도 차례로 처리한다 */
function with_member($userId, callable $fn)
{
    db()->beginTransaction();
    try {
        row('SELECT id FROM br_users WHERE id=? FOR UPDATE', [$userId]);
        $out = $fn();
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** 공동 통독이면 요약에 현황을 붙인다 */
function with_group_stats(array $s)
{
    if ($s['group_id']) $s['group'] = group_stats($s['group_id']);
    return $s;
}

/** 하루 항목 + 읽음 표시. $items 는 enrollment_items() 결과 */
function day_items(array $items, array $marks, $day)
{
    $out = [];
    foreach ($items[$day] ?? [] as $it) {
        $out[] = ['book' => $it[0], 'chapter' => $it[1], 'v_from' => $it[2], 'v_to' => $it[3], 'label' => $it[4],
            'round' => $it[5], 'done' => item_done($marks, $it)];
    }
    return $out;
}

/** 읽음 표시가 바뀐 뒤: 다 읽은 통독은 완주로, 다시 비면 진행 중으로 */
function sync_statuses($userId)
{
    $marks = user_marks($userId, true);
    foreach (rows("SELECT * FROM br_enrollments WHERE user_id=? AND status IN ('active','done')", [$userId]) as $e) {
        $s = enrollment_summary($e, plan_row($e['plan_id']), $marks);
        $complete = $s['total'] && $s['done'] >= $s['total'];
        if ($complete && $e['status'] === 'active') {
            q("UPDATE br_enrollments SET status='done', finished_at=? WHERE id=?", [now(), $e['id']]);
        } elseif (!$complete && $e['status'] === 'done') {
            q("UPDATE br_enrollments SET status='active', finished_at=NULL WHERE id=?", [$e['id']]);
        }
    }
}

/** 요일·분량 방식을 바꾼다. 읽음 표시는 장에 남으므로 그대로 이어진다. */
function change_weekdays(array $e, array $plan, $mask, $pace)
{
    $offset = (int)$e['day_offset'];
    $oldDay = day_on($e, today());
    // 하루 분량을 그대로 두는 방식은 지금 일차가 이어지도록 시작점을 맞춘다
    if ($pace === 'keep' && $oldDay > 0) {
        $k = is_reading_date(today(), $mask) ? $oldDay : $oldDay - 1;
        $offset = days_between($e['start_date'], reading_day_back(today(), $mask, $k));
    }
    q('UPDATE br_enrollments SET weekdays=?, pace=?, day_offset=? WHERE id=?', [$mask, $pace, $offset, $e['id']]);
}

/** 한 번이라도 장 전체를 읽은 장: [[book, chapter, 회차 수], ...] */
function read_chapters($userId)
{
    $out = [];
    foreach (user_marks($userId) as $k => $byRound) {
        [$b, $c] = array_map('intval', explode('-', $k));
        $n = rounds_read($byRound, $b, $c);
        if ($n) $out[] = [$b, $c, $n];
    }
    return $out;
}

function user_stats($userId)
{
    $dates = read_dates($userId);
    return [
        'chapters' => count(read_chapters($userId)),
        'days' => count($dates),
        'streak' => current_streak($dates, mask_rule($userId), today()),
    ];
}

/** 회원의 통독 목록(지운 것 제외) + 계산 */
function user_enrollments($userId)
{
    return rows("SELECT e.*, g.name AS group_name FROM br_enrollments e LEFT JOIN br_groups g ON g.id = e.group_id
                 WHERE e.user_id=? AND e.status NOT IN ('removed','archived') ORDER BY FIELD(e.status,'active','paused','done'), e.id DESC", [$userId]);
}
function plan_row($id) { return row('SELECT * FROM br_plans WHERE id=?', [$id]); }
