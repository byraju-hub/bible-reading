<?php
// 통독표: 책 정보, 자동 분배, CSV, 항목 읽기.

function br_books()
{
    static $books = null;
    if ($books === null) $books = json_decode(file_get_contents(__DIR__ . '/books.json'), true);
    return $books;
}
function br_verse_counts()
{
    static $vc = null;
    if ($vc === null) $vc = json_decode(file_get_contents(__DIR__ . '/verse_counts.json'), true);
    return $vc;
}
function chapter_count($book) { return count(br_verse_counts()[$book - 1] ?? []); }

/** 책 번호 목록 → [[book, chapter], ...] */
function chapter_units(array $books)
{
    $out = [];
    foreach ($books as $b) {
        for ($c = 1, $n = chapter_count($b); $c <= $n; $c++) $out[] = [$b, $c];
    }
    return $out;
}

/** 순서를 지키며 가중치(절 수)가 고르게 days 묶음으로 나눈다. 항목 수 >= days 여야 한다. */
function split_weighted(array $list, array $w, $days)
{
    $n = count($list);
    $total = array_sum($w);
    $done = 0;
    $i = 0;
    $out = [];
    for ($d = 1; $d <= $days; $d++) {
        $target = $total * $d / $days;
        $day = [$list[$i]];
        $done += $w[$i];
        $i++;
        while ($i < $n && $n - $i > $days - $d && $done + $w[$i] / 2 <= $target) {
            $day[] = $list[$i];
            $done += $w[$i];
            $i++;
        }
        if ($d === $days) while ($i < $n) $day[] = $list[$i++];
        $out[$d] = $day;
    }
    return $out;
}
function split_by_verses(array $units, $days)
{
    $vc = br_verse_counts();
    $w = [];
    foreach ($units as [$b, $c]) $w[] = $vc[$b - 1][$c - 1];
    return split_weighted($units, $w, $days);
}

/** 한 날에 같은 장이 두 번 들어가면 하나로 합친다(읽음 기록은 날·책·장 단위). */
function merge_same_chapter(array $items)
{
    $out = [];
    foreach ($items as $it) {
        $k = "{$it[0]}-{$it[1]}";
        if (!isset($out[$k])) { $out[$k] = $it; continue; }
        $a = $out[$k];
        $from = $to = 0;
        // 이어지는 절 범위면 합치고, 그 밖에는 장 전체
        if ($a[2] && $it[2] && $it[2] <= $a[3] + 1 && $a[2] <= $it[3] + 1) {
            $from = min($a[2], $it[2]);
            $to = max($a[3], $it[3]);
            if ($from === 1 && $to >= br_verse_counts()[$it[0] - 1][$it[1] - 1]) $from = $to = 0;
        }
        $out[$k][2] = $from;
        $out[$k][3] = $to;
    }
    return array_values($out);
}

/** 통독표 전체 분량을 순서대로 n 일에 다시 나눈다. */
function redistribute(array $plan, $n)
{
    static $cache = [];
    $key = "{$plan['id']}-$n";
    if (isset($cache[$key])) return $cache[$key];
    $items = plan_items($plan);
    $vc = br_verse_counts();
    $flat = $w = [];
    for ($d = 1; $d <= (int)$plan['days']; $d++) {
        foreach ($items[$d] ?? [] as $it) {
            $it += [2 => 0, 3 => 0, 4 => ''];
            $flat[] = $it;
            $w[] = $it[2] ? $it[3] - $it[2] + 1 : $vc[$it[0] - 1][$it[1] - 1];
        }
    }
    $days = count($flat) >= $n ? split_weighted($flat, $w, $n) : spread_sparse($flat, $n);
    return $cache[$key] = array_map('merge_same_chapter', $days);
}

/** 장 수가 days 보다 적은 흐름: 고르게 띄워서 배치(빈 날 허용) */
function spread_sparse(array $units, $days)
{
    $out = [];
    $n = count($units);
    foreach ($units as $i => $u) $out[intdiv($i * $days, $n) + 1][] = $u;
    return $out;
}

