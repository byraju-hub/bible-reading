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
}, 'admin');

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
    // 통합 로그인을 쓰면 정지·관리자·비밀번호는 raju-auth 가 정한다 (여기서 바꿔도 다음 접속 때 되돌려진다)
    if (function_exists('raju_enabled') && raju_enabled() && in_array($action, ['activate', 'block', 'role', 'reset'], true)) throw new ApiError('사용 정지, 관리자 지정, 비밀번호는 통합 로그인 관리 화면에서 바꿔 주세요.', 422);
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
        // 주고받은 선물은 상대의 열매 수가 달라지지 않도록 남긴다
        q('DELETE FROM br_tokens WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_cycles WHERE user_id=?', [$u['id']]);
        if (val("SHOW TABLES LIKE 'br\\_reads\\_v1'")) q('DELETE FROM br_reads_v1 WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_highlights WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_notes WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_enrollments WHERE user_id=?', [$u['id']]);
        q('DELETE FROM br_settings WHERE k=?', ['mask_log_' . $u['id']]);
        push_forget($u['id']);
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
            FROM br_groups g JOIN br_plans p ON p.id=g.plan_id ORDER BY (g.is_open>0) DESC, g.start_date DESC, g.id DESC"),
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
        // 방의 통독표를 바꾸기 전에 완주한 사람은 그때 읽은 통독표로 센다
        $s = member_summary($e, (int)$e['plan_id'] === (int)$plan['id'] ? $plan : plan_row($e['plan_id']), load_marks($e['user_id']));
        $last = val('SELECT MAX(read_at) FROM br_marks WHERE user_id=?', [$e['user_id']]);
        $members[] = ['finished' => in_array($e['status'], ['done', 'archived'], true), 'user_id' => (int)$e['user_id'], 'name' => $e['name'], 'affiliation' => $e['affiliation'],
            'percent' => $s['percent'], 'done' => $s['done'], 'behind' => $s['behind'], 'streak' => user_streak($e['user_id']),
            'last_read' => $last, 'idle_days' => $last ? days_between(substr($last, 0, 10), today()) : null];
    }
    $as = ['start_date' => $g['start_date'], 'day_offset' => 0, 'weekdays' => $g['weekdays'], 'pace' => $g['pace']];
    return ['group' => $g + ['code' => room_code($g['id'])], 'today_day' => day_on($as, today()), 'days' => enrollment_days($as, $plan), 'members' => $members];
}, 'admin');

