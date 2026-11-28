<?php
// 통독 진행 계산: 일차, 완료 여부, 밀린 날, 연속일.

/** 오늘이 몇 일차인지(시작 전이면 0 이하). 일시정지면 멈춘 날 기준. */
function day_number(array $e)
{
    $ref = $e['status'] === 'paused' && $e['paused_at'] ? $e['paused_at'] : today();
    return days_between($e['start_date'], $ref) - (int)$e['day_offset'] + 1;
}

/** [day => ["book-chapter" => true]] */
function enrollment_reads($enrollmentId)
{
    $out = [];
    foreach (q('SELECT day_no, book, chapter FROM br_reads WHERE enrollment_id=?', [$enrollmentId]) as $r) {
        $out[(int)$r['day_no']]["{$r['book']}-{$r['chapter']}"] = true;
    }
    return $out;
}

/**
 * 통독 요약. $e 는 br_enrollments 행, $plan 은 br_plans 행.
 * behind: 오늘 이전에 못 끝낸 날 수, first_open: 못 끝낸 첫 일차(모두 끝났으면 0)
 */
function enrollment_summary(array $e, array $plan, array $reads)
{
    $items = plan_items($plan);
    $days = (int)$plan['days'];
    $today = day_number($e);
    $total = $done = $behind = $firstOpen = 0;
    for ($d = 1; $d <= $days; $d++) {
        $list = $items[$d] ?? [];
        $n = 0;
        foreach ($list as $it) if (isset($reads[$d]["{$it[0]}-{$it[1]}"])) $n++;
        $total += count($list);
        $done += $n;
        if ($n < count($list)) {
            if (!$firstOpen) $firstOpen = $d;
            if ($d < $today) $behind++;
        }
    }
    return [
        'id' => (int)$e['id'], 'plan_id' => (int)$plan['id'], 'plan_name' => $plan['name'],
        'group_id' => $e['group_id'] ? (int)$e['group_id'] : null, 'group_name' => $e['group_name'] ?? null,
        'status' => $e['status'], 'start_date' => $e['start_date'], 'days' => $days,
        'today_day' => $today, 'total' => $total, 'done' => $done,
        // 소수 한 자리로 내림(1년 통독의 첫날도 0%로 보이지 않게)
        'percent' => $total ? floor($done * 1000 / $total) / 10 : 0,
        'behind' => $behind, 'first_open' => $firstOpen,
    ];
}

/** 하루 항목 + 완료 표시 */
function day_items(array $plan, array $reads, $day)
{
    $out = [];
    foreach (plan_items($plan)[$day] ?? [] as $it) {
        $out[] = ['book' => $it[0], 'chapter' => $it[1], 'v_from' => $it[2], 'v_to' => $it[3], 'label' => $it[4],
            'done' => isset($reads[$day]["{$it[0]}-{$it[1]}"])];
    }
    return $out;
}

/** 읽은 날짜(내림차순) → 연속일. 오늘 아직 안 읽었으면 어제까지의 연속을 보여 준다. */
function streak_from_dates(array $datesDesc)
{
    if (!$datesDesc) return 0;
    $gap = days_between($datesDesc[0], today());
    if ($gap > 1) return 0;
    $n = 1;
    for ($i = 1; $i < count($datesDesc); $i++) {
        if (days_between($datesDesc[$i], $datesDesc[$i - 1]) !== 1) break;
        $n++;
    }
    return $n;
}

function user_stats($userId)
{
    $dates = array_column(rows('SELECT DISTINCT DATE(read_at) AS d FROM br_reads WHERE user_id=? ORDER BY d DESC', [$userId]), 'd');
    return [
        'chapters' => (int)val('SELECT COUNT(DISTINCT book, chapter) FROM br_reads WHERE user_id=?', [$userId]),
        'reads' => (int)val('SELECT COUNT(*) FROM br_reads WHERE user_id=?', [$userId]),
        'days' => count($dates),
        'streak' => streak_from_dates($dates),
    ];
}

/** 회원의 통독 목록(지운 것 제외) + 계산 */
function user_enrollments($userId)
{
    return rows("SELECT e.*, g.name AS group_name FROM br_enrollments e LEFT JOIN br_groups g ON g.id = e.group_id
                 WHERE e.user_id=? AND e.status <> 'removed' ORDER BY FIELD(e.status,'active','paused','done'), e.id DESC", [$userId]);
}
function plan_row($id) { return row('SELECT * FROM br_plans WHERE id=?', [$id]); }
