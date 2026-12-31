<?php
// 휴대폰 알림: 기기 등록·해제, 받을 알림 고르기, 예약 실행

function push_state()
{
    push_tables();
    $last = setting('push_tick_at');
    $out = push_prefs(uid()) + [
        'key' => push_vapid()['public'],
        'devices' => array_column(rows('SELECT endpoint FROM br_push_devices WHERE user_id=?', [uid()]), 'endpoint'),
        'scheduled' => $last !== '', // 예약 실행이 한 번도 없었으면 매일 알림을 고를 수 없다
    ];
    if (current_user()['role'] === 'admin') $out['last_tick'] = $last;
    return $out;
}

route('GET', '/push', function () { return push_state(); });

route('POST', '/push/on', function () {
    push_tables();
    $endpoint = str_input('endpoint', 1001);
    $p256dh = rtrim(str_input('p256dh', 100), '=');
    $auth = rtrim(str_input('auth', 40), '=');
    if (!push_endpoint_ok($endpoint) || !push_public_key(b64u_decode($p256dh)) || strlen((string)b64u_decode($auth)) !== 16) {
        throw new ApiError('이 브라우저의 알림은 지원하지 않습니다.', 422);
    }
    $hash = hash('sha256', $endpoint);
    // 한 기기는 마지막에 켠 회원의 것
    q('INSERT INTO br_push_devices (user_id, endpoint_hash, endpoint, p256dh, auth, created_at) VALUES (?,?,?,?,?,?)
       ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), p256dh=VALUES(p256dh), auth=VALUES(auth)', [uid(), $hash, $endpoint, $p256dh, $auth, now()]);
    // 처음 켠 날 이미 지난 시각의 알림이 바로 따라오지 않게 한다
    $at = push_prefs(uid())['daily_at'];
    q('INSERT IGNORE INTO br_push_prefs (user_id, daily_at, daily_done) VALUES (?,?,?)', [uid(), $at, $at <= date('H:i') ? today() : null]);
    $old = array_slice(array_column(rows('SELECT id FROM br_push_devices WHERE user_id=? ORDER BY id DESC', [uid()]), 'id'), BR_PUSH_DEVICES);
    foreach ($old as $id) q('DELETE FROM br_push_devices WHERE id=?', [$id]);
    return push_state();
});

route('POST', '/push/off', function () {
    push_tables();
    q('DELETE FROM br_push_devices WHERE endpoint_hash=? AND user_id=?', [hash('sha256', str_input('endpoint', 1001)), uid()]);
    return push_state();
});

route('POST', '/push/prefs', function () {
    push_tables();
    $p = push_prefs(uid());
    $new = ['daily' => (bool)input('daily', $p['daily']), 'daily_at' => (string)(is_string(input('daily_at')) ? input('daily_at') : $p['daily_at']),
        'gift' => (bool)input('gift', $p['gift'])];
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $new['daily_at'])) throw new ApiError('시각을 확인하세요.', 422);
    q('INSERT INTO br_push_prefs (user_id, daily, daily_at, gift) VALUES (?,?,?,?)
       ON DUPLICATE KEY UPDATE daily=VALUES(daily), daily_at=VALUES(daily_at), gift=VALUES(gift)', [uid(), (int)$new['daily'], $new['daily_at'], (int)$new['gift']]);
    // 시각을 바꾸면: 아직 안 된 시각이면 오늘부터, 이미 지난 시각이면 내일부터
    if ($new['daily_at'] !== $p['daily_at'] || ($new['daily'] && !$p['daily'])) {
        q('UPDATE br_push_prefs SET daily_done=? WHERE user_id=?', [$new['daily_at'] <= date('H:i') ? today() : null, uid()]);
    }
    return push_state();
});

route('POST', '/push/test', function () {
    push_tables();
    $r = push_to_user(uid(), ['title' => '알림이 잘 와요', 'body' => '이렇게 알려 드릴게요.', 'tag' => 'test'], 300);
    if (!in_array('ok', $r, true)) throw new ApiError('알림을 보내지 못했습니다. 알림을 껐다가 다시 켜 보세요.', 502);
});

// 바깥 예약 실행이 부른다
route('POST', '/push/tick', function () {
    $key = push_tick_key();
    if (!$key || !hash_equals($key, str_input('key', 100))) throw new ApiError('허용되지 않은 요청입니다.', 403, 'forbidden');
    push_tables();
    set_setting('push_tick_at', now());
    return push_daily();
}, 'public');
