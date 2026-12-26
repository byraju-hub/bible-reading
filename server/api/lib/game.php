<?php
// 캐릭터 버전: 연속 기록, 과일 열매(토큰), 캐릭터 그림.
// 열매는 어느 화면 버전을 쓰든 쌓인다. 하루 분량(통독표의 한 일차)을 오후 2시 전에 마치면 2개,
// 그 뒤 자정까지는 1개(열매를 받는 분량은 하루 3일치까지), 7일 연속이 될 때마다 보너스 1개.
// 읽음을 취소하면 회수하고, 다시 마치면 처음 받은 열매가 그 개수대로 돌아온다.

define('BR_FRUITS', 9);          // 성령의 열매 9가지 (0~8)
define('BR_DAY_TOKEN_CAP', 3);   // 하루에 열매를 받는 최대 분량(일차) 수
define('BR_EARLY_BEFORE', '14:00:00'); // 이 시각 전에 마치면 덤 1개(사이트 시간대)
define('BR_BONUS_EVERY', 7);
define('BR_GIFT_MESSAGES', 4);
define('BR_MOODS', ['point', 'peek', 'wait', 'rocket', 'crown', 'love', 'shock', 'cry', 'wonder']);

// ---------- 연속 기록 ----------

/** 읽는 요일: 진행 중인 통독 가운데 하나라도 읽는 요일. 통독이 없으면 매일 */
function reading_mask($userId)
{
    return plan_mask($userId) ?: BR_ALL_DAYS;
}
/** 통독이 없으면 0, 있으면 지금 읽는 요일 */
function plan_mask($userId)
{
    $mask = 0;
    foreach (rows("SELECT weekdays FROM br_enrollments WHERE user_id=? AND status IN ('active','done')", [$userId]) as $e) $mask |= (int)$e['weekdays'];
    return $mask;
}
function mask_log($userId) { return json_decode(setting("mask_log_$userId", '[]'), true) ?: []; }
/**
 * 참여·탈퇴·옮기기·요일 변경처럼 읽는 요일이 달라질 수 있는 일을 하기 "전에" 부른다.
 * 지금까지의 요일을 [이 날짜 전까지, 요일]로 적어 두어, 지난 쉬는 날이 나중에 빠진 날로 바뀌지 않게 한다.
 */
function remember_mask($userId)
{
    $log = mask_log($userId);
    $last = count($log) - 1;
    // 오늘 이미 적었으면 어제까지의 요일은 그대로(통독이 없었다고 적힌 날은 첫 통독의 요일로 채운다)
    if ($last >= 0 && $log[$last][0] >= today() && $log[$last][1]) return;
    $mask = plan_mask($userId);
    if ($last >= 0 && $log[$last][0] >= today()) $log[$last][1] = $mask;
    elseif ($last >= 0 && $log[$last][1] === $mask) $log[$last][0] = today();
    else $log[] = [today(), $mask];
    set_setting("mask_log_$userId", json_encode(array_slice($log, -60)));
}
/** 연속일 계산에 쓰는 요일 규칙: 지난 기간별 요일 + 지금 요일 */
function mask_rule($userId) { return ['log' => mask_log($userId), 'now' => reading_mask($userId)]; }
/** 그날이 읽는 날이었는지. $mask 는 요일 값이나 mask_rule() */
function was_reading_date($date, $mask)
{
    if (!is_array($mask)) return is_reading_date($date, $mask);
    // 통독이 없던 기간(0)은 그다음 요일을 따른다
    foreach ($mask['log'] as [$until, $m]) if ($date < $until && $m) return is_reading_date($date, $m);
    return is_reading_date($date, $mask['now']);
}
/** 읽은 날짜(최근 것부터). 지난 통독 기록도 포함 */
function read_dates($userId)
{
    return array_column(rows('SELECT DISTINCT DATE(read_at) AS d FROM br_marks WHERE user_id=? ORDER BY d DESC', [$userId]), 'd');
}
/** $end 에서 끝나는 연속일. 쉬는 요일은 건너뛰고, $end 날 아직 안 읽었으면 전날까지 */
function current_streak(array $datesDesc, $mask, $end)
{
    if (!$datesDesc) return 0;
    $read = array_flip($datesDesc);
    $first = end($datesDesc);
    $d = isset($read[$end]) ? $end : date_add_days($end, -1);
    $n = 0;
    while ($d >= $first) {
        if (isset($read[$d])) $n++;
        elseif (was_reading_date($d, $mask)) break;
        $d = date_add_days($d, -1);
    }
    return $n;
}
/** 기간 안의 가장 긴 연속일 */
function longest_streak(array $dates, $mask)
{
    if (!$dates) return 0;
    $read = array_flip($dates);
    $last = max($dates);
    $best = $run = 0;
    for ($d = min($dates); $d <= $last; $d = date_add_days($d, 1)) {
        if (isset($read[$d])) $best = max($best, ++$run);
        elseif (was_reading_date($d, $mask)) $run = 0;
    }
    return $best;
}
function user_streak($userId) { return current_streak(read_dates($userId), mask_rule($userId), today()); }

