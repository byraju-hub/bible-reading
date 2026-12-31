<?php
// 휴대폰 알림(웹 푸시): 기기 등록 저장, 암호화(RFC 8291)와 서명(RFC 8292), 보내기, 매일 읽기 알림.
// 매일 알림은 바깥 예약 실행이 10분마다 POST /push/tick 을 부르면 나간다(.github/workflows/push-tick.yml).

define('BR_PUSH_AT', '08:00');      // 매일 알림의 처음 시각
define('BR_PUSH_LATE', 3 * 3600);  // 정한 시각에서 이만큼 지나면 그날은 보내지 않는다
define('BR_PUSH_DEVICES', 10);     // 회원 한 명의 기기 수
define('BR_PUSH_BATCH', 200);      // 한 번 실행에 보내는 회원 수

/** 알림 테이블. 구조 번호와 따로 두어, 알림을 처음 쓸 때 만든다. (CREATE 는 트랜잭션을 끝내므로 묶음 밖에서만 부른다) */
function push_tables()
{
    static $ready = false;
    if ($ready) return;
    if (setting('push_tables') !== '1') {
        db()->exec("CREATE TABLE IF NOT EXISTS br_push_devices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  endpoint_hash CHAR(64) NOT NULL UNIQUE,
  endpoint VARCHAR(1000) NOT NULL,
  p256dh VARCHAR(100) NOT NULL,
  auth VARCHAR(40) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS br_push_prefs (
  user_id INT UNSIGNED PRIMARY KEY,
  daily TINYINT NOT NULL DEFAULT 1,
  daily_at CHAR(5) NOT NULL,
  daily_done DATE NULL,
  gift TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        set_setting('push_tables', '1');
    }
    $ready = true;
}

/** 회원을 지울 때(트랜잭션 안에서 불러도 된다) */
function push_forget($userId)
{
    if (setting('push_tables') !== '1') return;
    q('DELETE FROM br_push_devices WHERE user_id=?', [$userId]);
    q('DELETE FROM br_push_prefs WHERE user_id=?', [$userId]);
}

function push_prefs($userId)
{
    $p = row('SELECT * FROM br_push_prefs WHERE user_id=?', [$userId]);
    return ['daily' => $p ? (bool)$p['daily'] : true, 'daily_at' => $p ? $p['daily_at'] : BR_PUSH_AT, 'gift' => $p ? (bool)$p['gift'] : true];
}

/** 예약 실행의 열쇠. 설치 키에서 만들어 따로 저장하지 않는다 */
function push_tick_key()
{
    $k = (string)cfg('setup_key', '');
    if (strlen($k) < 12) return null; // 견본 값('change-me')으로는 열지 않는다
    return hash_hmac('sha256', 'push-tick', $k);
}

// ---------- 암호화 ----------
function b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_decode($s) { return base64_decode(strtr((string)$s, '-_', '+/'), true); }

function push_new_key()
{
    $o = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    if (cfg('openssl_cnf')) $o['config'] = cfg('openssl_cnf'); // 윈도우에서만 필요
    $key = openssl_pkey_new($o);
    if (!$key) throw new RuntimeException('푸시 열쇠를 만들지 못함: ' . openssl_error_string());
    return $key;
}
/** 공개 열쇠를 65바이트(0x04 + x + y)로 */
function push_raw_public($key)
{
    $ec = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}
/** 65바이트 공개 열쇠 → openssl 열쇠. 곡선 위의 점이 아니면 false */
function push_public_key($raw)
{
    if (!is_string($raw) || strlen($raw) !== 65 || $raw[0] !== "\x04") return false;
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
}

/** 이 사이트의 서명 열쇠(처음 한 번 만들어 보관). 바뀌면 모든 기기가 다시 등록해야 한다 */
function push_vapid()
{
    static $v = null;
    if ($v) return $v;
    $v = json_decode(setting('push_vapid'), true);
    if (!$v) {
        $key = push_new_key();
        $o = cfg('openssl_cnf') ? ['config' => cfg('openssl_cnf')] : null;
        if (!openssl_pkey_export($key, $pem, null, $o)) throw new RuntimeException('푸시 열쇠를 저장하지 못함');
        q('INSERT IGNORE INTO br_settings (k, v) VALUES (?, ?)', ['push_vapid', json_encode(['private' => $pem, 'public' => b64u(push_raw_public($key))])]);
        $v = json_decode(setting('push_vapid'), true); // 동시에 만들었으면 먼저 저장된 것
    }
    return $v;
}

/** ECDSA 서명을 DER 에서 r|s 64바이트로 */
function push_der_to_raw($der)
{
    $at = 2;
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$at + 1]);
        $out .= str_pad(ltrim(substr($der, $at + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
        $at += 2 + $len;
    }
    return $out;
}
function push_auth_header($endpoint)
{
    static $made = [];
    $u = parse_url($endpoint);
    $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    if (isset($made[$aud])) return $made[$aud];
    $v = push_vapid();
    $site = 'https://' . preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') . base_path();
    $body = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $site], JSON_UNESCAPED_SLASHES));
    openssl_sign($body, $der, $v['private'], OPENSSL_ALGO_SHA256);
    return $made[$aud] = "Authorization: vapid t=$body." . b64u(push_der_to_raw($der)) . ", k={$v['public']}";
}
function push_encrypt($text, $p256dh, $auth)
{
    $theirs = b64u_decode($p256dh);
    $key = push_new_key();
    $mine = push_raw_public($key);
    $shared = openssl_pkey_derive(push_public_key($theirs), $key, 32);
    if ($shared === false) throw new RuntimeException('푸시 암호화 실패');
    $salt = random_bytes(16);
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $theirs . $mine, b64u_decode($auth));
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $sealed = openssl_encrypt($text . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $mine . $sealed . $tag;
}