route('POST', '/admin/group', function () {
    $id = int_input('id');
    if (str_input('action', 10) === 'delete') {
        db()->beginTransaction();
        // members=remove 면 읽는 중인 통독을 함께 정리한다. 완주한 통독과 읽은 기록은 언제나 남는다.
        // 그렇지 않으면 참여자의 통독을 개인 통독으로 남긴다.
        if (str_input('members', 10) === 'remove') {
            foreach (rows("SELECT DISTINCT user_id FROM br_enrollments WHERE group_id=? AND status IN ('active','paused')", [$id]) as $m) remember_mask($m['user_id']);
            q("UPDATE br_enrollments SET status='removed' WHERE group_id=? AND status IN ('active','paused')", [$id]);
        }
        q('UPDATE br_enrollments SET group_id=NULL WHERE group_id=?', [$id]);
        q('DELETE FROM br_groups WHERE id=?', [$id]);
        q('DELETE FROM br_settings WHERE k=?', ["group_avg_$id"]);
        db()->commit();
        return null;
    }
    if (str_input('action', 10) === 'plan') return change_group_plan($id, int_input('plan_id'));
    $name = str_input('name', 60);
    if ($name === '') throw new ApiError('이름을 입력하세요.', 422);
    $desc = str_input('description', 255);
    // 노출: 1 공개(목록에 보임) · 2 비공개(목록에는 안 보이고 링크·관리자 배정으로만) · 0 마감. 옛 true/false 도 받는다.
    // 고칠 때 보내지 않으면 지금 설정을 그대로 둔다.
    $v = input('is_open') ?? ($id ? (int)val('SELECT is_open FROM br_groups WHERE id=?', [$id]) : 1);
    $open = $v === true ? 1 : ($v === false ? 0 : max(0, min(2, (int)$v)));
    if ($id) {
        $goal = max(0, min(100000, int_input('week_goal', (int)val('SELECT week_goal FROM br_groups WHERE id=?', [$id]))));
        q('UPDATE br_groups SET name=?, description=?, is_open=?, week_goal=? WHERE id=?', [$name, $desc, $open, $goal, $id]);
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

/**
 * 통독방의 통독표를 바꾼다. 시작일·요일·읽은 기록·열매는 그대로이고 진도만 새 통독표로 다시 계산된다.
 * 이미 완주한(또는 보관한) 통독은 그때의 통독표 그대로 둔다.
 */
function change_group_plan($id, $planId)
{
    db()->beginTransaction();
    $g = row('SELECT * FROM br_groups WHERE id=? FOR UPDATE', [$id]);
    if (!$g) throw new ApiError('없는 공동 통독입니다.', 404);
    if (!val('SELECT 1 FROM br_plans WHERE id=? AND is_public=1', [$planId])) throw new ApiError('통독표를 고르세요.', 422);
    if ((int)$g['plan_id'] === $planId) throw new ApiError('지금 쓰고 있는 통독표입니다.', 422);
    q('UPDATE br_groups SET plan_id=? WHERE id=?', [$planId, $id]);
    $users = array_column(rows("SELECT DISTINCT user_id FROM br_enrollments WHERE group_id=? AND status IN ('active','paused')", [$id]), 'user_id');
    q("UPDATE br_enrollments SET plan_id=? WHERE group_id=? AND status IN ('active','paused','removed')", [$planId, $id]);
    q('DELETE FROM br_settings WHERE k=?', ["group_avg_$id"]);
    foreach ($users as $u) sync_statuses($u); // 새 통독표를 이미 다 읽었으면 바로 완주
    db()->commit();
    return ['changed' => count($users)];
}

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

// ---------- 통독방(공동 통독)에 회원 넣고 빼기 ----------

/** 회원을 공동 통독에 참여시킨다. 나갔거나 보관한 적이 있으면 읽은 기록을 이어서. 돌려주는 값: 'ok' | 'full' */
function add_to_group($userId, array $g)
{
    $old = row('SELECT * FROM br_enrollments WHERE user_id=? AND group_id=? ORDER BY id DESC LIMIT 1', [$userId, $g['id']]);
    remember_mask($userId);
    if ($old) {
        if (in_array($old['status'], ['removed', 'archived'], true)) q("UPDATE br_enrollments SET status='active', finished_at=NULL, plan_id=? WHERE id=?", [$g['plan_id'], $old['id']]);
    } else {
        if ((int)val("SELECT COUNT(*) FROM br_enrollments WHERE user_id=? AND status IN ('active','paused')", [$userId]) >= 10) return 'full';
        q('INSERT INTO br_enrollments (user_id, plan_id, group_id, start_date, weekdays, pace, status, created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$userId, $g['plan_id'], $g['id'], $g['start_date'], $g['weekdays'], $g['pace'], 'active', now()]);
    }
    sync_statuses($userId); // 이미 다 읽은 범위면 바로 완주
    return 'ok';
}

route('POST', '/admin/group/members', function () {
    $g = row('SELECT * FROM br_groups WHERE id=?', [int_input('id')]);
    if (!$g) throw new ApiError('없는 공동 통독입니다.', 404);
    $ids = function ($key) {
        $v = input($key, []);
        if (!is_array($v) || count($v) > 500) throw new ApiError('잘못된 요청입니다.', 400);
        return array_values(array_unique(array_filter(array_map('intval', $v))));
    };
    $added = 0;
    $skipped = [];
    foreach ($ids('add') as $userId) {
        $u = row('SELECT id, name, status FROM br_users WHERE id=?', [$userId]);
        if (!$u || $u['status'] !== 'active') { if ($u) $skipped[] = $u['name'] . '(승인 전·정지)'; continue; }
        if (with_member($userId, function () use ($userId, $g) { return add_to_group($userId, $g); }) === 'full') $skipped[] = $u['name'] . '(통독 10개 참여 중)';
        else $added++;
    }
    $removed = 0;
    foreach ($ids('remove') as $userId) {
        if (!val('SELECT 1 FROM br_enrollments WHERE group_id=? AND user_id=?', [$g['id'], $userId])) continue;
        $removed += with_member($userId, function () use ($userId, $g) {
            remember_mask($userId);
            return q("UPDATE br_enrollments SET status='removed' WHERE group_id=? AND user_id=? AND status<>'removed'", [$g['id'], $userId])->rowCount();
        });
    }
    return ['added' => $added, 'removed' => $removed, 'skipped' => $skipped];
}, 'admin');

/** 회원을 한 통독방에서 다른 통독방으로 옮긴다. 읽은 기록은 회원에게 속해서 그대로 이어진다. */
route('POST', '/admin/group/move', function () {
    $from = row('SELECT * FROM br_groups WHERE id=?', [int_input('from')]);
    $to = row('SELECT * FROM br_groups WHERE id=?', [int_input('to')]);
    if (!$from || !$to) throw new ApiError('없는 공동 통독입니다.', 404);
    if ($from['id'] === $to['id']) throw new ApiError('같은 통독방입니다.', 422);
    $list = input('users', []);
    if (!is_array($list) || !$list || count($list) > 500) throw new ApiError('옮길 회원을 고르세요.', 400);
    $moved = 0;
    $skipped = [];
    foreach (array_values(array_unique(array_filter(array_map('intval', $list)))) as $userId) {
        $u = row('SELECT id, name, status FROM br_users WHERE id=?', [$userId]);
        $inFrom = $u ? (int)val("SELECT COUNT(*) FROM br_enrollments WHERE group_id=? AND user_id=? AND status<>'removed'", [$from['id'], $userId]) : 0;
        if (!$u || !$inFrom) continue;
        if ($u['status'] !== 'active') { $skipped[] = $u['name'] . '(승인 전·정지)'; continue; }
        $done = with_member($userId, function () use ($userId, $from, $to) {
            $olds = rows("SELECT id, status FROM br_enrollments WHERE group_id=? AND user_id=? AND status<>'removed'", [$from['id'], $userId]);
            remember_mask($userId);
            q("UPDATE br_enrollments SET status='removed' WHERE group_id=? AND user_id=? AND status<>'removed'", [$from['id'], $userId]);
            $r = add_to_group($userId, $to);
            if ($r === 'full') foreach ($olds as $o) q('UPDATE br_enrollments SET status=? WHERE id=?', [$o['status'], $o['id']]);
            return $r;
        });
        if ($done === 'full') $skipped[] = $u['name'] . '(통독 10개 참여 중)';
        else $moved++;
    }
    return ['moved' => $moved, 'skipped' => $skipped];
}, 'admin');

/** 가입 링크가 보여 줄 통독방 안내. 비공개 방은 링크의 코드가 맞을 때만 */
route('GET', '/rooms/public', function () {
    $g = row('SELECT g.id, g.name, g.description, g.start_date, g.is_open, p.name AS plan_name FROM br_groups g JOIN br_plans p ON p.id=g.plan_id
              WHERE g.id=? AND g.is_open>0', [int_get('id')]);
    if (!$g || !room_open($g, $_GET['code'] ?? '')) throw new ApiError('참여할 수 없는 통독방입니다.', 404);
    return ['room' => ['id' => (int)$g['id'], 'name' => $g['name'], 'description' => $g['description'], 'plan_name' => $g['plan_name'], 'start_date' => $g['start_date']]];
}, 'public');
