// 절 번호(a~z) 기준으로 여러 역본을 같은 줄에 맞춘다.
// 한쪽이 "18-19"처럼 합쳐져 있으면 다른 쪽의 18, 19절을 한 줄에 묶는다.

/** lists: 역본별 절 목록. 결과 줄의 cols[i] 가 lists[i] 의 절들 */
export function alignVerses(lists) {
  const items = lists
    .flatMap((list, col) => list.map((v) => ({ col, v })))
    .sort((x, y) => x.v.a - y.v.a || x.v.z - y.v.z);
  const rows = [];
  for (const { col, v } of items) {
    let row = rows[rows.length - 1];
    if (!row || v.a > row.z) {
      row = { a: v.a, z: v.z, cols: lists.map(() => []) };
      rows.push(row);
    }
    row.z = Math.max(row.z, v.z);
    row.cols[col].push(v);
  }
  return rows;
}

/** 절 범위(통독표의 부분 읽기)에 걸치는 절만. from=0 이면 전체 */
export function inRange(verses, from, to) {
  return from ? verses.filter((v) => v.z >= from && v.a <= to) : verses;
}

/** [1,2,3,5] → "1-3, 5절" */
export function versesText(numbers) {
  const parts = [];
  for (const n of [...numbers].sort((a, b) => a - b)) {
    const last = parts[parts.length - 1];
    if (last && n === last[1] + 1) last[1] = n;
    else parts.push([n, n]);
  }
  return `${parts.map(([a, z]) => (a === z ? a : `${a}-${z}`)).join(', ')}절`;
}
