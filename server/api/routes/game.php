<?php
// 캐릭터 버전 화면: 통독 길, 연속 기록, 바구니, 선물, 함께, 시상 현황, 캐릭터 그림
// 알림 파일은 여기서 부른다(선물이 알림을 보내고, index.php 를 바꾸지 않고 올릴 수 있다)
require_once __DIR__ . '/../lib/push.php';
require_once __DIR__ . '/push.php';

function visible_name($u)
{
    return $u === null ? '탈퇴한 회원' : $u['name'];
}
/** 활동 소식에 이름을 보이기로 했는지(기본 보임) */
function shows_activity(array $u)
{
    $p = json_decode($u['prefs'] ?: '{}', true);
    return ($p['public'] ?? true) !== false;
}

/** 길의 기준이 되는 일차: 오늘. 쉬는 날이면 다음 읽는 날, 시작 전이면 첫날, 완주했거나 일정이 끝났으면 마지막 날 */
function path_focus(array $s)
{
    if ($s['status'] === 'done') return $s['days'];
    return max(1, min($s['days'], $s['today_day'] + ($s['rest_today'] ? 1 : 0)));
}
/** 통독 길: 오늘과 그 앞 하루부터 7칸. $center 를 주면(이전·다음 길 보기) 그 일차를 가운데로 */
function path_window(array $e, array $plan, array $s, array $marks, $center)
{
    $items = enrollment_items($e, $plan);
    $current = $s['first_open'] ?: $s['days'];
    $focus = path_focus($s);
    // 오늘이 첫 화면에 보이도록 위에는 하루만 둔다
    $from = $center ? max(1, min(min($s['days'], $center) - 3, $s['days'] - 6)) : max(1, $focus - 1);
    $to = min($s['days'], $from + 6);
    $cycle = token_cycle($e['user_id']);
    $days = [];
    for ($d = $from; $d <= $to; $d++) {
        $list = day_items($items, $marks, $d);
        $left = array_values(array_filter($list, function ($i) { return !$i['done']; }));
        $fruit = isset($items[$d]) ? val('SELECT fruit FROM br_tokens WHERE user_id=? AND ref=? AND active=1',
            [$e['user_id'], token_ref($cycle, $plan['id'], $items[$d])]) : null;
        $days[] = ['day' => $d, 'date' => reading_date_of($s['first_date'], $s['weekdays'], $d),
            'total' => count($list), 'left' => count($left), 'next' => $left[0] ?? $list[0] ?? null,
            'fruit' => $fruit === null ? null : (int)$fruit];
    }
    // 읽으러 갈 곳: 오늘 분량이 남았으면 오늘, 다 읽었으면 못 읽은 첫 날
    $next = function ($d) use ($items, $marks) {
        foreach (day_items($items, $marks, $d) as $i) if (!$i['done']) return ['day' => $d, 'next' => $i];
        return null;
    };
    return ['id' => $s['id'], 'current' => $current, 'today' => $focus, 'days' => $days,
        'start' => $next($focus) ?? ($s['first_open'] ? $next($s['first_open']) : null),
        'late' => $s['behind'] && $s['first_open'] < $focus ? $next($s['first_open']) : null];
}
/** n 번째 읽는 날의 날짜 */
function reading_date_of($first, $mask, $n)
{
    $per = weekday_count($mask);
    $weeks = intdiv($n - 1, $per);
    $d = date_add_days($first, $weeks * 7);
    $left = $n - $weeks * $per;
    while (true) {
        if (is_reading_date($d, $mask) && --$left === 0) return $d;
        $d = date_add_days($d, 1);
    }
}

route('GET', '/game/summary', function () {
    migrate();
    return ['streak' => user_streak(uid()), 'tokens' => basket(uid())['total']];
});

