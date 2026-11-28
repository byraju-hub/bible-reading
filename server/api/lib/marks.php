<?php
// 읽음 표시: 회원마다 성경 한 권. (책, 장, 회차)에 읽은 절 범위를 남긴다. v_from = 0 은 장 전체.
// 회차는 한 통독표 안에서 같은 부분을 몇 번째 읽는지(맥체인의 신약·시편 두 번째 = 2).
// 어느 통독·화면에서 체크해도 같은 표시가 보인다.
// cycle 0 이 지금 읽는 중, 그 밖은 "처음부터 다시 읽기"로 보관한 지난 기록이다.

function verse_max($book, $ch) { return br_verse_counts()[$book - 1][$ch - 1]; }
/** (0,0) → 장 전체 [1, max] */
function verse_range($book, $ch, $from, $to) { return $from ? [(int)$from, (int)$to] : [1, verse_max($book, $ch)]; }

/** 겹치거나 이어지는 범위를 합친다 */
function union_ranges(array $ranges)
{
    sort($ranges);
    $out = [];
    foreach ($ranges as [$a, $z]) {
        $n = count($out);
        if ($n && $a <= $out[$n - 1][1] + 1) $out[$n - 1][1] = max($out[$n - 1][1], $z);
        else $out[] = [$a, $z];
    }
    return $out;
}
function covers(array $ranges, $a, $z)
{
    foreach (union_ranges($ranges) as [$x, $y]) if ($x <= $a && $y >= $z) return true;
    return false;
}

/** ["책-장" => [회차 => [[a, z], ...]]]. $fresh 는 저장 직후 다시 읽을 때 */
function user_marks($userId, $fresh = false)
{
    static $cache = [];
    if ($fresh || !isset($cache[$userId])) $cache[$userId] = load_marks($userId);
    return $cache[$userId];
}

/** 캐시 없이 읽기: 여러 회원을 차례로 계산할 때 */
function load_marks($userId)
{
    $out = [];
    foreach (q('SELECT book, chapter, round, v_from, v_to FROM br_marks WHERE user_id=? AND cycle=0', [$userId]) as $r) {
        $out["{$r['book']}-{$r['chapter']}"][(int)$r['round']][] = verse_range($r['book'], $r['chapter'], $r['v_from'], $r['v_to']);
    }
    return $out;
}

/** 통독 항목 [book, chapter, v_from, v_to, label, 회차] 를 읽었는지 */
function item_done(array $marks, array $it)
{
    $ranges = $marks["{$it[0]}-{$it[1]}"][$it[5]] ?? [];
    if (!$ranges) return false;
    [$a, $z] = verse_range($it[0], $it[1], $it[2], $it[3]);
    return covers($ranges, $a, $z);
}

/** 장 전체를 다 읽은 회차 수 */
function rounds_read(array $byRound, $book, $ch)
{
    $n = 0;
    foreach ($byRound as $ranges) if (covers($ranges, 1, verse_max($book, $ch))) $n++;
    return $n;
}

function add_mark($userId, $book, $ch, $round, $from, $to, $version, $at)
{
    q('INSERT INTO br_marks (user_id, book, chapter, round, v_from, v_to, version, read_at) VALUES (?,?,?,?,?,?,?,?)
       ON DUPLICATE KEY UPDATE v_to = GREATEST(v_to, VALUES(v_to))', [$userId, $book, $ch, $round, $from, $to, $version, $at]);
}

/** 한 회차에서 절 범위를 지우고 남는 부분은 다시 남긴다 */
function remove_mark($userId, $book, $ch, $round, $from, $to)
{
    $list = rows('SELECT * FROM br_marks WHERE user_id=? AND cycle=0 AND book=? AND chapter=? AND round=? ORDER BY read_at', [$userId, $book, $ch, $round]);
    if (!$list) return;
    [$a, $z] = verse_range($book, $ch, $from, $to);
    $have = [];
    foreach ($list as $r) $have[] = verse_range($book, $ch, $r['v_from'], $r['v_to']);
    db()->beginTransaction();
    q('DELETE FROM br_marks WHERE user_id=? AND cycle=0 AND book=? AND chapter=? AND round=?', [$userId, $book, $ch, $round]);
    foreach (union_ranges($have) as [$x, $y]) {
        foreach ([[$x, min($y, $a - 1)], [max($x, $z + 1), $y]] as [$s, $t]) {
            if ($s <= $t) add_mark($userId, $book, $ch, $round, $s, $t, $list[0]['version'], $list[0]['read_at']);
        }
    }
    db()->commit();
}