// ---------- 열매 ----------

/** 지금 몇 번째 통독 기록 중인지: 처음부터 다시 읽으면 같은 분량에서 다시 받을 수 있다 */
function token_cycle($userId) { return (int)val('SELECT COUNT(*) FROM br_cycles WHERE user_id=?', [$userId]); }
function items_text(array $items)
{
    return implode(',', array_map(function ($it) { return "{$it[0]}.{$it[1]}.{$it[5]}.{$it[2]}.{$it[3]}"; }, $items));
}
function token_ref($cycle, $planId, array $items) { return "c$cycle:" . md5($planId . '|' . items_text($items)); }
function all_done(array $marks, array $items)
{
    foreach ($items as $it) if (!item_done($marks, $it)) return false;
    return (bool)$items;
}
function day_tokens_on($userId, $date)
{
    return (int)val("SELECT COUNT(*) FROM br_tokens WHERE user_id=? AND kind='day' AND active=1 AND earn_date=?", [$userId, $date]);
}
function fruit_kinds($userId) { return (int)val('SELECT COUNT(DISTINCT fruit) FROM br_tokens WHERE user_id=? AND active=1', [$userId]); }

/** 새 열매를 주거나 회수했던 것을 되돌린다. 돌려주는 값: 받은 열매 번호, 이미 있으면 null */
function give_token($userId, $ref, $kind, $items, $cycle, $streak = 0)
{
    $old = row('SELECT * FROM br_tokens WHERE user_id=? AND ref=?', [$userId, $ref]);
    if ($old) {
        if ($old['active']) return null;
        q('UPDATE br_tokens SET active=1, earn_date=?, created_at=?, streak=? WHERE id=?', [today(), now(), $streak, $old['id']]);
        return (int)$old['fruit'];
    }
    $fruit = random_int(0, BR_FRUITS - 1);
    q('INSERT INTO br_tokens (user_id, fruit, kind, ref, cycle, items, streak, active, earn_date, created_at) VALUES (?,?,?,?,?,?,?,1,?,?)',
        [$userId, $fruit, $kind, $ref, $cycle, $items, $streak, today(), now()]);
    return $fruit;
}

/**
 * 읽음 표시가 바뀐 뒤 열매를 정산한다. $before 는 바꾸기 전의 읽음 표시.
 * 돌려주는 값: earned(받은 열매), capped(하루 한도에 걸림), collected(9가지를 처음 모두 모음)
 */