route('GET', '/game/home', function () {
    migrate();
    $me = uid();
    $marks = user_marks($me);
    $mask = mask_rule($me);
    $dates = read_dates($me);
    $streak = current_streak($dates, $mask, today());
    $list = [];
    $found = [];
    foreach (user_enrollments($me) as $e) {
        $plan = plan_row($e['plan_id']);
        $s = enrollment_summary($e, $plan, $marks);
        $left = 0;
        $reading = $s['today_day'] >= 1 && $s['today_day'] <= $s['days'] && !$s['rest_today'];
        if ($reading) foreach (day_items(enrollment_items($e, $plan), $marks, $s['today_day']) as $i) $left += $i['done'] ? 0 : 1;
        $s['today_left'] = $left;
        $s['today_total'] = $reading ? count(enrollment_items($e, $plan)[$s['today_day']] ?? []) : 0;
        $s['reading_today'] = $reading;
        $list[] = with_group_stats($s);
        $found[$s['id']] = [$e, $plan, $s];
    }
    $pick = int_get('e');
    if (!isset($found[$pick])) {
        $pick = 0;
        foreach ($list as $s) if ($s['status'] === 'active') { $pick = $s['id']; break; }
        if (!$pick && $list) $pick = $list[0]['id'];
    }
    $path = $pick ? path_window($found[$pick][0], $found[$pick][1], $found[$pick][2], $marks, int_get('day')) : null;
    $gifts = rows('SELECT g.id, g.fruit, g.qty, g.message, u.name FROM br_gifts g LEFT JOIN br_users u ON u.id=g.from_user
        WHERE g.to_user=? AND g.seen_at IS NULL ORDER BY g.id LIMIT 20', [$me]);
    $thanks = rows('SELECT g.id, g.fruit, u.name FROM br_gifts g LEFT JOIN br_users u ON u.id=g.to_user
        WHERE g.from_user=? AND g.thanked_at IS NOT NULL AND g.thanks_seen_at IS NULL ORDER BY g.id LIMIT 20', [$me]);
    return ['today' => today(), 'streak' => $streak,
        // 끊긴 직전 연속일(지금 0일 때만)
        'broken' => !$streak && $dates ? current_streak($dates, $mask, $dates[0]) : 0,
        'read_today' => $dates && $dates[0] === today(), 'tokens' => basket($me)['total'],
        'enrollments' => $list, 'path' => $path, 'gifts' => $gifts, 'thanks' => $thanks, 'notice' => setting('notice', '')];
});

route('GET', '/game/streak', function () {
    migrate();
    $month = (string)($_GET['m'] ?? substr(today(), 0, 7));
    if (!valid_date("$month-01")) throw new ApiError('날짜를 확인하세요.', 422);
    $me = uid();
    $mask = mask_rule($me);
    $dates = read_dates($me);
    $streak = current_streak($dates, $mask, today());
    $days = [];
    foreach ($dates as $d) if (strncmp($d, $month, 7) === 0) $days[$d] = null;
    foreach (rows('SELECT earn_date, fruit FROM br_tokens WHERE user_id=? AND active=1 AND earn_date BETWEEN ? AND ? ORDER BY id',
        [$me, "$month-01", date('Y-m-t', strtotime("$month-01"))]) as $t) {
        if (array_key_exists($t['earn_date'], $days)) $days[$t['earn_date']] = (int)$t['fruit'];
    }
    return ['today' => today(), 'month' => $month, 'streak' => $streak, 'longest' => longest_streak($dates, $mask),
        'weekdays' => $mask['now'], 'days' => $days ?: new stdClass(),
        'next_bonus' => BR_BONUS_EVERY - $streak % BR_BONUS_EVERY, 'bonus_every' => BR_BONUS_EVERY];
});

route('GET', '/game/basket', function () {
    migrate();
    return basket(uid());
});

route('GET', '/game/together', function () {
    migrate();
    $me = uid();
    $groups = rows("SELECT g.id, g.name, g.week_goal FROM br_enrollments e JOIN br_groups g ON g.id=e.group_id
        WHERE e.user_id=? AND e.status<>'removed' GROUP BY g.id, g.name, g.week_goal ORDER BY MAX(e.id) DESC", [$me]);
    if (!$groups) return ['groups' => [], 'group' => null];
    $g = $groups[0];
    foreach ($groups as $x) if ((int)$x['id'] === int_get('g')) $g = $x;
    $list = rows("SELECT e.*, u.name, u.prefs FROM br_enrollments e JOIN br_users u ON u.id=e.user_id
        WHERE e.group_id=? AND e.status<>'removed' AND u.status='active' ORDER BY u.name, u.id, e.id", [$g['id']]);
    $since = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $members = $feed = $names = [];
    foreach ($list as $e) {
        $id = (int)$e['user_id'];
        $open = $id === $me || shows_activity($e);
        $plan = plan_row($e['plan_id']);
        $s = member_summary($e, $plan, load_marks($id));
        $last = val('SELECT MAX(read_at) FROM br_marks WHERE user_id=?', [$id]);
        $idle = $last ? days_between(substr($last, 0, 10), today()) : null;
        $todayLeft = 0;
        if (!$s['rest_today'] && isset($s['today_day']) && $s['today_day'] >= 1) {
            foreach (day_items(enrollment_items($e, $plan), load_marks($id), $s['today_day']) as $i) $todayLeft += $i['done'] ? 0 : 1;
        }
        if (!$open) $state = '';
        elseif (in_array($e['status'], ['done', 'archived'], true)) $state = 'finish';
        elseif ($s['today_day'] < 1) $state = 'before';
        elseif ($s['behind']) $state = 'behind';
        elseif ($s['rest_today']) $state = 'rest';
        else $state = $todayLeft ? 'wait' : 'done';
        // 보이지 않기로 한 회원은 이름만
        $members[$id] = ['id' => $id, 'name' => $e['name'], 'me' => $id === $me, 'state' => $state, 'behind' => $open ? $s['behind'] : 0,
            'percent' => $open ? $s['percent'] : null, 'streak' => $open ? user_streak($id) : null];
        if (!$open) continue;
        $names[$id] = $e['name'];
        if ($e['finished_at'] && $e['finished_at'] >= $since) {
            $feed[] = ['type' => 'finish', 'at' => $e['finished_at'], 'user' => $id, 'name' => $e['name']];
        }
        if ($idle !== null && $idle >= 3 && $e['status'] === 'active') {
            $feed[] = ['type' => 'idle', 'at' => substr($last, 0, 10) . ' 00:00:00', 'user' => $id, 'name' => $e['name'], 'days' => $idle];
        }
    }
    $week = 0;
    if ($members) {
        $ids = array_keys($members);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sunday = date_add_days(today(), -weekday_of(today()));
        $week = (int)val("SELECT COUNT(*) FROM br_tokens WHERE active=1 AND earn_date >= ? AND user_id IN ($in)", array_merge([$sunday], $ids));
        foreach (rows("SELECT user_id, streak, fruit, created_at FROM br_tokens WHERE kind='bonus' AND active=1 AND created_at >= ? AND user_id IN ($in)",
            array_merge([$since], $ids)) as $t) {
            if (isset($names[$t['user_id']])) $feed[] = ['type' => 'streak', 'at' => $t['created_at'], 'user' => (int)$t['user_id'],
                'name' => $names[$t['user_id']], 'days' => (int)$t['streak']];
        }
        foreach (rows("SELECT from_user, to_user, fruit, qty, created_at FROM br_gifts WHERE created_at >= ? AND from_user IN ($in) AND to_user IN ($in)
            ORDER BY id DESC LIMIT 30", array_merge([$since], $ids, $ids)) as $x) {
            if (isset($names[$x['from_user']], $names[$x['to_user']])) $feed[] = ['type' => 'gift', 'at' => $x['created_at'],
                'user' => (int)$x['from_user'], 'name' => $names[$x['from_user']], 'to' => $names[$x['to_user']], 'fruit' => (int)$x['fruit'], 'qty' => (int)$x['qty']];
        }
    }
    usort($feed, function ($a, $b) { return strcmp($b['at'], $a['at']); });
    return ['groups' => array_map(function ($x) { return ['id' => (int)$x['id'], 'name' => $x['name']]; }, $groups),
        'group' => ['id' => (int)$g['id'], 'name' => $g['name']],
        'members' => array_values($members),
        'week' => $week, 'goal' => (int)$g['week_goal'] ?: max(10, count($members) * 8),
        'feed' => array_slice($feed, 0, 30), 'now' => now()];
});

route('POST', '/gift', function () {
    migrate();
    $me = uid();
    $to = int_input('to');
    $fruit = int_input('fruit', -1);
    $qty = int_input('qty', 1);
    $msg = int_input('message');
    if ($to === $me) throw new ApiError('나에게는 보낼 수 없습니다.', 422);
    if ($fruit < 0 || $fruit >= BR_FRUITS || $qty < 1 || $qty > 99 || $msg < 0 || $msg >= BR_GIFT_MESSAGES) throw new ApiError('보낼 열매를 확인하세요.', 422);
    if (!val("SELECT 1 FROM br_users WHERE id=? AND status='active'", [$to]) || !share_group($me, $to)) {
        throw new ApiError('같은 공동 통독에 함께하는 사람에게만 보낼 수 있습니다.', 403);
    }
    db()->beginTransaction();
    row('SELECT id FROM br_users WHERE id=? FOR UPDATE', [$me]);
    if (basket($me)['have'][$fruit] < $qty) {
        db()->rollBack();
        throw new ApiError('가진 열매가 모자랍니다.', 422);
    }
    q('INSERT INTO br_gifts (from_user, to_user, fruit, qty, message, created_at) VALUES (?,?,?,?,?,?)', [$me, $to, $fruit, $qty, $msg, now()]);
    db()->commit();
    push_gift($me, $to, $qty);
    return basket($me);
});

route('POST', '/gift/seen', function () {
    migrate();
    $id = int_input('id');
    q('UPDATE br_gifts SET seen_at=? WHERE id=? AND to_user=? AND seen_at IS NULL', [now(), $id, uid()]);
    if (input('thank')) q('UPDATE br_gifts SET thanked_at=? WHERE id=? AND to_user=? AND thanked_at IS NULL', [now(), $id, uid()]);
});
route('POST', '/gift/thanks_seen', function () {
    migrate();
    q('UPDATE br_gifts SET thanks_seen_at=? WHERE id=? AND from_user=?', [now(), int_input('id'), uid()]);
});

// ---------- 시상 현황 ----------
route('GET', '/admin/awards', function () {
    migrate();
    $from = (string)($_GET['from'] ?? '') ?: substr(today(), 0, 8) . '01';
    $to = (string)($_GET['to'] ?? '') ?: today();
    if (!valid_date($from) || !valid_date($to) || $from > $to || days_between($from, $to) > 1100) throw new ApiError('기간을 확인하세요.', 422);
    $gid = int_get('group');
    $users = $gid
        ? rows("SELECT DISTINCT u.id, u.name, u.group_name FROM br_users u JOIN br_enrollments e ON e.user_id=u.id
                WHERE e.group_id=? AND e.status<>'removed' AND u.status='active'", [$gid])
        : rows("SELECT id, name, group_name FROM br_users WHERE status='active'");
    $span = [$from . ' 00:00:00', $to . ' 23:59:59'];
    $out = [];
    foreach ($users as $u) {
        $dates = array_column(rows('SELECT DISTINCT DATE(read_at) AS d FROM br_marks WHERE user_id=? AND read_at BETWEEN ? AND ?',
            array_merge([$u['id']], $span)), 'd');
        $out[] = ['id' => (int)$u['id'], 'name' => $u['name'], 'affiliation' => $u['group_name'],
            'earned' => (int)val('SELECT COUNT(*) FROM br_tokens WHERE user_id=? AND active=1 AND earn_date BETWEEN ? AND ?', [$u['id'], $from, $to]),
            'sent' => (int)val('SELECT COALESCE(SUM(qty),0) FROM br_gifts WHERE from_user=? AND created_at BETWEEN ? AND ?', array_merge([$u['id']], $span)),
            'received' => (int)val('SELECT COALESCE(SUM(qty),0) FROM br_gifts WHERE to_user=? AND created_at BETWEEN ? AND ?', array_merge([$u['id']], $span)),
            'streak' => longest_streak($dates, mask_rule($u['id'])), 'days' => count($dates)];
    }
    usort($out, function ($a, $b) { return [$b['earned'], $b['streak'], $a['name']] <=> [$a['earned'], $a['streak'], $b['name']]; });
    return ['from' => $from, 'to' => $to, 'rows' => $out, 'groups' => rows('SELECT id, name FROM br_groups ORDER BY (is_open>0) DESC, id DESC')];
}, 'admin');

// ---------- 캐릭터 그림 ----------
route('GET', '/character', function () {
    $mood = (string)($_GET['m'] ?? '');
    $file = in_array($mood, BR_MOODS, true) ? character_file($mood) : null;
    if (!$file) throw new ApiError('그림이 없습니다.', 404);
    session_write_close();
    header_remove('Pragma');
    header_remove('Expires');
    header('Cache-Control: private, max-age=31536000'); // 주소에 바뀐 시각이 붙는다
    header('Content-Type: image/' . pathinfo($file, PATHINFO_EXTENSION));
    readfile($file);
    return false;
});

route('POST', '/admin/character', function () {
    $mood = str_input('mood', 10);
    if (!in_array($mood, BR_MOODS, true)) throw new ApiError('없는 표정입니다.', 422);
    $dir = BR_DATA . '/characters';
    $raw = null;
    $ext = '';
    if (input('image') !== null) {
        if (!preg_match('~^data:image/(webp|png);base64,([A-Za-z0-9+/=]+)$~', (string)input('image'), $m)) throw new ApiError('PNG 또는 WebP 그림을 올려 주세요.', 422);
        $raw = base64_decode($m[2], true);
        $size = $raw === false ? false : @getimagesizefromstring($raw);
        if (!$size || strlen($raw) > 600 * 1024 || $size[0] > 1200 || $size[1] > 1200) throw new ApiError('그림이 너무 크거나 읽을 수 없습니다.', 422);
        $ext = $m[1];
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new ApiError('그림 폴더를 만들 수 없습니다.', 500);
    }
    foreach (['webp', 'png'] as $e) if (is_file("$dir/$mood.$e")) @unlink("$dir/$mood.$e");
    if ($raw !== null && file_put_contents("$dir/$mood.$ext", $raw) === false) throw new ApiError('그림을 저장하지 못했습니다.', 500);
    clearstatcache();
    return ['characters' => character_info()];
}, 'admin');
