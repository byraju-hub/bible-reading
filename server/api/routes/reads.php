<?php

route('GET', '/today', function () {
    $date = (string)($_GET['date'] ?? '') ?: today();
    if (!valid_date($date) || abs(days_between(today(), $date)) > 1500) throw new ApiError('날짜를 확인하세요.', 422);
    $isToday = $date === today();
    $list = [];
    foreach (user_enrollments(uid()) as $e) {
        if ($e['status'] === 'done') continue;
        $plan = plan_row($e['plan_id']);
        $marks = user_marks(uid());
        $items = enrollment_items($e, $plan);
        $s = enrollment_summary($e, $plan, $marks);
        $day = day_on($e, $date);
        $rest = $day >= 1 && $day <= $s['days'] && !is_reading_date($date, (int)$e['weekdays']);
        // show_day 0 = 이 날짜에는 읽을 분량이 없음(시작 전·쉬는 날·끝난 뒤)
        $show = $rest ? 0 : ($day <= $s['days'] ? $day : 0);
        // 일정이 끝난 뒤의 '오늘'에는 못 끝낸 첫 날을 보여 준다
        if ($isToday && $day > $s['days']) $show = $s['first_open'];
        $s['show_day'] = $show;
        $s['date_state'] = $day < 1 ? 'before' : ($rest ? 'rest' : ($show ? 'read' : 'after'));
        // 쉬는 날·시작 전에 미리 읽을 다음 일차
        $s['next_day'] = $day < $s['days'] ? $day + 1 : 0;
        $s['items'] = $show ? day_items($items, $marks, $show) : [];
        $list[] = with_group_stats($s);
    }
    return ['today' => today(), 'date' => $date, 'enrollments' => $list, 'stats' => user_stats(uid()), 'notice' => setting('notice', '')];
});

route('GET', '/day', function () {
    $e = my_enrollment(int_get('e'));
    $plan = plan_row($e['plan_id']);
    $marks = user_marks(uid());
    $d = int_get('d');
    if ($d < 1 || $d > enrollment_days($e, $plan)) throw new ApiError('없는 일차입니다.', 404);
    return ['enrollment' => enrollment_summary($e, $plan, $marks), 'day' => $d,
        'items' => day_items(enrollment_items($e, $plan), $marks, $d)];
});

/** 통독 밖에서 볼 때: 이 장을 한 번이라도 다 읽었는지 */
function chapter_read($book, $ch)
{
    $byRound = user_marks(uid())["$book-$ch"] ?? [];
    return $byRound && rounds_read($byRound, $book, $ch) > 0;
}

route('GET', '/read/state', function () {
    $book = int_get('book');
    $ch = int_get('ch');
    highlight_place($book, $ch);
    return ['done' => chapter_read($book, $ch)];
});

/**
 * 읽음 표시·해제. enrollment_id·day_no 가 있으면 그 통독 항목(회차·절 범위)에,
 * 없으면 장 전체(해제하면 모든 회차)에 적용한다.
 */
route('POST', '/read', function () {
    $eid = int_input('enrollment_id');
    $day = int_input('day_no');
    $book = int_input('book');
    $ch = int_input('chapter');
    $on = (bool)input('on', true);
    $ver = str_input('version', 8);
    if (!isset(br_version_list()[$ver])) $ver = base_version();
    if ($book < 1 || $book > 66 || $ch < 1 || $ch > chapter_count($book)) throw new ApiError('없는 장입니다.', 422);
    $e = $plan = null;
    migrate();
    $before = load_marks(uid());
    if ($eid) {
        $e = my_enrollment($eid);
        $plan = plan_row($e['plan_id']);
        $item = null;
        foreach (enrollment_items($e, $plan)[$day] ?? [] as $it) if ($it[0] === $book && $it[1] === $ch) { $item = $it; break; }
        if (!$item) throw new ApiError('통독표에 없는 읽기입니다.', 422);
        if (!$on) remove_mark(uid(), $book, $ch, $item[5], $item[2], $item[3]);
        elseif (!item_done(user_marks(uid()), $item)) add_mark(uid(), $book, $ch, $item[5], $item[2], $item[3], $ver, now());
    } elseif (!$on) {
        q('DELETE FROM br_marks WHERE user_id=? AND cycle=0 AND book=? AND chapter=?', [uid(), $book, $ch]);
    } elseif (!chapter_read($book, $ch)) {
        add_mark(uid(), $book, $ch, 1, 0, 0, $ver, now());
    }
    sync_statuses(uid());
    $reward = settle_tokens(uid(), $book, $ch, $before);
    $out = ['done' => chapter_read($book, $ch),
        'reward' => $reward + ['streak' => user_streak(uid()), 'tokens' => basket(uid())['total']]];
    if ($eid) {
        $marks = user_marks(uid());
        $e = my_enrollment($eid);
        $out['enrollment'] = enrollment_summary($e, $plan, $marks);
        $out['items'] = day_items(enrollment_items($e, $plan), $marks, $day);
    }
    return $out;
});

route('GET', '/progress', function () {
    $chapters = read_chapters(uid());
    $calendar = [];
    $since = date('Y-m-01', strtotime('-23 months', strtotime(date('Y-m-01'))));
    foreach (q('SELECT DATE(read_at) AS d, COUNT(*) AS n FROM br_marks WHERE user_id=? AND read_at >= ? GROUP BY DATE(read_at)', [uid(), $since]) as $r) {
        $calendar[$r['d']] = (int)$r['n'];
    }
    // 완독 횟수 = 기록해 둔 완독 + 지금 읽는 중에 모든 장을 읽은 횟수
    $completions = completed_cycles(uid()) + (count($chapters) === 1189 ? min(array_column($chapters, 2)) : 0);
    $list = [];
    foreach (user_enrollments(uid()) as $e) $list[] = enrollment_summary($e, plan_row($e['plan_id']), user_marks(uid()));
    return ['chapters' => $chapters, 'calendar' => $calendar ?: new stdClass(),
        'stats' => user_stats(uid()) + ['completions' => $completions], 'enrollments' => $list,
        'cycles' => user_cycles(uid()), 'current' => current_period(uid())];
});
