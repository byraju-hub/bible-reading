<?php
// 이 파일을 config.php 로 복사한 뒤 값을 채우세요. (config.php 는 git 에 올리지 않습니다)
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'cafe24_db_name',   // Cafe24: 보통 아이디와 같음
        'user' => 'cafe24_db_user',
        'pass' => 'db_password',
    ],
    // /br/install/ 에서 설치·업데이트할 때 입력하는 키. 길고 임의의 값으로 바꾸세요.
    'setup_key' => 'change-me',
    'timezone' => 'Asia/Seoul',
    'debug' => false,
];
