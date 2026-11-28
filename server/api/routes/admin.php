<?php

function admin_target($id)
{
    $u = row('SELECT * FROM br_users WHERE id=?', [$id]);
    if (!$u) throw new ApiError('없는 회원입니다.', 404);
    return $u;
}
function member_progress($userId)
{
    $list = [];
    foreach (user_enrollments($userId) as $e) $list[] = enrollment_summary($e, plan_row($e['plan_id']), user_marks($userId));
    return $list;
}

route('GET', '/admin/stats', function () {
    $week = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $daily = [];
    for ($i = 6; $i >= 0; $i--) $daily[date('Y-m-d', strtotime("-$i days"))] = ['chapters' => 0, 'users' => 0];
    foreach (q('SELECT DATE(read_at) AS d, COUNT(*) AS n, COUNT(DISTINCT user_id) AS u FROM br_marks WHERE read_at >= ? GROUP BY DATE(read_at)', [$week]) as $r) {
        $daily[$r['d']] = ['chapters' => (int)$r['n'], 'users' => (int)$r['u']];
    }
    return [
        'members' => (int)val("SELECT COUNT(*) FROM br_users WHERE status='active'"),
        'pending' => (int)val("SELECT COUNT(*) FROM br_users WHERE status='pending'"),
        'today_readers' => (int)val('SELECT COUNT(DISTINCT user_id) FROM br_marks WHERE read_at >= ?', [today() . ' 00:00:00']),
        'week_chapters' => array_sum(array_column($daily, 'chapters')),
        'daily' => $daily,
        'plans' => rows("SELECT p.name, COUNT(*) AS n FROM br_enrollments e JOIN br_plans p ON p.id=e.plan_id
                         WHERE e.status IN ('active','paused') GROUP BY p.id, p.name ORDER BY n DESC, p.name"),
    ];
});

route('GET', '/admin/users', function () {
    return ['users' => rows("SELECT u.id, u.username, u.name, u.email, u.group_name, u.role, u.status, u.created_at, u.last_login_at,
        (SELECT MAX(read_at) FROM br_marks r WHERE r.user_id=u.id) AS last_read,
        (SELECT COUNT(DISTINCT book, chapter) FROM br_marks r WHERE r.user_id=u.id AND r.cycle=0) AS chapters
        FROM br_users u ORDER BY FIELD(u.status,'pending','active','blocked'), u.name, u.id")];
}, 'admin');

route('GET', '/admin/user', function () {
    $u = admin_target(int_get('id'));
    return ['user' => public_user($u) + ['status' => $u['status']], 'stats' => user_stats($u['id']), 'enrollments' => member_progress($u['id']), 'cycles' => user_cycles($u['id'])];
}, 'admin');

route('POST', '/admin/user', function () {
    $u = admin_target(int_input('id'));
    $action = str_input('action', 20);
    $self = (int)$u['id'] === uid();
    if ($action === 'activate') {
        q("UPDATE br_users SET status='active' WHERE id=?", [$u['id']]);
    } elseif ($action === 'block') {
        if ($self) throw new ApiError('자기 계정은 정지할 수 없습니다.', 422);
        q("UPDATE br_users SET status='blocked', session_epoch=session_epoch+1 WHERE id=?", [$u['id']]);
    } elseif ($action === 'role') {
        if ($self) throw new ApiError('자기 역할은 바꿀 수 없습니다.', 422);
        $role = str_input('role', 10);
        if (!in_array($role, ['admin', 'member'], true)) throw new ApiError('잘못된 역할입니다.', 422);
        q('UPDATE br_users SET role=? WHERE id=?', [$role, $u['id']]);
    } elseif ($action === 'reset') {
        if ($self) throw new ApiError('자기 비밀번호는 내 정보에서 바꾸세요.', 422);
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $pw = '';
        for ($i = 0; $i < 10; $i++) $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        q('UPDATE br_users SET password_hash=?, session_epoch=session_epoch+1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        q("DELETE FROM br_attempts WHERE kind='login' AND k LIKE ?", ['%|' . addcslashes($u['username'], '%_\\')]);
        return ['password' => $pw];
    } elseif ($action === 'delete') {
        if ($self) throw new ApiError('자기 계정은 지울 수 없습니다.', 422);
        db()->beginTransaction();
        q('DELETE FROM br_marks WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_cycles WHERE user_id=?', [$u['id']]);
        if (val("SHOW TABLES LIKE 'br\\_reads\\_v1'")) q('DELETE FROM br_reads_v1 WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_highlights WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_notes WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_enrollments WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_users WHERE id=?', [$u['id']]);
        db()->commit();
    } else {
        throw new ApiError('알 수 없는 작업입니다.', 422);
    }
}, 'admin');

route('GET', '/admin/groups', function () {
    return [
        'groups' => rows("SELECT g.*, p.name AS plan_name, p.days,
            (SELECT COUNT(*) FROM br_enrollments e WHERE e.group_id=g.id AND e.status<>'removed') AS members
            FROM br_groups g JOIN br_plans p ON p.id=g.plan_id ORDER BY g.is_open DESC, g.start_date DESC, g.id DESC"),
        'plans' => rows('SELECT id, name, days FROM br_plans WHERE is_public=1 ORDER BY sort, id'),
    ];
}, 'admin');

route('GET', '/admin/group', function () {
    $g = row('SELECT g.*, p.name AS plan_name FROM br_groups g JOIN br_plans p ON p.id=g.plan_id WHERE g.id=?', [int_get('id')]);
    if (!$g) throw new ApiError('없는 공동 통독입니다.', 404);
    $plan = plan_row($g['plan_id']);
    $members = [];
    $list = rows("SELECT e.*, u.name, u.group_name AS affiliation FROM br_enrollments e JOIN br_users u ON u.id=e.user_id
                  WHERE e.group_id=? AND e.status<>'removed' ORDER BY u.group_name, u.name", [$g['id']]);
    foreach ($list as $e) {
        $s = enrollment_summary($e, $plan, user_marks($e['user_id']));
        $last = val('SELECT MAX(read_at) FROM br_marks WHERE user_id=?', [$e['user_id']]);
        $dates = array_column(rows('SELECT DISTINCT DATE(read_at) AS d FROM br_marks WHERE user_id=? ORDER BY d DESC', [$e['user_id']]), 'd');
        // 보관한 통독은 완주한 것
        if ($e['status'] === 'archived') $s = ['percent' => 100, 'done' => $s['total'], 'behind' => 0] + $s;
        $members[] = ['finished' => in_array($e['status'], ['done', 'archived'], true), 'user_id' => (int)$e['user_id'], 'name' => $e['name'], 'affiliation' => $e['affiliation'],
            'percent' => $s['percent'], 'done' => $s['done'], 'behind' => $s['behind'], 'streak' => streak_from_dates($dates),
            'last_read' => $last, 'idle_days' => $last ? days_between(substr($last, 0, 10), today()) : null];
    }
    $as = ['start_date' => $g['start_date'], 'day_offset' => 0, 'weekdays' => $g['weekdays'], 'pace' => $g['pace']];
    return ['group' => $g, 'today_day' => day_on($as, today()), 'days' => enrollment_days($as, $plan), 'members' => $members];
}, 'admin');

route('POST', '/admin/group', function () {
    $id = int_input('id');
    if (str_input('action', 10) === 'delete') {
        // 참여자의 통독은 개인 통독으로 남긴다
        q('UPDATE br_enrollments SET group_id=NULL WHERE group_id=?', [$id]);
        q('DELETE FROM br_groups WHERE id=?', [$id]);
        return null;
    }
    $name = str_input('name', 60);
    if ($name === '') throw new ApiError('이름을 입력하세요.', 422);
    $desc = str_input('description', 255);
    $open = input('is_open', true) ? 1 : 0;
    if ($id) {
        q('UPDATE br_groups SET name=?, description=?, is_open=? WHERE id=?', [$name, $desc, $open, $id]);
        return ['id' => $id];
    }
    $planId = int_input('plan_id');
    if (!val('SELECT 1 FROM br_plans WHERE id=? AND is_public=1', [$planId])) throw new ApiError('통독표를 고르세요.', 422);
    $start = str_input('start_date', 10);
    if (!valid_date($start)) throw new ApiError('시작일을 확인하세요.', 422);
    [$mask, $pace] = weekday_input();
    q('INSERT INTO br_groups (name, plan_id, start_date, weekdays, pace, description, is_open, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [$name, $planId, $start, $mask, $pace, $desc, $open, uid(), now()]);
    return ['id' => last_id()];
}, 'admin');

route('GET', '/admin/plans', function () {
    return ['plans' => rows("SELECT p.id, p.slug, p.name, p.description, p.days, p.kind, p.is_public, p.sort,
        (SELECT COUNT(*) FROM br_enrollments e WHERE e.plan_id=p.id AND e.status<>'removed') AS members,
        (SELECT COUNT(*) FROM br_groups g WHERE g.plan_id=p.id) AS group_count
        FROM br_plans p WHERE p.slug IS NOT NULL OR p.is_public=1 OR p.created_by IN (SELECT id FROM br_users WHERE role='admin') AND p.hidden=0
        ORDER BY p.sort, p.id")];
}, 'admin');

route('POST', '/admin/plan', function () {
    $p = plan_row(int_input('id'));
    if (!$p) throw new ApiError('없는 통독표입니다.', 404);
    $name = str_input('name', 60) ?: $p['name'];
    $desc = input('description') === null ? $p['description'] : str_input('description', 255);
    q('UPDATE br_plans SET name=?, description=?, is_public=?, sort=? WHERE id=?',
        [$name, $desc, input('is_public', $p['is_public']) ? 1 : 0, int_input('sort', (int)$p['sort']), $p['id']]);
}, 'admin');

route('POST', '/admin/plan/upload', function () {
    $name = str_input('name', 60);
    if ($name === '') throw new ApiError('통독표 이름을 입력하세요.', 422);
    $csv = (string)input('csv', '');
    if (strlen($csv) > 1024 * 1024) throw new ApiError('파일이 너무 큽니다(1MB 이하).', 422);
    [$days, $items] = parse_plan_csv($csv);
    db()->beginTransaction();
    q('INSERT INTO br_plans (name, description, kind, days, is_public, sort, created_by, created_at) VALUES (?,?,?,?,1,500,?,?)',
        [$name, str_input('description', 255), 'fixed', $days, uid(), now()]);
    $id = last_id();
    save_plan_items($id, $items);
    db()->commit();
    return ['id' => $id, 'days' => $days];
}, 'admin');

route('GET', '/admin/settings', function () { return site_info(); }, 'admin');

route('POST', '/admin/settings', function () {
    $mode = str_input('join_mode', 10);
    if (!in_array($mode, ['open', 'approve', 'closed'], true)) throw new ApiError('가입 방식을 고르세요.', 422);
    set_setting('site_name', str_input('site_name', 40) ?: '성경통독');
    set_setting('join_mode', $mode);
    set_setting('notice', str_input('notice', 200));
    return site_info();
}, 'admin');
