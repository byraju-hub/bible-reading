<?php
// 역본: data/bible/{code}/ 에 본문이 있는 것만 쓴다.

function br_version_list()
{
    // 순서 = 화면에 보이는 순서
    return [
        'krv' => ['name' => '개역개정', 'lang' => 'ko', 'credit' => '개역개정 ⓒ 대한성서공회'],
        'easy' => ['name' => '쉬운성경', 'lang' => 'ko', 'credit' => '쉬운성경 ⓒ 아가페'],
        'niv' => ['name' => 'NIV', 'lang' => 'en', 'credit' => 'NIV ⓒ Biblica'],
        'kor61' => ['name' => '개역한글', 'lang' => 'ko', 'credit' => '개역한글 대한성서공회(1961)'],
        'web' => ['name' => 'WEB', 'lang' => 'en', 'credit' => 'WEB 퍼블릭 도메인'],
    ];
}
function available_versions()
{
    static $found = null;
    if ($found === null) {
        $found = array_filter(br_version_list(), function ($code) {
            return is_file(BR_DATA . "/bible/$code/1.json");
        }, ARRAY_FILTER_USE_KEY);
    }
    return $found;
}
/** 기본 본문: 개역개정이 있으면 그것, 없으면 함께 배포하는 개역한글 */
function base_version()
{
    $have = available_versions();
    foreach (['krv', 'kor61'] as $code) if (isset($have[$code])) return $code;
    return $have ? array_keys($have)[0] : 'kor61';
}
function bible_info()
{
    $list = [];
    foreach (available_versions() as $code => $v) $list[] = ['code' => $code] + $v;
    return ['base' => base_version(), 'versions' => $list];
}
