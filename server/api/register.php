<?php
// 성경통독을 raju-auth 프로그램 목록에 등록한다. 서버에서 한 번 실행한다 (몇 번 실행해도 된다).
//   php api/register.php
// 등록한 뒤의 보안 수준·가입 방식·사용 여부는 raju-auth 관리 화면에서 바꾼다. 다시 실행해도 그 값은 그대로다.
// config.php 에 'raju_auth' => ['prefix' => 'au_', 'url' => '/auth'] 를 적으면 통합 로그인이 켜진다.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/raju.php';

$c = cfg('raju_auth');
$prefix = is_array($c) ? ($c['prefix'] ?? 'au_') : 'au_';
$found = RajuAuthClient::detect(db(), $prefix);
if (!$found['installed']) exit("raju-auth 가 이 데이터베이스에 설치되어 있지 않습니다.\n");
$base = rtrim((string)($argv[1] ?? '/br'), '/') . '/';
RajuAuthClient::register(db(), $prefix, [
    'code' => BR_APP_CODE,
    'name' => '성경통독',
    'base_path' => $base,
    'callback_path' => $base . 'api/callback.php',
    'required_level' => 1,
    'signup_mode' => 'open',   // 계정만 있으면 쓸 수 있다. 교인 확인이나 담당자 허가가 필요하면 raju-auth 관리 화면에서 바꾼다 (처음 등록할 때만)
    'version' => '1.0',
]);
echo "등록했습니다: 성경통독 ($base), raju-auth {$found['version']} (연결 규칙 {$found['contract']})\n";
