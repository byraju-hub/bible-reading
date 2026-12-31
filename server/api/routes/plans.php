<?php

function plan_public(array $p)
{
    return ['id' => (int)$p['id'], 'slug' => $p['slug'], 'name' => $p['name'], 'description' => $p['description'],
        'kind' => $p['kind'], 'days' => (int)$p['days'], 'custom' => $p['created_by'] !== null && $p['slug'] === null,
        'mine' => (int)$p['created_by'] === uid()];
}
/** 볼 수 있는 통독표인지: 공개, 내가 만든 것, 내가 참여 중, 열린 공동 통독, 관리자 */
function visible_plan($id)
{
    $p = plan_row($id);
    if (!$p) throw new ApiError('없는 통독표입니다.', 404);
    if ($p['is_public'] || (int)$p['created_by'] === uid() || current_user()['role'] === 'admin'
        || val("SELECT 1 FROM br_enrollments WHERE user_id=? AND plan_id=? AND status NOT IN ('removed','archived') LIMIT 1", [uid(), $id])
        || val('SELECT 1 FROM br_groups WHERE plan_id=? AND is_open=1 LIMIT 1', [$id])) return $p;
    throw new ApiError('없는 통독표입니다.', 404);
}
function my_enrollment($id)
{
    $e = row("SELECT e.*, g.name AS group_name FROM br_enrollments e LEFT JOIN br_groups g ON g.id=e.group_id
              WHERE e.id=? AND e.user_id=? AND e.status NOT IN ('removed','archived')", [$id, uid()]);
    if (!$e) throw new ApiError('없는 통독입니다.', 404);
    return $e;
}

route('GET', '/plans', function () {
    $plans = rows('SELECT * FROM br_plans WHERE is_public=1 OR (created_by=? AND slug IS NULL AND is_public=0 AND hidden=0) ORDER BY (slug IS NULL AND is_public=0), sort, id', [uid()]);
    $groups = rows("SELECT g.id, g.name, g.description, g.start_date, g.plan_id, g.weekdays, g.pace, p.name AS plan_name, p.days,
                      (SELECT e.id FROM br_enrollments e WHERE e.group_id=g.id AND e.user_id=? AND e.status NOT IN ('removed','archived') LIMIT 1) AS enrollment_id
                    FROM br_groups g JOIN br_plans p ON p.id=g.plan_id WHERE g.is_open=1 ORDER BY g.start_date DESC, g.id DESC", [uid()]);
    $mine = [];
    foreach (user_enrollments(uid()) as $e) {
        $mine[] = with_group_stats(enrollment_summary($e, plan_row($e['plan_id']), user_marks(uid())));
    }
    foreach ($groups as &$g) $g += group_stats((int)$g['id']);
    unset($g);
    return ['plans' => array_map('plan_public', $plans), 'groups' => $groups, 'enrollments' => $mine];
});

route('GET', '/plans/show', function () {
    $eid = int_get('e');
    $e = $eid ? my_enrollment($eid) : null;
    $p = $e ? plan_row($e['plan_id']) : visible_plan(int_get('id'));
    $marks = $e ? user_marks(uid()) : [];
    $schedule = [];
    $items = $e ? enrollment_items($e, $p) : plan_items($p);
    $days = $e ? enrollment_days($e, $p) : (int)$p['days'];
    for ($d = 1; $d <= $days; $d++) {
        $list = [];
        foreach ($items[$d] ?? [] as $it) {
            $list[] = [$it[0], $it[1], $it[2] ?? 0, $it[3] ?? 0, $e && item_done($marks, $it) ? 1 : 0];
        }
        $schedule[] = $list;
    }
    return ['plan' => plan_public($p), 'schedule' => $schedule,
        'enrollment' => $e ? enrollment_summary($e, $p, $marks) : null];
});

route('POST', '/plans/custom', function () {
    if ((int)val('SELECT COUNT(*) FROM br_plans WHERE created_by=? AND slug IS NULL AND is_public=0 AND hidden=0', [uid()]) >= 20) {
        throw new ApiError('직접 만든 통독표는 20개까지입니다.', 422);
    }
    $scope = str_input('scope', 10);
    $map = ['all' => range(1, 66), 'ot' => range(1, 39), 'nt' => range(40, 66)];
    if ($scope === 'books') {
        $books = array_values(array_unique(array_filter(array_map('intval', (array)input('books', [])), function ($b) { return $b >= 1 && $b <= 66; })));
        sort($books);
    } else {
        $books = $map[$scope] ?? [];
    }
    if (!$books) throw new ApiError('읽을 범위를 고르세요.', 422);
    $units = chapter_units($books);
    $days = int_input('days');
    if ($days < 1 || $days > 1500) throw new ApiError('기간은 1~1500일입니다.', 422);
    if ($days > count($units)) throw new ApiError('고른 범위는 ' . count($units) . '장이라 기간을 ' . count($units) . '일 이하로 정해 주세요.', 422);
    $name = str_input('name', 60) ?: '내 통독표';
    db()->beginTransaction();
    q('INSERT INTO br_plans (name, description, kind, days, is_public, sort, created_by, created_at) VALUES (?,?,?,?,0,1000,?,?)',
        [$name, count($books) . '권 ' . count($units) . '장을 ' . $days . '일에', 'fixed', $days, uid(), now()]);
    $id = last_id();
    save_plan_items($id, split_by_verses($units, $days));
    db()->commit();
    return ['id' => $id];
});

route('POST', '/plans/delete', function () {
    $id = int_input('id');
    $p = row('SELECT * FROM br_plans WHERE id=? AND created_by=? AND slug IS NULL AND is_public=0', [$id, uid()]);
    if (!$p) throw new ApiError('지울 수 없는 통독표입니다.', 404);
    // 진행 기록이 남도록 감추기만 한다
    q('UPDATE br_plans SET hidden=1 WHERE id=?', [$id]);
});

route('POST', '/enroll', function () { return with_member(uid(), 'enroll_me'); });
function enroll_me()
{
    $gid = int_input('group_id');
    if ($gid) {
        $g = row('SELECT * FROM br_groups WHERE id=? AND is_open>0', [$gid]);
        $old = $g ? row('SELECT * FROM br_enrollments WHERE user_id=? AND group_id=? ORDER BY id DESC LIMIT 1', [uid(), $gid]) : null;
        // 비공개 방은 가입 링크의 코드가 있어야 한다(지금 참여 중인 회원과 관리자는 없어도 됨)
        $in = $old && $old['status'] !== 'removed';
        if (!$g || (!$in && current_user()['role'] !== 'admin' && !room_open($g, input('code')))) throw new ApiError('참여할 수 없는 공동 통독입니다.', 404);
        remember_mask(uid());
        if ($old) {
            // 나갔다가 다시 참여하면 읽은 기록을 이어서
            if (in_array($old['status'], ['removed', 'archived'], true)) q("UPDATE br_enrollments SET status='active', finished_at=NULL, plan_id=? WHERE id=?", [$g['plan_id'], $old['id']]);
            sync_statuses(uid());
            return ['id' => (int)$old['id']];
        }
        $planId = (int)$g['plan_id'];
        $start = $g['start_date'];
        $mask = (int)$g['weekdays'];
        $pace = $g['pace'];
    } else {
        [$mask, $pace] = weekday_input();
        $planId = (int)visible_plan(int_input('plan_id'))['id'];
        $start = str_input('start_date', 10) ?: today();
        if (!valid_date($start) || abs(days_between(today(), $start)) > 1500) throw new ApiError('시작일을 확인하세요.', 422);
        $dup = val("SELECT id FROM br_enrollments WHERE user_id=? AND plan_id=? AND group_id IS NULL AND status IN ('active','paused')", [uid(), $planId]);
        if ($dup) throw new ApiError('이미 진행 중인 통독표입니다.', 409);
    }
    if ((int)val("SELECT COUNT(*) FROM br_enrollments WHERE user_id=? AND status IN ('active','paused')", [uid()]) >= 10) {
        throw new ApiError('동시에 진행하는 통독은 10개까지입니다.', 422);
    }
    remember_mask(uid());
    q('INSERT INTO br_enrollments (user_id, plan_id, group_id, start_date, weekdays, pace, status, created_at) VALUES (?,?,?,?,?,?,?,?)',
        [uid(), $planId, $gid ?: null, $start, $mask, $pace, 'active', now()]);
    $id = last_id();
    sync_statuses(uid()); // 이미 다 읽은 범위면 바로 완주
    return ['id' => $id];
}

route('POST', '/enroll/update', function () {
    $e = my_enrollment(int_input('id'));
    $action = str_input('action', 20);
    remember_mask(uid());
    if ($action === 'pause' && $e['status'] === 'active') {
        if ($e['group_id']) throw new ApiError('공동 통독은 일시정지할 수 없습니다.', 422);
        q("UPDATE br_enrollments SET status='paused', paused_at=? WHERE id=?", [today(), $e['id']]);
    } elseif ($action === 'resume' && $e['status'] === 'paused') {
        $offset = (int)$e['day_offset'];
        if ($e['paused_at'] !== today()) {
            // 멈춘 날의 일차가 오늘(쉬는 날이면 다음 읽는 날)에 이어지도록
            $mask = (int)$e['weekdays'];
            $day = day_on($e, $e['paused_at']);
            if ($day > 0) {
                $k = is_reading_date(today(), $mask) ? $day : $day - 1;
                $offset = days_between($e['start_date'], reading_day_back(today(), $mask, $k));
            } else {
                $offset += max(0, days_between($e['paused_at'], today()));
            }
        }
        q("UPDATE br_enrollments SET status='active', paused_at=NULL, day_offset=? WHERE id=?", [$offset, $e['id']]);
        sync_statuses(uid()); // 멈춘 사이에 다 읽었으면 완주로
    } elseif ($action === 'reschedule' && $e['status'] === 'active') {
        if ($e['group_id']) throw new ApiError('공동 통독은 일정을 바꿀 수 없습니다.', 422);
        $s = enrollment_summary($e, plan_row($e['plan_id']), user_marks(uid()));
        if (!$s['first_open']) throw new ApiError('남은 일정이 없습니다.', 422);
        // 못 끝낸 첫 일차가 오늘(쉬는 날이면 다음 읽는 날)이 되도록
        $mask = (int)$e['weekdays'];
        $k = is_reading_date(today(), $mask) ? $s['first_open'] : $s['first_open'] - 1;
        $offset = days_between($e['start_date'], reading_day_back(today(), $mask, $k));
        q('UPDATE br_enrollments SET day_offset=? WHERE id=?', [$offset, $e['id']]);
    } elseif ($action === 'weekdays' && $e['status'] !== 'done') {
        if ($e['group_id']) throw new ApiError('공동 통독은 정해진 요일을 따릅니다.', 422);
        if ($e['status'] === 'paused') throw new ApiError('다시 시작한 뒤에 바꿀 수 있습니다.', 422);
        [$mask, $pace] = weekday_input();
        change_weekdays($e, plan_row($e['plan_id']), $mask, $pace);
        sync_statuses(uid());
    } elseif ($action === 'remove') {
        q("UPDATE br_enrollments SET status='removed' WHERE id=?", [$e['id']]);
    } else {
        throw new ApiError('지금은 할 수 없는 작업입니다.', 422);
    }
});