// ---------- 기기 ----------
/** 브라우저 회사의 푸시 서버 주소만 받는다(회원이 넣은 주소로 서버가 요청을 보내므로) */
function push_endpoint_ok($url)
{
    $test = cfg('push_test_endpoint'); // 시험에서만 쓰는 가짜 푸시 서버
    if ($test && strncmp($url, $test, strlen($test)) === 0) return true;
    if (strlen($url) > 1000 || !preg_match('~^https://([a-z0-9.-]+)/[\x21-\x7e]*$~', $url, $m)) return false;
    return (bool)preg_match('~^(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|([a-z0-9-]+\.)+push\.apple\.com|([a-z0-9-]+\.)+notify\.windows\.com)$~', $m[1]);
}

/**
 * 여러 기기에 한꺼번에 보낸다. $jobs: [[기기 행, 내용 배열], ...]
 * 없어진 기기(404·410)는 지운다. 돌려주는 값: 기기 번호 → 'ok' | 'gone' | 'fail'
 */
function push_send(array $jobs, $ttl, $timeout = 5)
{
    $result = [];
    foreach (array_chunk($jobs, 20) as $chunk) {
        $multi = curl_multi_init();
        $open = [];
        foreach ($chunk as [$d, $data]) {
            $result[$d['id']] = 'fail';
            try {
                $body = push_encrypt(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $d['p256dh'], $d['auth']);
                $head = push_auth_header($d['endpoint']);
            } catch (Throwable $e) {
                error_log('[br] ' . $e->getMessage());
                continue;
            }
            $c = curl_init($d['endpoint']);
            curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => $timeout, CURLOPT_TIMEOUT => $timeout,
                CURLOPT_HTTPHEADER => [$head, 'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', "TTL: $ttl", 'Urgency: high', 'Expect:']]);
            curl_multi_add_handle($multi, $c);
            $open[] = [$c, $d];
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) curl_multi_select($multi, 0.5);
        } while ($running && $status === CURLM_OK);
        foreach ($open as [$c, $d]) {
            $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            if ($code >= 200 && $code < 300) $result[$d['id']] = 'ok';
            elseif ($code === 404 || $code === 410) {
                $result[$d['id']] = 'gone';
                q('DELETE FROM br_push_devices WHERE id=?', [$d['id']]);
            } else error_log('[br] 푸시 실패 ' . parse_url($d['endpoint'], PHP_URL_HOST) . " $code " . curl_error($c) . ' ' . substr((string)curl_multi_getcontent($c), 0, 200));
            curl_multi_remove_handle($multi, $c);
        }
        curl_multi_close($multi);
    }
    return $result;
}
function push_to_user($userId, array $data, $ttl)
{
    $jobs = [];
    foreach (rows('SELECT * FROM br_push_devices WHERE user_id=?', [$userId]) as $d) $jobs[] = [$d, $data];
    return $jobs ? push_send($jobs, $ttl) : [];
}

/** 열매 선물을 받은 사람에게. 알림이 안 되어도 선물은 그대로 된다 */
function push_gift($from, $to, $qty)
{
    try {
        if (setting('push_tables') !== '1') return;
        $u = row("SELECT prefs FROM br_users WHERE id=? AND status='active'", [$to]);
        // 일반 버전 화면에는 선물이 나오지 않는다
        if (!$u || (json_decode($u['prefs'] ?: '{}', true)['mode'] ?? 'character') !== 'character' || !push_prefs($to)['gift']) return;
        $name = val('SELECT name FROM br_users WHERE id=?', [$from]);
        push_to_user($to, ['title' => '열매 선물이 왔어요', 'body' => "{$name} 님이 열매 {$qty}개를 보냈어요.", 'tag' => 'gift'], 86400);
    } catch (Throwable $e) {
        error_log('[br] ' . $e);
    }
}