function settle_tokens($userId, $book, $ch, array $before)
{
    db()->beginTransaction();
    row('SELECT id FROM br_users WHERE id=? FOR UPDATE', [$userId]); // 동시에 눌러도 한 번만
    $after = load_marks($userId);
    $cycle = token_cycle($userId);
    $kindsBefore = fruit_kinds($userId);
    // 1) 더는 다 읽은 상태가 아닌 일차의 열매는 회수
    foreach (rows("SELECT id, items FROM br_tokens WHERE user_id=? AND kind IN ('day','early') AND active=1 AND cycle=?", [$userId, $cycle]) as $t) {
        $items = array_map(function ($s) {
            [$b, $c, $r, $f, $z] = array_map('intval', explode('.', $s));
            return [$b, $c, $f, $z, '', $r];
        }, explode(',', $t['items']));
        if (!all_done($after, $items)) q('UPDATE br_tokens SET active=0 WHERE id=?', [$t['id']]);
    }
    // 2) 이번에 다 읽게 된 일차마다 1개, 이른 시각이면 덤 1개
    $earned = [];
    $capped = false;
    foreach (rows("SELECT * FROM br_enrollments WHERE user_id=? AND status IN ('active','paused','done')", [$userId]) as $e) {
        $plan = plan_row($e['plan_id']);
        foreach (enrollment_items($e, $plan) as $items) {
            $touches = false;
            foreach ($items as $it) if ($it[0] === $book && $it[1] === $ch) { $touches = true; break; }
            if (!$touches || !all_done($after, $items) || all_done($before, $items)) continue;
            $ref = token_ref($cycle, $plan['id'], $items);
            if (val('SELECT active FROM br_tokens WHERE user_id=? AND ref=?', [$userId, $ref])) continue;
            if (day_tokens_on($userId, today()) >= BR_DAY_TOKEN_CAP) { $capped = true; continue; }
            // 다시 마친 분량은 지금 시각과 상관없이 처음 받은 개수대로
            $again = (bool)val('SELECT 1 FROM br_tokens WHERE user_id=? AND ref=?', [$userId, $ref]);
            $early = $again ? (bool)val('SELECT 1 FROM br_tokens WHERE user_id=? AND ref=?', [$userId, "$ref:2"])
                : substr(now(), 11) < BR_EARLY_BEFORE;
            foreach ($early ? ['day' => $ref, 'early' => "$ref:2"] : ['day' => $ref] as $kind => $r) {
                $fruit = give_token($userId, $r, $kind, items_text($items), $cycle);
                if ($fruit !== null) $earned[] = ['fruit' => $fruit, 'kind' => $kind];
            }
        }
    }
    // 3) 연속 보너스: 오늘 받은 일차 열매가 있어야 한다
    $bonusRef = 'bonus:' . today();
    if (!day_tokens_on($userId, today())) {
        q('UPDATE br_tokens SET active=0 WHERE user_id=? AND ref=?', [$userId, $bonusRef]);
    } elseif ($earned) {
        $streak = user_streak($userId);
        if ($streak && $streak % BR_BONUS_EVERY === 0) {
            $fruit = give_token($userId, $bonusRef, 'bonus', '', $cycle, $streak);
            if ($fruit !== null) $earned[] = ['fruit' => $fruit, 'kind' => 'bonus'];
        }
    }
    $collected = $kindsBefore < BR_FRUITS && fruit_kinds($userId) === BR_FRUITS;
    db()->commit();
    return ['earned' => $earned, 'capped' => $capped, 'collected' => $collected];
}

/** 열매별 모은 수·선물한 수·받은 수·지금 가진 수 */
function basket($userId)
{
    $zero = array_fill(0, BR_FRUITS, 0);
    $sum = function ($sql) use ($userId, $zero) {
        $out = $zero;
        foreach (rows($sql, [$userId]) as $r) $out[(int)$r['fruit']] = (int)$r['n'];
        return $out;
    };
    $earned = $sum('SELECT fruit, COUNT(*) AS n FROM br_tokens WHERE user_id=? AND active=1 GROUP BY fruit');
    $sent = $sum('SELECT fruit, SUM(qty) AS n FROM br_gifts WHERE from_user=? GROUP BY fruit');
    $received = $sum('SELECT fruit, SUM(qty) AS n FROM br_gifts WHERE to_user=? GROUP BY fruit');
    $have = [];
    // 선물한 뒤에 읽음을 취소하면 계산상 모자랄 수 있다. 화면에는 0 으로.
    for ($i = 0; $i < BR_FRUITS; $i++) $have[$i] = max(0, $earned[$i] + $received[$i] - $sent[$i]);
    return ['have' => $have, 'total' => array_sum($have),
        'earned' => array_sum($earned), 'sent' => array_sum($sent), 'received' => array_sum($received)];
}

/** 두 회원이 함께 참여하는 공동 통독이 있는지 */
function share_group($a, $b)
{
    return (bool)val("SELECT 1 FROM br_enrollments x JOIN br_enrollments y ON y.group_id = x.group_id
        WHERE x.user_id=? AND y.user_id=? AND x.status<>'removed' AND y.status<>'removed' LIMIT 1", [$a, $b]);
}

// ---------- 캐릭터 그림 ----------
// 그림은 저장소에 넣지 않고 서버 data/characters/ 에만 둔다. 없으면 화면의 기본 그림을 쓴다.

function character_file($mood)
{
    foreach (['webp', 'png'] as $ext) {
        $f = BR_DATA . "/characters/$mood.$ext";
        if (is_file($f)) return $f;
    }
    return null;
}
/** [표정 => 바뀐 시각] */
function character_info()
{
    $out = [];
    foreach (BR_MOODS as $m) if ($f = character_file($m)) $out[$m] = filemtime($f);
    return $out ?: new stdClass();
}