/** 호너 시스템: 열 목록에서 하루 한 장씩 */
function horner_lists()
{
    static $lists = null;
    if ($lists === null) {
        $lists = [
            ['복음서', range(40, 43)], ['모세오경', range(1, 5)],
            ['서신 1', [45, 46, 47, 48, 49, 50, 51, 58]], ['서신 2', [52, 53, 54, 55, 56, 57, 59, 60, 61, 62, 63, 64, 65, 66]],
            ['지혜서', [18, 21, 22]], ['시편', [19]], ['잠언', [20]],
            ['역사서', range(6, 17)], ['선지서', range(23, 39)], ['사도행전', [44]],
        ];
        foreach ($lists as &$l) $l[1] = chapter_units($l[1]);
        unset($l);
    }
    return $lists;
}

/**
 * 통독표의 일차별 항목. [day => [[book, chapter, v_from, v_to, label], ...]]
 * 읽을 것이 없는 날은 빠질 수 있다.
 */
function plan_items(array $plan)
{
    static $cache = [];
    $id = (int)$plan['id'];
    if (isset($cache[$id])) return $cache[$id];
    $out = [];
    if ($plan['kind'] === 'cycle') {
        for ($d = 1; $d <= (int)$plan['days']; $d++) {
            foreach (horner_lists() as [$label, $units]) {
                [$b, $c] = $units[($d - 1) % count($units)];
                $out[$d][] = [$b, $c, 0, 0, $label];
            }
        }
    } else {
        $st = q('SELECT day_no, book, chapter, v_from, v_to, label FROM br_plan_items WHERE plan_id=? ORDER BY day_no, seq', [$id]);
        foreach ($st as $r) {
            $out[(int)$r['day_no']][] = [(int)$r['book'], (int)$r['chapter'], (int)$r['v_from'], (int)$r['v_to'], $r['label']];
        }
    }
    return $cache[$id] = $out;
}

/** $days: [day => [[book, chapter, v_from?, v_to?, label?], ...]] */
function save_plan_items($planId, array $days)
{
    q('DELETE FROM br_plan_items WHERE plan_id=?', [$planId]);
    $buf = [];
    $flush = function () use (&$buf) {
        if (!$buf) return;
        $ph = implode(',', array_fill(0, count($buf), '(?,?,?,?,?,?,?,?)'));
        q("INSERT INTO br_plan_items (plan_id, day_no, seq, book, chapter, v_from, v_to, label) VALUES $ph", array_merge(...$buf));
        $buf = [];
    };
    foreach ($days as $d => $items) {
        $seq = 0;
        foreach ($items as $it) {
            $buf[] = [$planId, $d, ++$seq, $it[0], $it[1], $it[2] ?? 0, $it[3] ?? 0, $it[4] ?? ''];
            if (count($buf) >= 300) $flush();
        }
    }
    $flush();
}

/** CSV(day,seq,book,chapter,v_from,v_to,label) → [days, items]. book 은 번호나 책 이름·약어. */
function parse_plan_csv($text)
{
    $names = [];
    foreach (br_books() as $i => $b) {
        foreach (array_merge([$b[0], $b[1], $b[3]], $b[5]) as $n) $names[mb_strtolower($n)] = $i + 1;
    }
    $days = [];
    $seen = [];
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    foreach (preg_split('/\r\n|\n|\r/', $text) as $no => $line) {
        if (trim($line) === '') continue;
        $f = array_map('trim', str_getcsv($line, ',', '"', '\\'));
        if ($no === 0 && !is_numeric($f[0])) continue; // 머리글
        $line1 = $no + 1;
        if (count($f) < 4) throw new ApiError("{$line1}번째 줄: 칸이 모자랍니다.", 422);
        $d = (int)$f[0];
        $b = is_numeric($f[2]) ? (int)$f[2] : ($names[mb_strtolower($f[2])] ?? 0);
        $c = (int)$f[3];
        $vf = (int)($f[4] ?? 0);
        $vt = (int)($f[5] ?? 0);
        if ($d < 1 || $d > 1500) throw new ApiError("{$line1}번째 줄: 일차는 1~1500 입니다.", 422);
        if ($b < 1 || $b > 66 || $c < 1 || $c > chapter_count($b)) throw new ApiError("{$line1}번째 줄: 책·장이 올바르지 않습니다.", 422);
        $max = br_verse_counts()[$b - 1][$c - 1];
        if ($vf < 0 || $vt < 0 || $vf > $max || $vt > $max || ($vt && $vt < $vf)) throw new ApiError("{$line1}번째 줄: 절 범위가 올바르지 않습니다.", 422);
        if (isset($seen["$d-$b-$c"])) throw new ApiError("{$line1}번째 줄: 같은 날에 같은 장이 두 번 있습니다.", 422);
        $seen["$d-$b-$c"] = true;
        $days[$d][] = [(int)($f[1] ?: count($days[$d] ?? []) + 1), [$b, $c, $vf, $vt, mb_substr($f[6] ?? '', 0, 30)]];
    }
    if (!$days) throw new ApiError('읽을 항목이 없습니다.', 422);
    ksort($days);
    foreach ($days as &$items) {
        usort($items, function ($a, $b) { return $a[0] <=> $b[0]; });
        $items = array_column($items, 1);
    }
    unset($items);
    return [max(array_keys($days)), $days];
}

