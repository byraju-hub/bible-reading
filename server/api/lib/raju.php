<?php
// raju-auth(교회 통합 로그인) 연결. config.php 에 'raju_auth' 를 적으면 켜지고, 없으면 이 프로그램의 자체 회원(아이디·비밀번호)을 그대로 쓴다.
//   'raju_auth' => ['prefix' => 'au_', 'url' => '/auth'],
// 켜면: 로그인·가입·비밀번호는 raju-auth 가 맡고(/auth/), 이 프로그램은 입장권(1회용)을 받아 자기 세션만 만든다.
//   - raju-auth 의 계정마다 br_users 행 하나가 따라 만들어진다(account_id). 읽은 기록 등은 이 행에 붙는다.
//   - 관리자: raju-auth 의 최고관리자, 또는 '성경통독' 담당자(is_manager) 허가를 받은 계정.
//   - 허가 정지·계정 정지·로그아웃은 다음 요청부터 바로 반영된다. 체험 계정(is_demo)은 쓸 수 없다.
// 연결 파일(raju-auth-client.php)은 raju-auth 저장소의 것을 그대로 복사해 쓴다. 고치지 않는다.

require_once __DIR__ . '/raju-auth-client.php';

const BR_APP_CODE = 'br';

function raju_enabled()
{
    return is_array(cfg('raju_auth'));
}

function raju_client()
{
    static $ra = null;
    if ($ra === null) {
        $c = cfg('raju_auth');
        $ra = new RajuAuthClient(db(), ['app' => BR_APP_CODE, 'prefix' => $c['prefix'] ?? 'au_', 'auth_url' => $c['url'] ?? '/auth']);
    }
    return $ra;
}

/** 이 프로그램의 주소 (예: /br/) */
function raju_home()
{
    return base_path();
}

/** raju-auth 계정에 맞는 br_users 행을 찾거나 만들고, 이름·역할을 맞춘다. */
function raju_sync_user(array $acct)
{
    $role = (!empty($acct['is_super']) || !empty($acct['is_manager'])) ? 'admin' : 'member';
    $u = row('SELECT * FROM br_users WHERE account_id=?', [(int)$acct['id']]);
    $name = mb_substr(trim((string)($acct['name'] ?? '')) ?: (string)$acct['login_id'], 0, 50);
    if (!$u) {
        // 아이디 칸은 겹치지 않는 값을 쓴다(자체 로그인은 막혀 있다). 비밀번호는 아무도 모르는 값.
        $username = 'au' . (int)$acct['id'];
        q('INSERT INTO br_users (username, password_hash, name, email, group_name, role, status, account_id, created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$username, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $name, mb_substr((string)($acct['email'] ?? ''), 0, 100), '', $role, 'active', (int)$acct['id'], now()]);
        return row('SELECT * FROM br_users WHERE account_id=?', [(int)$acct['id']]);
    }
    if ($u['name'] !== $name || $u['role'] !== $role || $u['status'] !== 'active') {
        q("UPDATE br_users SET name=?, role=?, status='active' WHERE id=?", [$name, $role, $u['id']]);
        $u = row('SELECT * FROM br_users WHERE id=?', [$u['id']]);
    }
    return $u;
}

/** 지금 세션이 raju-auth 에서 아직 살아 있는지 확인한다. 안 되면 세션을 지우고 null. 되면 그 계정의 br_users 행. */
function raju_session_user()
{
    $r = raju_client()->check($_SESSION['raju_auth'] ?? null, 0, base_path());
    if (!$r['ok'] || !empty($r['account']['is_demo'])) {
        $_SESSION = [];
        return null;
    }
    return raju_sync_user($r['account']);
}
