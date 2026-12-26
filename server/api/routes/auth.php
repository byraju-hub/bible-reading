<?php

function public_user(array $u)
{
    $prefs = json_decode($u['prefs'] ?: '{}', true);
    return ['id' => (int)$u['id'], 'username' => $u['username'], 'name' => $u['name'], 'email' => $u['email'],
        'group_name' => $u['group_name'], 'role' => $u['role'], 'prefs' => $prefs ?: new stdClass()];
}
function site_info()
{
    $site = ['site_name' => setting('site_name', '성경통독'), 'join_mode' => setting('join_mode', 'open'), 'notice' => setting('notice', '')];
    // 교회 홈페이지로 가는 링크: 설정 home_url 이 있으면 그 주소, 통합 로그인(raju-auth)을 쓰면 같은 사이트의 첫 화면
    $home = trim((string)setting('home_url', ''));
    if ($home !== '' || raju_enabled()) $site['home_url'] = $home !== '' ? $home : '/';
    // 통합 로그인(raju-auth)을 쓰면 로그인·가입·비밀번호는 그쪽에서 한다
    if (raju_enabled()) {
        $site['raju'] = ['login_url' => 'api/index.php?r=/auth/sso', 'logout_url' => raju_client()->logoutUrl(), 'account_url' => raju_client()->homeUrl(), 'admin_url' => raju_client()->homeUrl() . 'admin'];
    }
    return $site;
}
function check_password_rule($pw)
{
    if (mb_strlen($pw) < 8) throw new ApiError('비밀번호는 8자 이상이어야 합니다.', 422);
    if (strlen($pw) > 72) throw new ApiError('비밀번호가 너무 깁니다.', 422);
}
function login_session(array $u, $remember)
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['epoch'] = (int)$u['session_epoch'];
    $_SESSION['remember'] = (bool)$remember;
    $_SESSION['refreshed'] = today();
    setcookie('br_sid', session_id(), session_cookie($remember ? BR_REMEMBER_DAYS * 86400 : 0));
    q('UPDATE br_users SET last_login_at=? WHERE id=?', [now(), $u['id']]);
}
function client_ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45); }
/** 10분 안에 같은 조건의 시도가 많으면 막는다 */
function too_many($kind, $key, $limit)
{
    $since = date('Y-m-d H:i:s', time() - 600);
    return (int)val('SELECT COUNT(*) FROM br_attempts WHERE kind=? AND k=? AND at > ?', [$kind, $key, $since]) >= $limit;
}
function add_attempt($kind, $key)
{
    q('INSERT INTO br_attempts (kind, k, at) VALUES (?,?,?)', [$kind, mb_substr($key, 0, 100), now()]);
    if (random_int(1, 50) === 1) q('DELETE FROM br_attempts WHERE at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

route('GET', '/auth/me', function () {
    migrate();
    $u = current_user();
    return ['user' => $u ? public_user($u) : null, 'site' => site_info(), 'bible' => bible_info(), 'characters' => character_info(), 'today' => today()];
}, 'public');

/** 통합 로그인을 쓰는 동안 이 프로그램의 자체 로그인·가입·비밀번호 변경은 막는다 */
function refuse_local_auth()
{
    if (raju_enabled()) throw new ApiError('로그인은 교회 통합 로그인에서 합니다.', 410, 'use_sso');
}

/** 통합 로그인 화면으로 보낸다 (이미 로그인되어 있으면 바로 입장권을 받아 돌아온다) */
route('GET', '/auth/sso', function () {
    if (!raju_enabled()) throw new ApiError('통합 로그인을 쓰지 않습니다.', 404, 'not_found');
    header('Location: ' . raju_client()->loginUrl(raju_home()), true, 303);
    return false;
}, 'public');

/** raju-auth 가 보낸 1회용 입장권(30초)을 받아 이 프로그램의 세션을 만든다 */
route('GET', '/auth/callback', function () {
    if (!raju_enabled()) throw new ApiError('통합 로그인을 쓰지 않습니다.', 404, 'not_found');
    migrate();
    $ra = raju_client();
    $r = $ra->redeem((string)($_GET['t'] ?? ''));
    if (!$r['ok']) {
        header('Location: ' . raju_home() . '#/login', true, 303);
        return false;
    }
    $check = $ra->check($r['state'], 0, raju_home());
    if (!$check['ok'] || !empty($check['account']['is_demo'])) {
        header('Location: ' . raju_home() . '#/login', true, 303);
        return false;
    }
    $u = raju_sync_user($check['account']);
    login_session($u, true);
    $_SESSION['raju_auth'] = $r['state'];
    header('Location: ' . $ra->safeReturn((string)($_GET['ret'] ?? '')), true, 303);
    return false;
}, 'public');

route('POST', '/auth/login', function () {
    refuse_local_auth();
    $username = mb_strtolower(str_input('username', 50));
    $ip = client_ip();
    $key = "$ip|$username";
    if (too_many('login', $key, 5) || too_many('login_ip', $ip, 30)) {
        throw new ApiError('로그인 시도가 많습니다. 10분 뒤에 다시 해 주세요.', 429);
    }
    $u = row('SELECT * FROM br_users WHERE username=?', [$username]);
    if (!$u || !password_verify((string)input('password', ''), $u['password_hash'])) {
        add_attempt('login', $key);
        add_attempt('login_ip', $ip);
        throw new ApiError('아이디 또는 비밀번호가 맞지 않습니다.', 401, 'login');
    }
    if ($u['status'] === 'pending') throw new ApiError('관리자 승인을 기다리는 중입니다.', 403, 'pending');
    if ($u['status'] !== 'active') throw new ApiError('사용할 수 없는 계정입니다. 관리자에게 문의하세요.', 403, 'blocked');
    q('DELETE FROM br_attempts WHERE kind=? AND k=?', ['login', $key]);
    login_session($u, (bool)input('remember', false));
    return ['user' => public_user($u)];
}, 'public');

route('POST', '/auth/join', function () {
    refuse_local_auth();
    $mode = setting('join_mode', 'open');
    if ($mode === 'closed') throw new ApiError('지금은 가입을 받지 않습니다.', 403);
    $ip = client_ip();
    // 교회 와이파이에서는 모두 같은 주소로 보이므로 넉넉하게
    if (too_many('join', $ip, 100)) throw new ApiError('잠시 후에 다시 시도하세요.', 429);
    $username = mb_strtolower(str_input('username', 50));
    $name = str_input('name', 50);
    $pw = (string)input('password', '');
    if (!preg_match('/^[a-z0-9_.-]{4,20}$/', $username)) throw new ApiError('아이디는 영문·숫자 4~20자입니다.', 422);
    if ($name === '') throw new ApiError('이름을 입력하세요.', 422);
    check_password_rule($pw);
    if (val('SELECT 1 FROM br_users WHERE username=?', [$username])) throw new ApiError('이미 있는 아이디입니다.', 409);
    add_attempt('join', $ip);
    $status = $mode === 'approve' ? 'pending' : 'active';
    q('INSERT INTO br_users (username, password_hash, name, email, group_name, role, status, created_at) VALUES (?,?,?,?,?,?,?,?)',
        [$username, password_hash($pw, PASSWORD_DEFAULT), $name, str_input('email', 100), str_input('group_name', 50), 'member', $status, now()]);
    if ($status === 'pending') return ['pending' => true];
    $u = row('SELECT * FROM br_users WHERE id=?', [last_id()]);
    login_session($u, true);
    return ['user' => public_user($u)];
}, 'public');

route('POST', '/auth/logout', function () {
    start_session();
    $_SESSION = [];
    session_destroy();
    $c = session_cookie(0);
    $c['expires'] = 1;
    setcookie('br_sid', '', $c);
}, 'public');

route('POST', '/auth/password', function () {
    refuse_local_auth();
    $u = current_user();
    if (!password_verify((string)input('current', ''), $u['password_hash'])) throw new ApiError('현재 비밀번호가 맞지 않습니다.', 422);
    $new = (string)input('password', '');
    check_password_rule($new);
    // epoch 를 올려 다른 기기의 로그인은 끊고, 이 기기는 유지
    q('UPDATE br_users SET password_hash=?, session_epoch=session_epoch+1 WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    $_SESSION['epoch'] = (int)$u['session_epoch'] + 1;
});

route('POST', '/me/save', function () {
    $u = current_user();
    if (input('name') !== null) {
        $name = str_input('name', 50);
        if ($name === '') throw new ApiError('이름을 입력하세요.', 422);
        q('UPDATE br_users SET name=?, email=?, group_name=? WHERE id=?', [$name, str_input('email', 100), str_input('group_name', 50), $u['id']]);
    }
    $p = input('prefs');
    if (is_array($p)) {
        $prefs = json_decode($u['prefs'] ?: '{}', true) ?: [];
        $compare = $p['compare'] ?? null;
        if (is_string($compare) && ($compare === 'none' || isset(br_version_list()[$compare]))) $prefs['compare'] = $compare;
        // 고른 순서대로 1~3개 (compare 는 예전 설정)
        if (is_array($p['versions'] ?? null)) {
            $list = array_values(array_unique(array_filter($p['versions'], function ($c) {
                return is_string($c) && isset(br_version_list()[$c]);
            })));
            if (count($list) >= 1 && count($list) <= 3) $prefs['versions'] = $list;
        }
        if (in_array($p['theme'] ?? null, ['system', 'light', 'dark'], true)) $prefs['theme'] = $p['theme'];
        if (isset($p['font']) && is_numeric($p['font'])) $prefs['font'] = max(15, min(24, (int)$p['font']));
        // 화면 버전과 캐릭터 버전 설정
        if (in_array($p['mode'] ?? null, ['plain', 'character'], true)) $prefs['mode'] = $p['mode'];
        foreach (['celebrate', 'sound', 'public'] as $k) if (is_bool($p[$k] ?? null)) $prefs[$k] = $p[$k];
        q('UPDATE br_users SET prefs=? WHERE id=?', [json_encode($prefs), $u['id']]);
    }
    return ['user' => public_user(row('SELECT * FROM br_users WHERE id=?', [$u['id']]))];
});
