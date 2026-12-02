<?php
// br 핵심 유틸: 설정, DB, 라우터, 응답, 세션·권한. PHP 7.4+ 호환.

define('BR_API', dirname(__DIR__));
define('BR_ROOT', dirname(__DIR__, 2));
define('BR_DATA', BR_ROOT . '/data');
define('BR_REMEMBER_DAYS', 30);

/** 성경 본문 폴더. 기본은 data/bible. 다른 프로그램(스마트 주보 등)과 함께 쓰려면 config.php 의 bible_dir 에 그 폴더를 적는다. */
function br_bible_dir()
{
    $d = cfg('bible_dir');
    return $d ? rtrim((string)$d, '/' . chr(92)) : BR_DATA . '/bible';
}

class ApiError extends Exception
{
    public $status;
    public $codeName;
    public function __construct($msg, $status = 400, $codeName = 'error')
    {
        parent::__construct($msg);
        $this->status = $status;
        $this->codeName = $codeName;
    }
}

function cfg($key = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = BR_API . '/config.php';
        $cfg = is_file($file) ? (require $file) : [];
        if (!is_array($cfg)) $cfg = [];
        date_default_timezone_set($cfg['timezone'] ?? 'Asia/Seoul');
    }
    if ($key === null) return $cfg;
    return array_key_exists($key, $cfg) ? $cfg[$key] : $default;
}

function db()
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg('db');
    if (!$c) throw new ApiError('설정 파일(api/config.php)이 없습니다.', 503, 'no_config');
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $c['host'] ?? 'localhost', $c['port'] ?? 3306, $c['name']);
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function q($sql, $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function rows($sql, $params = []) { return q($sql, $params)->fetchAll(); }
function row($sql, $params = []) { $r = q($sql, $params)->fetch(); return $r ?: null; }
function val($sql, $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
function last_id() { return (int)db()->lastInsertId(); }

function today() { cfg(); return date('Y-m-d'); }
function now() { cfg(); return date('Y-m-d H:i:s'); }
/** b - a (일) */
function days_between($a, $b)
{
    $d = (new DateTime($a))->diff(new DateTime($b));
    return $d->invert ? -$d->days : $d->days;
}
function valid_date($s)
{
    $d = DateTime::createFromFormat('Y-m-d', (string)$s);
    return $d && $d->format('Y-m-d') === $s;
}

// ---------- 요청 ----------
function input($key = null, $default = null)
{
    static $body = null;
    if ($body === null) {
        $raw = file_get_contents('php://input');
        $body = $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($body)) throw new ApiError('잘못된 요청입니다.', 400);
    }
    if ($key === null) return $body;
    return array_key_exists($key, $body) ? $body[$key] : $default;
}
function str_input($key, $max = 255)
{
    $v = input($key, '');
    if (!is_scalar($v)) throw new ApiError('잘못된 요청입니다.', 400);
    return mb_substr(trim((string)$v), 0, $max);
}
function int_input($key, $default = 0) { $v = input($key, $default); return is_numeric($v) ? (int)$v : $default; }
function int_get($key, $default = 0) { return isset($_GET[$key]) && is_numeric($_GET[$key]) ? (int)$_GET[$key] : $default; }

// ---------- 설정(DB) ----------
function setting($k, $default = '')
{
    $v = val('SELECT v FROM br_settings WHERE k=?', [$k]);
    return $v === null ? $default : $v;
}
function set_setting($k, $v)
{
    q('INSERT INTO br_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

// ---------- 세션 ----------
function base_path()
{
    // /br/api/index.php → /br/
    $dir = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')));
    return rtrim($dir, '/') . '/';
}
function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == 443;
}
function session_cookie($lifetime)
{
    return ['expires' => $lifetime ? time() + $lifetime : 0, 'path' => base_path(),
        'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax'];
}
function start_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // 공유 호스팅의 짧은 세션 청소에 영향받지 않도록 전용 폴더를 쓴다
    $dir = BR_DATA . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
    }
    ini_set('session.gc_maxlifetime', (string)(BR_REMEMBER_DAYS * 86400));
    ini_set('session.use_strict_mode', '1');
    $p = session_cookie(0);
    unset($p['expires']);
    $p['lifetime'] = 0;
    session_set_cookie_params($p);
    session_name('br_sid');
    session_start();
}

/** 로그인한 회원 행. 비밀번호가 바뀌거나 정지되면 세션이 끊긴다. */
function current_user()
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (empty($_COOKIE['br_sid'])) return $user;
    start_session();
    $uid = $_SESSION['uid'] ?? 0;
    if ($uid && function_exists('raju_enabled') && raju_enabled()) {
        // 통합 로그인: 매 요청마다 raju-auth 에서 살아 있는지(허가·정지·로그아웃)를 확인한다
        $u = raju_session_user();
        if ($u && (int)$u['id'] === (int)$uid) $user = $u;
        return $user;
    }
    if ($uid) {
        $u = row('SELECT * FROM br_users WHERE id=?', [$uid]);
        if ($u && $u['status'] === 'active' && (int)$u['session_epoch'] === (int)($_SESSION['epoch'] ?? -1)) {
            $user = $u;
            // 로그인 유지: 쿠키 만료일을 하루에 한 번 늘린다
            if (!empty($_SESSION['remember']) && ($_SESSION['refreshed'] ?? '') !== today()) {
                $_SESSION['refreshed'] = today();
                setcookie('br_sid', session_id(), session_cookie(BR_REMEMBER_DAYS * 86400));
            }
        }
    }
    return $user;
}
function uid() { return (int)current_user()['id']; }

// ---------- 라우터 ----------
/** $auth: 'public' | 'user' | 'admin' */
function route($method, $path, $fn, $auth = 'user')
{
    $GLOBALS['br_routes']["$method $path"] = [$fn, $auth];
}

function respond($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function dispatch()
{
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    try {
        cfg();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = '/' . trim((string)($_GET['r'] ?? ''), '/');
        $route = $GLOBALS['br_routes']["$method $path"] ?? null;
        if (!$route) throw new ApiError('없는 주소입니다.', 404, 'not_found');
        // CSRF: 다른 출처에서는 사전 요청 없이 이 머리글을 붙일 수 없다
        if ($method !== 'GET' && ($_SERVER['HTTP_X_BR'] ?? '') !== '1') {
            throw new ApiError('허용되지 않은 요청입니다.', 403, 'csrf');
        }
        [$fn, $auth] = $route;
        if ($auth !== 'public') {
            $u = current_user();
            if (!$u) throw new ApiError('로그인이 필요합니다.', 401, 'auth');
            if ($auth === 'admin' && $u['role'] !== 'admin') throw new ApiError('관리자만 할 수 있습니다.', 403, 'forbidden');
        }
        $out = $fn();
        // 본문 응답처럼 직접 출력한 경우
        if ($out === false) return;
        respond($out === null ? ['ok' => true] : $out);
    } catch (ApiError $e) {
        respond(['error' => $e->getMessage(), 'code' => $e->codeName], $e->status);
    } catch (Throwable $e) {
        error_log('[br] ' . $e);
        $msg = cfg('debug') ? $e->getMessage() : '서버에서 문제가 생겼습니다.';
        $code = 'server';
        if ($e instanceof PDOException && $e->getCode() === '42S02') { $msg = '설치가 필요합니다. /install/ 을 열어 주세요.'; $code = 'not_installed'; }
        respond(['error' => $msg, 'code' => $code], 500);
    }
}
