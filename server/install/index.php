<?php
// 설치·업데이트: 테이블 만들기, 기본 통독표, 첫 관리자. config.php 의 setup_key 가 필요하다.
require __DIR__ . '/../api/lib/core.php';
require __DIR__ . '/../api/lib/plans.php';
require __DIR__ . '/../api/lib/migrate.php';
require __DIR__ . '/../api/lib/versions.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$message = '';
$error = '';
$done = false;

function protect_data_dir()
{
    if (!is_dir(BR_DATA)) @mkdir(BR_DATA, 0755, true);
    $ht = BR_DATA . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Require all denied\n");
}

function has_admin()
{
    try {
        return (bool)val("SELECT 1 FROM br_users WHERE role='admin' LIMIT 1");
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') return false;
        throw $e;
    }
}

try {
    $key = (string)cfg('setup_key', '');
    if (!cfg('db')) throw new Exception('api/config.php 가 없습니다. config.sample.php 를 복사해 채우세요.');
    if (strlen($key) < 8 || $key === 'change-me') throw new Exception('api/config.php 의 setup_key 를 8자 이상의 임의 값으로 바꾸세요.');
    $adminExists = has_admin();

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!hash_equals($key, (string)($_POST['setup_key'] ?? ''))) {
            sleep(2);
            throw new Exception('설치 키가 맞지 않습니다.');
        }
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        if (!$adminExists) {
            if (!preg_match('/^[a-z0-9_.-]{4,20}$/', $username)) throw new Exception('아이디는 영문·숫자 4~20자입니다.');
            if ($name === '') throw new Exception('이름을 입력하세요.');
            if (mb_strlen($pw) < 8 || strlen($pw) > 72) throw new Exception('비밀번호는 8자 이상이어야 합니다.');
        }
        @set_time_limit(120);
        foreach (preg_split('/;\s*\r?\n/', file_get_contents(BR_API . '/lib/schema.sql')) as $sql) {
            if (trim(preg_replace('/^\s*--.*$/m', '', $sql)) !== '') db()->exec($sql);
        }
        $added = seed_plans();
        if (!val("SELECT 1 FROM br_settings WHERE k='join_mode'")) set_setting('join_mode', 'open');
        // 새 설치는 최신 구조, 이전 설치는 올려 준다
        if (!val("SELECT 1 FROM br_settings WHERE k='schema_version'")) set_setting('schema_version', (string)BR_SCHEMA);
        migrate();
        protect_data_dir();
        if (!$adminExists) {
            if (val('SELECT 1 FROM br_users WHERE username=?', [$username])) throw new Exception('이미 있는 아이디입니다.');
            q('INSERT INTO br_users (username, password_hash, name, role, status, created_at) VALUES (?,?,?,?,?,?)',
                [$username, password_hash($pw, PASSWORD_DEFAULT), $name, 'admin', 'active', now()]);
        }
        $done = true;
        $message = "설치를 마쳤습니다. 새로 넣은 통독표 {$added}개.";
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

// 본문: 올린 역본은 66권이 다 있어야 한다
$missing = [];
foreach (br_version_list() as $code => $v) {
    $n = count(glob(br_bible_dir() . "/$code/*.json") ?: []);
    if ($n > 0 && $n < 66) $missing[] = "{$v['name']} ($n/66권)";
}
if (!available_versions()) $missing[] = '모든 역본';
$have = implode(', ', array_column(available_versions(), 'name'));
$adminExists = $adminExists ?? false;
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>성경통독 설치</title>
<style>
body{font-family:-apple-system,"Apple SD Gothic Neo",sans-serif;background:#F4EFE6;color:#1F1B17;margin:0;padding:32px 16px;line-height:1.6}
main{max-width:420px;margin:0 auto;background:#FFFCF6;border:1px solid #E3D9C8;border-radius:14px;padding:28px}
h1{font-size:22px;margin:0 0 16px}
label{display:block;font-weight:600;font-size:14px;margin:14px 0 6px}
input{width:100%;box-sizing:border-box;height:46px;border:1px solid #E3D9C8;border-radius:10px;padding:0 12px;font-size:16px}
button{margin-top:22px;width:100%;height:48px;border:0;border-radius:12px;background:#2F5B4D;color:#fff;font-size:15px;font-weight:600;cursor:pointer}
.msg{padding:10px 14px;border-radius:10px;font-size:14px;background:#E2EBE5;color:#2F5B4D}
.err{background:#F6E1DA;color:#9A3B22}
.warn{background:#F3E8D2;color:#6B4F1F;margin-top:12px}
a{color:#2F5B4D;font-weight:600}
</style>
</head>
<body>
<main>
<h1>성경통독 설치</h1>
<?php if ($error): ?><p class="msg err"><?= h($error) ?></p><?php endif; ?>
<?php if ($message): ?><p class="msg"><?= h($message) ?></p><p><a href="../">성경통독 열기</a></p><?php endif; ?>
<?php if ($missing): ?><p class="msg warn">본문 파일이 없습니다: <?= h(implode(', ', $missing)) ?> (data/bible/ 에 올려 주세요)</p><?php endif; ?>
<?php if ($have): ?><p style="font-size:14px">서버에 있는 역본: <?= h($have) ?></p><?php endif; ?>
<?php if (!$done): ?>
<form method="post">
  <label for="k">설치 키 (config.php 의 setup_key)</label>
  <input id="k" name="setup_key" type="password" required autocomplete="off">
  <?php if (!$adminExists): ?>
    <label for="u">관리자 아이디</label>
    <input id="u" name="username" required pattern="[a-zA-Z0-9_.\-]{4,20}" autocomplete="username">
    <label for="n">이름</label>
    <input id="n" name="name" required maxlength="50">
    <label for="p">비밀번호 (8자 이상)</label>
    <input id="p" name="password" type="password" required minlength="8" autocomplete="new-password">
    <button>설치하기</button>
  <?php else: ?>
    <p style="font-size:14px">이미 설치되어 있습니다. 새 버전의 테이블·통독표를 반영하려면 실행하세요.</p>
    <button>업데이트 실행</button>
  <?php endif; ?>
</form>
<?php endif; ?>
</main>
</body>
</html>
