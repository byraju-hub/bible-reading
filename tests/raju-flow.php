<?php
// 통합 로그인(raju-auth) 연결 시험. 내 컴퓨터에서만 쓴다.
//   npm run stage && php tests/raju-flow.php
// 하는 일: 시험용 DB(brtest)에 raju-auth 를 설치하고, build/br 를 올려 통합 로그인을 켠 뒤
//          로그인 → 입장권 → 세션, 허가·정지 즉시 반영, 체험 계정, 관리자 역할, 자체 로그인 막기, 공용 본문 폴더(bible_dir)를 확인한다.
// 필요한 것: 환경 변수 AU_TEST_DB_CNF (= [client] host, port, user, password), RAJU_AUTH_DIR (= raju-auth 저장소 폴더)
declare(strict_types=1);

$ROOT = dirname(__DIR__);
$AUTH_SRC = rtrim((string)getenv('RAJU_AUTH_DIR'), '/\\') . '/server';
$cnfFile = (string)getenv('AU_TEST_DB_CNF');
if (!is_file($cnfFile) || !is_file($AUTH_SRC . '/index.php') || !is_dir($ROOT . '/build/br')) exit("AU_TEST_DB_CNF, RAJU_AUTH_DIR 를 알려 주고 npm run stage 를 먼저 실행해 주세요.\n");
$cnf = parse_ini_file($cnfFile, true, INI_SCANNER_RAW)['client'];
$DBNAME = 'brtest';
$db = ['host' => $cnf['host'] ?? '127.0.0.1', 'port' => (int)($cnf['port'] ?? 3306), 'user' => $cnf['user'], 'pass' => $cnf['password'] ?? '', 'name' => $DBNAME];
$PORT = (int)(getenv('BR_TEST_PORT') ?: 8098);
$BASE = "http://127.0.0.1:$PORT";
$WWW = sys_get_temp_dir() . '/br-raju-test-www';

$root = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS `$DBNAME`");
$root->exec("CREATE DATABASE `$DBNAME` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

function rrmdir(string $d): void
{
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($d);
}
function rcopy(string $from, string $to): void
{
    @mkdir($to, 0777, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $dest = $to . substr($f->getPathname(), strlen($from));
        $f->isDir() ? @mkdir($dest, 0777, true) : copy($f->getPathname(), $dest);
    }
}
rrmdir($WWW);
rcopy($AUTH_SRC, $WWW . '/auth');
rcopy($ROOT . '/build/br', $WWW . '/br');
// 본문은 br 안이 아니라 공용 폴더(www/data/bible)에 둔다
@mkdir($WWW . '/data', 0777, true);
rename($WWW . '/br/data/bible', $WWW . '/data/bible');
file_put_contents($WWW . '/br/api/config.php', '<?php return ' . var_export([
    'db' => ['host' => $db['host'], 'port' => $db['port'], 'name' => $DBNAME, 'user' => $db['user'], 'pass' => $db['pass']],
    'setup_key' => 'test-setup-key-123', 'timezone' => 'Asia/Seoul', 'debug' => false,
    'raju_auth' => ['prefix' => 'au_', 'url' => '/auth'], 'bible_dir' => $WWW . '/data/bible',
], true) . ';');

$router = $WWW . '/router.php';
file_put_contents($router, <<<'PHP'
<?php
$u = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = __DIR__;
if (preg_match('#^/auth/(lib|pages|data|migrations|client)(/|$)#', $u) || preg_match('#^/br/(data|api/lib|api/routes)(/|$)#', $u) || preg_match('#^/br/api/config\.php$#', $u) || preg_match('#^/data(/|$)#', $u)) { http_response_code(403); echo 'forbidden'; return true; }
if (str_starts_with($u, '/auth/') || $u === '/auth') {
    $file = $root . $u;
    if ($u !== '/auth/' && is_file($file)) return false;
    if (is_dir($file) && is_file($file . '/index.php') && $u !== '/auth/') return false;
    $_SERVER['SCRIPT_NAME'] = '/auth/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $root . '/auth/index.php';
    chdir($root . '/auth');
    require $root . '/auth/index.php';
    return true;
}
return false;
PHP);
$log = $WWW . '/server.log';
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$PORT", '-t', $WWW, $router], [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes);
register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $PORT)) break;
    usleep(100000);
}

