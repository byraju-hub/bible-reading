<?php
// 묵상 메모: 한 장 안의 절 하나 이상에 500자까지. 본인만 볼 수 있다(관리자용 조회 없음).

define('BR_NOTE_MAX', 500);
define('BR_NOTE_LIMIT', 5000); // 회원당 메모 수

function note_public(array $n)
{
    return ['id' => (int)$n['id'], 'book' => (int)$n['book'], 'chapter' => (int)$n['chapter'],
        'verses' => array_map('intval', explode(',', $n['verses'])), 'body' => $n['body'],
        'created_at' => $n['created_at'], 'updated_at' => $n['updated_at']];
}
function chapter_notes($book, $ch)
{
    $list = rows('SELECT * FROM br_notes WHERE user_id=? AND book=? AND chapter=? ORDER BY verse_from, id', [uid(), $book, $ch]);
    return ['notes' => array_map('note_public', $list)];
}
function note_body()
{
    $v = input('body', '');
    if (!is_string($v)) throw new ApiError('잘못된 요청입니다.', 400);
    $v = trim(str_replace(["\r\n", "\r"], "\n", $v));
    if ($v === '') throw new ApiError('메모를 적어 주세요.', 422);
    if (mb_strlen($v) > BR_NOTE_MAX) throw new ApiError('메모는 ' . BR_NOTE_MAX . '자까지입니다.', 422);
    return $v;
}
function my_note($id)
{
    $n = row('SELECT * FROM br_notes WHERE id=? AND user_id=?', [$id, uid()]);
    if (!$n) throw new ApiError('없는 메모입니다.', 404);
    return $n;
}

route('GET', '/notes', function () {
    $book = int_get('book');
    $ch = int_get('ch');
    highlight_place($book, $ch);
    return chapter_notes($book, $ch);
});

/** 모아 보기: 최근에 고친 순서로 30개씩 */
route('GET', '/notes/all', function () {
    $page = max(0, int_get('page'));
    $list = rows('SELECT * FROM br_notes WHERE user_id=? ORDER BY updated_at DESC, id DESC LIMIT 31 OFFSET ' . ($page * 30), [uid()]);
    return ['notes' => array_map('note_public', array_slice($list, 0, 30)), 'more' => count($list) > 30,
        'total' => (int)val('SELECT COUNT(*) FROM br_notes WHERE user_id=?', [uid()])];
});

/** id 가 있으면 내용 고치기, 없으면 새로 쓰기 */
route('POST', '/note', function () {
    $body = note_body();
    $id = int_input('id');
    if ($id) {
        $n = my_note($id);
        q('UPDATE br_notes SET body=?, updated_at=? WHERE id=?', [$body, now(), $n['id']]);
        return chapter_notes((int)$n['book'], (int)$n['chapter']);
    }
    $book = int_input('book');
    $ch = int_input('chapter');
    highlight_place($book, $ch);
    $verses = input('verses', []);
    if (!is_array($verses)) throw new ApiError('절을 고르세요.', 422);
    $verses = array_values(array_unique(array_filter(array_map('intval', $verses), function ($v) { return $v >= 1 && $v <= 200; })));
    if (!$verses) throw new ApiError('절을 고르세요.', 422);
    sort($verses);
    if ((int)val('SELECT COUNT(*) FROM br_notes WHERE user_id=?', [uid()]) >= BR_NOTE_LIMIT) throw new ApiError('메모가 너무 많습니다.', 422);
    q('INSERT INTO br_notes (user_id, book, chapter, verse_from, verses, body, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [uid(), $book, $ch, $verses[0], implode(',', $verses), $body, now(), now()]);
    return chapter_notes($book, $ch);
});

route('POST', '/note/delete', function () {
    $n = my_note(int_input('id'));
    q('DELETE FROM br_notes WHERE id=?', [$n['id']]);
    return chapter_notes((int)$n['book'], (int)$n['chapter']);
});
