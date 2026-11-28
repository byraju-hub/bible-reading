<?php
// 형광펜: 회원마다 절 단위로 색(1~5)을 저장한다. 역본과 관계없이 같은 절에 보인다.

function highlight_place($book, $ch)
{
    if ($book < 1 || $book > 66 || $ch < 1 || $ch > chapter_count($book)) throw new ApiError('없는 장입니다.', 422);
}
function highlight_list($book, $ch)
{
    $out = [];
    foreach (q('SELECT verse, color FROM br_highlights WHERE user_id=? AND book=? AND chapter=? ORDER BY verse', [uid(), $book, $ch]) as $r) {
        $out[] = [(int)$r['verse'], (int)$r['color']];
    }
    return ['highlights' => $out];
}

route('GET', '/highlights', function () {
    $book = int_get('book');
    $ch = int_get('ch');
    highlight_place($book, $ch);
    return highlight_list($book, $ch);
});

/** color 0 = 지우기 */
route('POST', '/highlight', function () {
    $book = int_input('book');
    $ch = int_input('chapter');
    highlight_place($book, $ch);
    $color = int_input('color', -1);
    if ($color < 0 || $color > 5) throw new ApiError('색을 고르세요.', 422);
    $verses = input('verses', []);
    if (!is_array($verses) || !$verses || count($verses) > 200) throw new ApiError('절을 고르세요.', 422);
    // 한 장의 절은 176(시편 119편)까지
    $verses = array_values(array_unique(array_filter(array_map('intval', $verses), function ($v) { return $v >= 1 && $v <= 200; })));
    if (!$verses) throw new ApiError('절을 고르세요.', 422);
    db()->beginTransaction();
    foreach ($verses as $v) {
        if ($color) {
            q('INSERT INTO br_highlights (user_id, book, chapter, verse, color, updated_at) VALUES (?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE color = VALUES(color), updated_at = VALUES(updated_at)', [uid(), $book, $ch, $v, $color, now()]);
        } else {
            q('DELETE FROM br_highlights WHERE user_id=? AND book=? AND chapter=? AND verse=?', [uid(), $book, $ch, $v]);
        }
    }
    db()->commit();
    return highlight_list($book, $ch);
});
