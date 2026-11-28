<?php
// 소개 페이지(docs/)의 통독표 그림에 쓰는 자료를 실제 서버 코드로 만든다.
// 사용: php -d extension=mbstring tools/build_site_data.php

$lib = __DIR__ . '/../server/api/lib';
require "$lib/core.php";
require "$lib/plans.php";

// 책·장 → 성경 전체에서 몇 번째 장인지(0~1188)
$offset = [];
$n = 0;
for ($b = 1; $b <= 66; $b++) { $offset[$b] = $n; $n += chapter_count($b); }
$names = array_column(br_books(), 0);

$all = range(1, 66);
$ot = range(1, 39);
$nt = range(40, 66);
$csv = function ($f) use ($lib) { return parse_plan_csv(file_get_contents("$lib/$f.csv"))[1]; };
$horner = function () {
    $out = [];
    for ($d = 1; $d <= 365; $d++) foreach (horner_lists() as [$label, $units]) $out[$d][] = $units[($d - 1) % count($units)];
    return $out;
};
$both = function () use ($ot, $nt) {
    $a = split_by_verses(chapter_units($ot), 365);
    $b = spread_sparse(chapter_units($nt), 365);
    foreach ($a as $d => &$items) $items = array_merge($items, $b[$d] ?? []);
    return $a;
};
$plans = [
    ['성경 순서 1년', '창세기부터 요한계시록까지 차례대로 읽습니다.', 365, split_by_verses(chapter_units($all), 365)],
    ['맥체인', '하루 네 곳을 읽어 1년에 구약 한 번, 신약과 시편은 두 번 읽습니다.', 365, $csv('mccheyne')],
    ['역사순', '사건이 일어난 순서대로 읽습니다. 욥기는 창세기 사이에, 선지서는 왕들의 시대에 놓습니다.', 365, $csv('chronological')],
    ['구약·신약 함께', '날마다 구약을 읽으며 신약을 함께 읽습니다.', 365, $both()],
    ['90일', '석 달 동안 집중해서 성경 순서대로 한 번 읽습니다.', 90, split_by_verses(chapter_units($all), 90)],
    ['신약 90일', '마태복음부터 요한계시록까지 석 달 동안 읽습니다.', 90, split_by_verses(chapter_units($nt), 90)],
    ['신약 하루 한 장', '처음 시작하는 분께 맞게 하루 한 장씩 260일 읽습니다.', 260, split_by_verses(chapter_units($nt), 260)],
    ['호너 시스템', '열 목록에서 하루 한 장씩 골라, 날마다 새로운 조합으로 읽습니다.', 365, $horner()],
    ['2년', '하루 한두 장씩 천천히 한 번 읽습니다.', 730, split_by_verses(chapter_units($all), 730)],
];

$out = [];
foreach ($plans as [$name, $desc, $days, $items]) {
    $list = [];
    $total = 0;
    for ($d = 1; $d <= $days; $d++) {
        $list[] = array_values(array_map(function ($it) use ($offset) { return $offset[$it[0]] + $it[1] - 1; }, $items[$d] ?? []));
        $total += count($items[$d] ?? []);
    }
    $first = array_map(function ($it) use ($names) {
        $unit = $it[0] === 19 ? '편' : '장';
        return $names[$it[0] - 1] . ' ' . $it[1] . $unit;
    }, $items[1]);
    $out[] = ['name' => $name, 'desc' => $desc, 'days' => $days, 'perDay' => round($total / $days, 1), 'first' => $first, 'items' => $list];
}
$js = '// tools/build_site_data.php 가 만든 파일. 직접 고치지 않는다.' . "\n"
    . 'window.PLANS = ' . json_encode($out, JSON_UNESCAPED_UNICODE) . ";\n";
file_put_contents(__DIR__ . '/../docs/plans-data.js', $js);
foreach ($out as $p) echo "{$p['name']}: {$p['days']}일, 하루 {$p['perDay']}장, 첫날 " . implode(', ', array_slice($p['first'], 0, 4)) . "\n";
echo strlen($js), " bytes\n";