$pass = 0;
$fail = 0;
function ok(bool $cond, string $what, string $extra = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ $what\n"; }
    else { $fail++; echo "  ✗ $what" . ($extra !== '' ? "\n      " . mb_substr(preg_replace('/\s+/', ' ', strip_tags($extra)), 0, 300) : '') . "\n"; }
}
function section(string $t): void { echo "\n$t\n"; }

final class Browser
{
    private string $jar;
    public function __construct(public string $name) { $this->jar = tempnam(sys_get_temp_dir(), 'brjar'); }
    public function req(string $method, string $url, ?array $post = null, array $headers = []): array
    {
        global $BASE;
        $ch = curl_init(str_starts_with($url, 'http') ? $url : $BASE . $url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
        if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        $res = (string)curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        preg_match('/^Location:\s*(.+)$/mi', substr($res, 0, $hs), $m);
        return ['status' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'location' => trim($m[1] ?? ''), 'body' => substr($res, $hs), 'head' => substr($res, 0, $hs)];
    }
    public function get(string $url): array { return $this->req('GET', $url); }
    public function api(string $route, ?array $json = null): array
    {
        $r = $json === null ? $this->get('/br/api/index.php?r=' . $route) : $this->req('POST', '/br/api/index.php?r=' . $route, null, ['Content-Type: application/json', 'X-BR: 1']);
        return $r;
    }
    public function post(string $route, array $json): array
    {
        global $BASE;
        $ch = curl_init($BASE . '/br/api/index.php?r=' . $route);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($json), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-BR: 1']]);
        $res = (string)curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        return ['status' => (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => substr($res, $hs), 'head' => substr($res, 0, $hs), 'location' => ''];
    }
    public function json(array $r): array { return json_decode($r['body'], true) ?: []; }
    public function follow(array $r): array
    {
        for ($i = 0; $i < 10 && $r['location'] !== '' && in_array($r['status'], [301, 302, 303], true); $i++) $r = $this->get($r['location']);
        return $r;
    }
    public function submit(string $page, string $action, array $fields): array
    {
        preg_match('/name="csrf" value="([^"]+)"/', $this->get($page)['body'], $m);
        return $this->req('POST', $action, $fields + ['csrf' => $m[1] ?? '']);
    }
    /** 성경통독에서 로그인 → raju-auth 로그인 화면 → 입장권 → 돌아옴 */
    public function enter(string $login, string $pw): array
    {
        $loc = $this->get('/br/api/index.php?r=/auth/sso')['location'];
        return $this->follow($this->submit($loc, $loc, ['act' => 'login', 'login_id' => $login, 'password' => $pw]));
    }
}
function pdo(): PDO
{
    global $db;
    static $p = null;
    return $p ??= new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

section('1. 설치와 등록');
$inst = new Browser('installer');
$inst->get('/auth/install/'); // 처음 열면 설치 확인 코드 파일이 생긴다
$inst->submit('/auth/install/', '/auth/install/', ['act' => 'check', 'code' => trim((string)@file_get_contents($WWW . '/auth/data/install-code.txt'))]);
$inst->submit('/auth/install/', '/auth/install/', ['act' => 'db', 'host' => $db['host'] . ':' . $db['port'], 'name' => $DBNAME, 'user' => $db['user'], 'pass' => $db['pass'], 'prefix' => 'au_']);
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'install', 'mode' => 'new', 'kind' => 'church', 'site' => '시험교회', 'aname' => '관리자', 'login' => 'admin', 'pw' => 'admin-pass-1', 'pw2' => 'admin-pass-1']);
ok(str_contains($r['body'], '설치가 끝났습니다'), 'raju-auth 설치', $r['body']);
$r = $inst->req('POST', '/br/install/', ['setup_key' => 'test-setup-key-123', 'username' => 'localadmin', 'name' => '자체관리자', 'password' => 'local-pass-123']);
ok(str_contains($r['body'], '설치를 마쳤습니다'), '성경통독 설치 (통독표와 첫 관리자)', mb_substr(strip_tags($r['body']), 0, 200));
ok(str_contains($r['body'], '개역개정') || str_contains($r['body'], '개역한글'), '설치 화면이 공용 폴더의 본문 역본을 알아봄', mb_substr(strip_tags($r['body']), 0, 300));
$php = escapeshellarg(PHP_BINARY);
$out = (string)shell_exec($php . ' ' . escapeshellarg($WWW . '/br/api/register.php') . ' 2>&1');
ok(str_contains($out, '등록했습니다'), 'register.php 로 프로그램 등록', $out);
$app = pdo()->query("SELECT * FROM au_apps WHERE code = 'br'")->fetch();
ok($app && $app['base_path'] === '/br/' && $app['callback_path'] === '/br/api/callback.php' && $app['signup_mode'] === 'open', '등록 내용', json_encode($app));
ok(str_contains((string)shell_exec($php . ' ' . escapeshellarg($WWW . '/br/api/register.php') . ' 2>&1'), '등록했습니다'), 'register.php 는 다시 실행해도 됨');
ok((new Browser('w'))->get('/br/api/register.php')['status'] === 404, '웹에서는 register.php 를 열 수 없음');
ok((new Browser('w'))->get('/br/data/bible/kor61/1.json')['status'] === 403 && (new Browser('w'))->get('/data/bible/krv/1.json')['status'] === 403, '본문 폴더는 웹에서 열 수 없음 (br/data, 공용 data)');
ok(pdo()->query("SHOW COLUMNS FROM br_users LIKE 'account_id'")->fetch() !== false, 'br_users 에 account_id 칸이 있음');

$ins = pdo()->prepare("INSERT INTO au_accounts (login_id, password_hash, name, member_status, is_demo) VALUES (?, ?, ?, ?, ?)");
foreach ([['reader', '김독자', 'verified', 0], ['leader', '이담당', 'verified', 0], ['demo', '체험', 'none', 1]] as [$l, $n, $m, $d]) $ins->execute([$l, password_hash($l . '-pass-1', PASSWORD_DEFAULT), $n, $m, $d]);
$id = fn(string $l) => (int)pdo()->query("SELECT id FROM au_accounts WHERE login_id = '$l'")->fetchColumn();
pdo()->exec("INSERT INTO au_grants (account_id, app_code, status, is_manager, decided_at) VALUES (" . $id('leader') . ", 'br', 'active', 1, NOW())");

section('2. 로그인하지 않은 방문자');
$V = new Browser('visitor');
$j = $V->json($V->api('/auth/me'));
ok(array_key_exists('user', $j) && $j['user'] === null && !empty($j['site']['raju']['login_url']) && !empty($j['site']['raju']['logout_url']), '내 정보: 로그인 안 됨, 통합 로그인 주소를 알려 줌', json_encode($j['site'] ?? []));
$r = $V->api('/auth/sso');
ok($r['status'] === 303 && str_starts_with($r['location'], '/auth/login?') && str_contains($r['location'], 'app=br'), '로그인 단추는 raju-auth 로그인으로 보냄', $r['status'] . ' ' . $r['location']);
$r = $V->post('/auth/login', ['username' => 'localadmin', 'password' => 'local-pass-123']);
ok($r['status'] === 410 && ($V->json($r)['code'] ?? '') === 'use_sso', '자체 로그인은 막힘', $r['body']);
$r = $V->post('/auth/join', ['username' => 'newuser1', 'name' => '새회원', 'password' => 'abcdefgh1']);
ok($r['status'] === 410, '자체 가입도 막힘');
ok($V->api('/bible/chapter&ver=krv&book=1&ch=1')['status'] === 401, '본문은 로그인해야 받음', '');
$r = $V->get('/br/api/callback.php?t=' . str_repeat('a', 43) . '&r=%2Fbr%2F');
ok($r['status'] === 303 && str_contains($r['location'], '#/login'), '엉터리 입장권은 로그인 화면으로 돌려보냄', $r['status'] . ' ' . $r['location']);

section('3. 일반 계정으로 로그인');
$R = new Browser('reader');
$r = $R->enter('reader', 'reader-pass-1');
ok($r['status'] === 200 && str_contains($r['body'], 'id="app"') || str_contains($r['body'], '<div id='), '로그인 → 입장권 → 성경통독 첫 화면으로 돌아옴', $r['status'] . ' ' . $r['location']);
$j = $R->json($R->api('/auth/me'));
ok(($j['user']['name'] ?? '') === '김독자' && ($j['user']['role'] ?? '') === 'member', '내 정보: raju-auth 계정의 이름, 일반 회원', json_encode($j['user'] ?? []));
$row = pdo()->query("SELECT * FROM br_users WHERE account_id = " . $id('reader'))->fetch();
ok($row && $row['status'] === 'active' && $row['username'] === 'au' . $id('reader'), 'br_users 에 계정이 따라 만들어짐 (account_id)', json_encode($row));
$r = $R->api('/bible/chapter&ver=krv&book=1&ch=1');
$c = $R->json($r);
ok($r['status'] === 200 && count($c['vs'] ?? []) > 20 && str_contains(json_encode($c, JSON_UNESCAPED_UNICODE), '태초에'), '본문: 공용 폴더(bible_dir)에서 읽어 옴', mb_substr($r['body'], 0, 120));
$j = ok($R->post('/auth/password', ['current' => 'x', 'password' => 'abcdefgh1'])['status'] === 410, '비밀번호 변경은 raju-auth 에서만');
ok($R->post('/me/save', ['name' => '바꾼이름'])['status'] === 200 && ($R->json($R->api('/auth/me'))['user']['name'] ?? '') === '김독자', '이름은 raju-auth 계정을 따름 (이 화면에서 바꿔도 되돌아감)');
ok($R->post('/admin/settings', ['join_mode' => 'closed'])['status'] === 403 || $R->api('/admin/users')['status'] === 403, '일반 회원은 관리 화면 기능을 쓸 수 없음');
ok($R->api('/admin/stats')['status'] === 403, '일반 회원은 통계를 볼 수 없음');
ok($R->api('/plans')['status'] === 200, '로그인한 회원은 통독표 기능을 씀', $R->api('/plans')['body']);

section('4. 담당자 허가를 받은 계정은 관리자');
$L = new Browser('leader');
$L->enter('leader', 'leader-pass-1');
$j = $L->json($L->api('/auth/me'));
ok(($j['user']['role'] ?? '') === 'admin', '성경통독 담당자 허가 → 관리자 역할', json_encode($j['user'] ?? []));
$A = new Browser('super');
$A->enter('admin', 'admin-pass-1');
ok(($A->json($A->api('/auth/me'))['user']['role'] ?? '') === 'admin', 'raju-auth 최고관리자 → 관리자 역할');
ok($A->api('/admin/stats')['status'] === 200, '관리자는 통계를 봄');
$me = $A->json($A->api('/auth/me'));
ok(($me['site']['raju']['admin_url'] ?? '') === '/auth/admin', '통합 로그인 관리 화면 주소를 알려 줌', json_encode($me['site']['raju'] ?? []));
$rid = (int)pdo()->query("SELECT id FROM br_users WHERE account_id = " . $id('reader'))->fetchColumn();
ok($A->post('/admin/user', ['id' => $rid, 'action' => 'block'])['status'] === 422 && $A->post('/admin/user', ['id' => $rid, 'action' => 'reset'])['status'] === 422, '정지와 비밀번호 초기화는 통합 로그인 관리로 안내');
pdo()->exec("UPDATE au_grants SET is_manager = 0 WHERE account_id = " . $id('leader'));
ok(($L->json($L->api('/auth/me'))['user']['role'] ?? '') === 'member', '담당자 허가를 거두면 다음 요청부터 일반 회원');

section('5. 정지와 로그아웃은 바로 반영');
pdo()->exec("UPDATE au_accounts SET status = 'suspended' WHERE id = " . $id('reader'));
$r = $R->api('/bible/chapter&ver=krv&book=1&ch=1');
ok($r['status'] === 401, '계정을 정지하면 다음 요청부터 막힘', (string)$r['status']);
pdo()->exec("UPDATE au_accounts SET status = 'active' WHERE id = " . $id('reader'));
$R2 = new Browser('reader2');
$R2->enter('reader', 'reader-pass-1');
ok($R2->api('/bible/chapter&ver=krv&book=1&ch=1')['status'] === 200, '다시 정상이 되면 새로 로그인해 들어갈 수 있음');
$r = $R2->post('/auth/logout', []);
ok($R2->api('/bible/chapter&ver=krv&book=1&ch=1')['status'] === 401, '로그아웃하면 막힘');

section('6. 체험 계정');
$D = new Browser('demo');
$r = $D->enter('demo', 'demo-pass-1');
$dj = $D->json($D->api('/auth/me'));
ok(array_key_exists('user', $dj) && $dj['user'] === null, '체험 계정은 로그인되지 않음', json_encode($dj));

echo "\n" . ($fail === 0 ? "모두 통과: $pass" : "실패 $fail / 통과 $pass") . "\n";
exit($fail === 0 ? 0 : 1);