/** 처음 설치할 때 넣는 기본 통독표. 이미 있는 slug 는 건너뛴다. */
function seed_plans()
{
    $all = range(1, 66);
    $ot = range(1, 39);
    $nt = range(40, 66);
    $defs = [
        ['canon-1y', '성경 순서 1년 1독', '창세기부터 요한계시록까지 차례대로 읽습니다.', 365,
            function () use ($all) { return split_by_verses(chapter_units($all), 365); }],
        ['mccheyne', '맥체인 성경읽기', '하루 네 곳. 1년에 구약 한 번, 신약과 시편은 두 번 읽습니다.', 365,
            function () { return parse_plan_csv(file_get_contents(__DIR__ . '/mccheyne.csv'))[1]; }],
        ['chronological', '역사순 1년', '사건이 일어난 순서대로. 욥기는 창세기 사이에, 선지서는 왕들의 시대에 읽습니다.', 365,
            function () { return parse_plan_csv(file_get_contents(__DIR__ . '/chronological.csv'))[1]; }],
        ['otnt-1y', '구약·신약 함께 1년', '날마다 구약을 읽으며 신약을 함께 읽습니다.', 365,
            function () use ($ot, $nt) {
                $a = split_by_verses(chapter_units($ot), 365);
                $b = spread_sparse(chapter_units($nt), 365);
                foreach ($a as $d => &$items) $items = array_merge($items, $b[$d] ?? []);
                unset($items);
                return $a;
            }],
        ['d90', '90일 통독', '석 달 동안 집중해서 성경 순서대로 한 번 읽습니다.', 90,
            function () use ($all) { return split_by_verses(chapter_units($all), 90); }],
        ['nt-90', '신약 90일', '마태복음부터 요한계시록까지 석 달.', 90,
            function () use ($nt) { return split_by_verses(chapter_units($nt), 90); }],
        ['nt-260', '신약 하루 한 장', '처음 시작하는 분께. 하루 한 장씩 260일.', 260,
            function () use ($nt) { return split_by_verses(chapter_units($nt), 260); }],
        ['horner', '호너 시스템', '열 목록에서 하루 한 장씩, 날마다 새로운 조합으로 읽습니다.', 365, null],
        ['canon-2y', '2년 1독', '하루 한두 장씩 천천히 한 번 읽습니다.', 730,
            function () use ($all) { return split_by_verses(chapter_units($all), 730); }],
    ];
    $added = 0;
    foreach ($defs as $sort => [$slug, $name, $desc, $days, $gen]) {
        if (val('SELECT id FROM br_plans WHERE slug=?', [$slug])) continue;
        db()->beginTransaction();
        q('INSERT INTO br_plans (slug, name, description, kind, days, is_public, sort, created_at) VALUES (?,?,?,?,?,1,?,?)',
            [$slug, $name, $desc, $gen ? 'fixed' : 'cycle', $days, ($sort + 1) * 10, now()]);
        if ($gen) save_plan_items(last_id(), $gen());
        db()->commit();
        $added++;
    }
    return $added;
}
