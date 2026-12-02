<?php
// raju-auth 가 1회용 입장권(t)과 돌아갈 주소(r)를 붙여 보내는 주소.
// api/index.php 는 r= 을 "무슨 요청인지"로 쓰므로 겹치지 않게 이 파일이 돌아갈 주소를 ret 로 옮겨 놓고 넘긴다.
$_GET['ret'] = (string)($_GET['r'] ?? '');
$_GET['r'] = '/auth/callback';
require __DIR__ . '/index.php';
