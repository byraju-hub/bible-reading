<?php
// 통독 기록: "처음부터 다시 읽기"를 할 때 지금까지의 읽기를 한 번의 기록(언제부터 언제까지)으로 남긴다.
// 읽음 표시는 지우지 않고 그 기록 번호로 옮긴다(br_marks.cycle, 0 = 지금 읽는 중).

function user_cycles($userId)
{
    $out = [];
    $nth = 0;
    foreach (q('SELECT * FROM br_cycles WHERE user_id=? ORDER BY id', [$userId]) as $c) {
        $complete = (int)$c['chapters'] >= 1189;
        $out[] = ['id' => (int)$c['id'], 'from' => $c['from_date'], 'to' => $c['to_date'], 'chapters' => (int)$c['chapters'],
            'nth' => $complete ? ++$nth : 0, 'plans' => $c['plans']];
    }
    return array_reverse($out); // 최근 것부터
}
function completed_cycles($userId)
{
    return (int)val('SELECT COUNT(*) FROM br_cycles WHERE user_id=? AND chapters >= 1189', [$userId]);
}

/** 지금 읽는 중인 것의 기간: 처음 읽은 날 ~ 읽은 장이 마지막으로 늘어난 날. 읽은 것이 없으면 null */
function current_period($userId)
{
    $r = row('SELECT DATE(MIN(first_at)) AS f, DATE(MAX(first_at)) AS t FROM
        (SELECT MIN(read_at) AS first_at FROM br_marks WHERE user_id=? AND cycle=0 GROUP BY book, chapter) x', [$userId]);
    return $r && $r['f'] ? ['from' => $r['f'], 'to' => $r['t'], 'chapters' => count(read_chapters($userId))] : null;
}

route('POST', '/cycle/restart', function () {
    $uid = uid();
    db()->beginTransaction();
    // 두 번 눌러도 기록이 하나만 생기도록 회원 행을 잠근다
    row('SELECT id FROM br_users WHERE id=? FOR UPDATE', [$uid]);
    user_marks($uid, true);
    $p = current_period($uid);
    if (!$p) throw new ApiError('읽음 표시가 없어 새로 시작할 것이 없습니다.', 422);
    // 화면에서 확인한 뒤에 읽은 장이 바뀌었으면 다시 확인받는다
    if (int_input('chapters', -1) !== $p['chapters']) throw new ApiError('읽은 장 수가 바뀌었습니다. 화면을 새로 연 뒤 다시 해 주세요.', 409);
    $done = array_column(rows("SELECT DISTINCT p.name FROM br_enrollments e JOIN br_plans p ON p.id=e.plan_id
        WHERE e.user_id=? AND e.status='done' ORDER BY p.name", [$uid]), 'name');
    q('INSERT INTO br_cycles (user_id, from_date, to_date, chapters, plans, created_at) VALUES (?,?,?,?,?,?)',
        [$uid, $p['from'], $p['to'], $p['chapters'], mb_substr(implode(', ', $done), 0, 255), now()]);
    q('UPDATE br_marks SET cycle=? WHERE user_id=? AND cycle=0', [last_id(), $uid]);
    remember_mask($uid);
    // 완주한 통독은 보관한다(공동 통독 현황에는 완주로 남는다). 진행 중인 통독은 그대로 두고 표시만 비워진다.
    q("UPDATE br_enrollments SET status='archived' WHERE user_id=? AND status='done'", [$uid]);
    db()->commit();
    user_marks($uid, true);
    return ['cycles' => user_cycles($uid)];
});
