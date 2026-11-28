import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { alignVerses, inRange, versesText } from '../src/lib/verses.js';

const v = (a, z = a) => ({ a, z, n: a === z ? `${a}` : `${a}-${z}`, t: 't' });

test('같은 절은 같은 줄', () => {
  const rows = alignVerses([[v(1), v(2)], [v(1), v(2)]]);
  assert.equal(rows.length, 2);
  assert.equal(rows[1].cols[1][0].a, 2);
});

test('합쳐진 절은 한 줄에 묶는다', () => {
  const rows = alignVerses([[v(17), v(18, 19), v(20)], [v(17), v(18), v(19), v(20)]]);
  assert.deepEqual(rows.map((r) => r.cols.map((c) => c.length)), [[1, 1], [1, 2], [1, 1]]);
});

test('한쪽에 없는 절은 빈칸', () => {
  const rows = alignVerses([[v(1), v(2), v(3)], [v(1), v(3)]]);
  assert.deepEqual(rows.map((r) => r.cols[1].length), [1, 0, 1]);
});

test('하나만 고르면 한 칸', () => {
  const rows = alignVerses([[v(1), v(2, 3)]]);
  assert.deepEqual(rows.map((r) => r.cols.map((c) => c.length)), [[1], [1]]);
});

test('세 역본: 서로 다르게 합쳐진 절도 한 줄로', () => {
  const rows = alignVerses([[v(1), v(2), v(3), v(4)], [v(1, 2), v(3), v(4)], [v(1), v(2, 3), v(4)]]);
  assert.deepEqual(rows.map((r) => r.cols.map((c) => c.length)), [[3, 2, 2], [1, 1, 1]]);
});

test('절 범위', () => {
  assert.deepEqual(inRange([v(1), v(2, 3), v(4)], 3, 4).map((x) => x.a), [2, 4]);
  assert.equal(inRange([v(1), v(2)], 0, 0).length, 2);
});

test('절 번호 표기', () => {
  assert.equal(versesText([4]), '4절');
  assert.equal(versesText([5, 1, 3, 2]), '1-3, 5절');
});

const dir = new URL('../server/data/bible/', import.meta.url);
test('실제 본문: 모든 장에서 모든 절이 한 번씩만 나온다', { skip: !existsSync(dir) }, () => {
  let chapters = 0;
  for (let b = 1; b <= 66; b++) {
    const [krv, easy, niv] = ['krv', 'easy', 'niv'].map((c) => JSON.parse(readFileSync(new URL(`${c}/${b}.json`, dir), 'utf8')).chapters);
    for (const ch of Object.keys(krv)) {
      for (const lists of [[krv[ch], easy[ch]], [niv[ch]], [krv[ch], easy[ch], niv[ch]]]) {
        const rows = alignVerses(lists);
        lists.forEach((list, i) => assert.equal(rows.flatMap((r) => r.cols[i]).length, list.length, `${b}:${ch}`));
        for (let i = 1; i < rows.length; i++) assert.ok(rows[i].a > rows[i - 1].z, `겹친 줄 ${b}:${ch}`);
      }
      chapters++;
    }
  }
  assert.equal(chapters, 1189);
});

test('함께 배포하는 본문: 개역한글·WEB 1,189장', { skip: !existsSync(new URL('kor61/', dir)) }, () => {
  let chapters = 0;
  for (let b = 1; b <= 66; b++) {
    const [ko, en] = ['kor61', 'web'].map((c) => JSON.parse(readFileSync(new URL(`${c}/${b}.json`, dir), 'utf8')).chapters);
    assert.deepEqual(Object.keys(ko), Object.keys(en), `${b}`);
    for (const ch of Object.keys(ko)) {
      const rows = alignVerses([ko[ch], en[ch]]);
      assert.equal(rows.flatMap((r) => r.cols[0]).length, ko[ch].length);
      assert.equal(rows.flatMap((r) => r.cols[1]).length, en[ch].length);
      chapters++;
    }
  }
  assert.equal(chapters, 1189);
});
