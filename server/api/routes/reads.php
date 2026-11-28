<?php

route('GET', '/today', function () {
    $list = [];
    foreach (user_enrollments(uid()) as $e) {
        if ($e['status'] === 'done') continue;
        $plan = plan_row($e['plan_id']);
        $reads = enrollment_reads($e['id']);
        $s = enrollment_summary($e, $plan, $reads);
        // 일정이 끝난 뒤에는 못 끝낸 첫 날을 보여 준다
        $show = $s['today_day'] > $s['days'] ? ($s['first_open'] ?: $s['days']) : $s['today_day'];
        $s['show_day'] = $show;
        $s['items'] = $show >= 1 ? day_items($plan, $reads, $show) : [];
        $list[] = $s;
    }
    return ['today' => today(), 'enrollments' => $list, 'stats' => user_stats(uid()), 'notice' => setting('notice', '')];
});

route('GET', '/day', function () {
    $e = my_enrollment(int_get('e'));
    $plan = plan_row($e['plan_id']);
    $reads = enrollment_reads($e['id']);
    $d = int_get('d');
    if ($d < 1 || $d > (int)$plan['days']) throw new ApiError('없는 일차입니다.', 404);
    return ['enrollment' => enrollment_summary($e, $plan, $reads), 'day' => $d, 'items' => day_items($plan, $reads, $d)];
});

/** 자유 읽기에서 이 장을 읽은 적이 있는지 */
route('GET', '/read/state', function () {
    $r = row('SELECT read_at FROM br_reads WHERE user_id=? AND enrollment_id=0 AND day_no=0 AND book=? AND chapter=?',
        [uid(), int_get('book'), int_get('ch')]);
    return ['done' => (bool)$r, 'count' => (int)val('SELECT COUNT(*) FROM br_reads WHERE user_id=? AND book=? AND chapter=?', [uid(), int_get('book'), int_get('ch')])];
});

route('POST', '/read', function () {
    $eid = int_input('enrollment_id');
    $day = int_input('day_no');
    $book = int_input('book');
    $ch = int_input('chapter');
    $on = (bool)input('on', true);
    $ver = str_input('version', 8);
    if (!in_array($ver, ['krv', 'easy', 'niv'], true)) $ver = 'krv';
    if ($book < 1 || $book > 66 || $ch < 1 || $ch > chapter_count($book)) throw new ApiError('없는 장입니다.', 422);
    $e = $plan = null;
    if ($eid) {
        $e = my_enrollment($eid);
        $plan = plan_row($e['plan_id']);
        $found = false;
        foreach (plan_items($plan)[$day] ?? [] as $it) if ($it[0] === $book && $it[1] === $ch) { $found = true; break; }
        if (!$found) throw new ApiError('통독표에 없는 읽기입니다.', 422);
    } else {
        $day = 0;
    }
    if ($on) {
        q('INSERT IGNORE INTO br_reads (user_id, enrollment_id, day_no, book, chapter, version, read_at) VALUES (?,?,?,?,?,?,?)',
            [uid(), $eid, $day, $book, $ch, $ver, now()]);
    } else {
        q('DELETE FROM br_reads WHERE user_id=? AND enrollment_id=? AND day_no=? AND book=? AND chapter=?', [uid(), $eid, $day, $book, $ch]);
    }
    if (!$e) return ['done' => $on];
    $reads = enrollment_reads($eid);
    $s = enrollment_summary($e, $plan, $reads);
    // 모두 읽으면 완료, 취소하면 다시 진행
    if ($s['total'] && $s['done'] >= $s['total'] && $e['status'] !== 'done') {
        q("UPDATE br_enrollments SET status='done', finished_at=? WHERE id=?", [now(), $eid]);
        $s['status'] = 'done';
    } elseif ($s['done'] < $s['total'] && $e['status'] === 'done') {
        q("UPDATE br_enrollments SET status='active', finished_at=NULL WHERE id=?", [$eid]);
        $s['status'] = 'active';
    }
    return ['done' => $on, 'enrollment' => $s, 'items' => day_items($plan, $reads, $day)];
});

route('GET', '/progress', function () {
    $chapters = [];
    foreach (q('SELECT book, chapter, COUNT(*) AS n FROM br_reads WHERE user_id=? GROUP BY book, chapter', [uid()]) as $r) {
        $chapters[] = [(int)$r['book'], (int)$r['chapter'], (int)$r['n']];
    }
    $calendar = [];
    $since = date('Y-m-01', strtotime('-23 months', strtotime(date('Y-m-01'))));
    foreach (q('SELECT DATE(read_at) AS d, COUNT(*) AS n FROM br_reads WHERE user_id=? AND read_at >= ? GROUP BY DATE(read_at)', [uid(), $since]) as $r) {
        $calendar[$r['d']] = (int)$r['n'];
    }
    // 완독 횟수 = 모든 장을 읽은 횟수의 최솟값
    $completions = count($chapters) === 1189 ? min(array_column($chapters, 2)) : 0;
    $list = [];
    foreach (user_enrollments(uid()) as $e) $list[] = enrollment_summary($e, plan_row($e['plan_id']), enrollment_reads($e['id']));
    return ['chapters' => $chapters, 'calendar' => $calendar ?: new stdClass(),
        'stats' => user_stats(uid()) + ['completions' => $completions], 'enrollments' => $list];
});