// ---------- 매일 읽기 알림 ----------
/** 읽을 곳을 짧게: '창세기 1–3장, 시편 5편 외 2곳' */
function push_range_text(array $items)
{
    $runs = [];
    foreach ($items as $i) {
        $last = count($runs) - 1;
        if (!$i['v_from'] && $last >= 0 && !$runs[$last]['v'] && $runs[$last]['b'] === $i['book'] && $runs[$last]['z'] + 1 === $i['chapter']) $runs[$last]['z']++;
        else $runs[] = ['b' => $i['book'], 'a' => $i['chapter'], 'z' => $i['chapter'], 'v' => $i['v_from'] ? " {$i['v_from']}–{$i['v_to']}절" : ''];
    }
    $text = [];
    foreach (array_slice($runs, 0, 3) as $r) {
        $text[] = br_books()[$r['b'] - 1][0] . ' ' . $r['a'] . ($r['z'] > $r['a'] ? "–{$r['z']}" : '') . ($r['b'] === 19 ? '편' : '장') . $r['v'];
    }
    return implode(', ', $text) . (count($runs) > 3 ? ' 외 ' . (count($runs) - 3) . '곳' : '');
}
/** 오늘 분량 중 아직 안 읽은 곳(여러 통독에 겹치면 한 번). 읽을 것이 없으면 빈 배열 */
function push_today_left($userId)
{
    $out = [];
    foreach (rows("SELECT * FROM br_enrollments WHERE user_id=? AND status='active' ORDER BY id DESC", [$userId]) as $e) {
        $plan = plan_row($e['plan_id']);
        $marks = load_marks($userId);
        $day = day_on($e, today());
        if (!is_reading_date(today(), (int)$e['weekdays']) || $day < 1 || $day > enrollment_days($e, $plan)) continue;
        foreach (day_items(enrollment_items($e, $plan), $marks, $day) as $i) {
            if (!$i['done']) $out["{$i['book']}-{$i['chapter']}-{$i['v_from']}"] = $i;
        }
    }
    return array_values($out);
}

/** 알림 시각이 된 회원에게 보낸다. 여러 번 불러도 하루에 한 번만 나간다 */
function push_daily()
{
    $now = time();
    $from = date('Y-m-d', $now - BR_PUSH_LATE) === today() ? date('H:i', $now - BR_PUSH_LATE) : '00:00';
    $due = rows("SELECT p.user_id FROM br_push_prefs p JOIN br_users u ON u.id=p.user_id
        WHERE p.daily=1 AND u.status='active' AND p.daily_at BETWEEN ? AND ? AND (p.daily_done IS NULL OR p.daily_done < ?)
        AND EXISTS (SELECT 1 FROM br_push_devices d WHERE d.user_id=p.user_id) ORDER BY p.daily_at, p.user_id LIMIT " . BR_PUSH_BATCH,
        [$from, date('H:i', $now), today()]);
    $sent = 0;
    foreach (array_chunk(array_column($due, 'user_id'), 20) as $users) {
        $jobs = $owner = [];
        foreach ($users as $id) {
            // 먼저 표시해 두어 겹쳐 실행돼도 두 번 보내지 않는다
            if (!q('UPDATE br_push_prefs SET daily_done=? WHERE user_id=? AND (daily_done IS NULL OR daily_done < ?)', [today(), $id, today()])->rowCount()) continue;
            $left = push_today_left($id);
            if (!$left) continue;
            $data = ['title' => '오늘 읽을 말씀', 'body' => push_range_text($left), 'tag' => 'daily'];
            foreach (rows('SELECT * FROM br_push_devices WHERE user_id=?', [$id]) as $d) {
                $jobs[] = [$d, $data];
                $owner[$d['id']] = $id;
            }
        }
        $byUser = [];
        foreach (push_send($jobs, BR_PUSH_LATE) as $device => $r) $byUser[$owner[$device]][] = $r;
        foreach ($byUser as $id => $r) {
            if (in_array('ok', $r, true)) $sent++;
            // 푸시 서버가 잠시 안 되는 것이면 다음 실행 때 다시
            elseif (in_array('fail', $r, true)) q('UPDATE br_push_prefs SET daily_done=NULL WHERE user_id=?', [$id]);
        }
    }
    return ['due' => count($due), 'sent' => $sent];
}
