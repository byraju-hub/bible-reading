<?php
// 본문은 저작권 역본이라 로그인한 회원에게만 내려 준다. data/ 는 웹에서 직접 열 수 없다.

route('GET', '/bible/books', function () {
    $out = [];
    foreach (br_books() as $i => $b) {
        $out[] = ['id' => $i + 1, 'name' => $b[0], 'abbr' => $b[3], 'en' => $b[5] ? end_english($b) : $b[1], 'chapters' => chapter_count($i + 1)];
    }
    return ['books' => $out];
});

function end_english(array $b)
{
    foreach ($b[5] as $n) if (preg_match('/^[1-3]?[A-Za-z ]{3,}$/', $n)) return preg_replace('/^([1-3])/', '$1 ', $n);
    return $b[1];
}

route('GET', '/bible/chapter', function () {
    $ver = (string)($_GET['ver'] ?? '');
    $book = int_get('book');
    $ch = int_get('ch');
    if (!in_array($ver, ['krv', 'easy', 'niv'], true) || $book < 1 || $book > 66 || $ch < 1 || $ch > chapter_count($book)) {
        throw new ApiError('없는 본문입니다.', 404);
    }
    $file = BR_DATA . "/bible/$ver/$book.json";
    if (!is_file($file)) throw new ApiError('본문 자료가 서버에 없습니다.', 503, 'no_bible');
    $etag = '"' . $ver . '-' . $book . '-' . $ch . '-' . filemtime($file) . '"';
    session_write_close();
    header_remove('Pragma');
    header_remove('Expires');
    header('Cache-Control: private, max-age=604800');
    header("ETag: $etag");
    if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); return false; }
    $data = json_decode(file_get_contents($file), true);
    return ['v' => $ver, 'b' => $book, 'c' => $ch, 'vs' => $data['chapters'][(string)$ch] ?? []];
});
