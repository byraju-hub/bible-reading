"""저작권 제한 없이 함께 배포하는 본문(bible/kor61.json, bible/web.json)을 원본에서 만든다.
본문 글자는 고치지 않는다(앞뒤 공백만 정리).

사용: python tools/build_public_bible.py <bible_1961_krv.json> <engwebp_vpl.txt>
  - 개역한글: github.com/bluesaurel/Korean-Bible-1961-KRV 의 bible_1961_krv.json
  - WEB(66권): https://eBible.org/Scriptures/engwebp_vpl.zip
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BOOKS = json.loads((ROOT / "server/api/lib/books.json").read_text(encoding="utf-8"))


def key(name: str) -> str:
    return re.sub(r"[^a-z0-9]", "", name.lower())


def load_kor61(path: Path) -> dict:
    numbers = {key(n): i for i, b in enumerate(BOOKS, 1) for n in [b[0], b[1], b[2], b[4], *b[5]]}
    numbers.update({"psalms": 19, "songofsolomon": 22, "songofsongs": 22, "philemon": 57,
                    "ecclesiastes": 21, "lamentations": 25})
    out = {}
    for book in json.loads(path.read_text(encoding="utf-8")):
        b = numbers[key(book["book"])]
        for ch in book["chapters"]:
            for v in ch["verses"]:
                out[(b, ch["chapter"], v["verse"])] = v["text"].strip()
    return out


def load_web(path: Path) -> dict:
    out, order = {}, []
    for line in path.read_text(encoding="utf-8-sig").splitlines():
        if not line.strip():
            continue
        m = re.fullmatch(r"(\S+) (\d+):(\d+) ?(.*)", line)
        assert m, line[:80]
        if m[1] not in order:
            order.append(m[1])  # 파일은 성경 순서
        out[(order.index(m[1]) + 1, int(m[2]), int(m[3]))] = m[4].strip()
    assert len(order) == 66, order
    return out


def write(code: str, meta: dict, verses: dict) -> None:
    books = []
    for b in range(1, 67):
        rows = [
            {"chapter": c, "verse": str(v), "v1": v, "v2": v, "text": t}
            for (bk, c, v), t in sorted(verses.items()) if bk == b and t
        ]
        chapters = {r["chapter"] for r in rows}
        assert chapters == set(range(1, BOOKS[b - 1][6] + 1)), f"{code} {b}: 장 구성 {len(chapters)}"
        books.append({"order": b, "name": BOOKS[b - 1][0], "verses": rows})
    data = {**meta, "book_count": 66, "books": books}
    text = json.dumps(data, ensure_ascii=False, separators=(",", ":"))
    # 책마다 줄을 나눠 변경 내용을 보기 쉽게
    text = text.replace('},{"order":', '},\n{"order":')
    path = ROOT / "bible" / f"{code}.json"
    path.parent.mkdir(exist_ok=True)
    path.write_text(text + "\n", encoding="utf-8", newline="\n")
    empty = sum(1 for t in verses.values() if not t)
    print(f"{path.name}: {sum(len(x['verses']) for x in books)}절 (본문 없는 절 {empty}), {path.stat().st_size:,}바이트")


if __name__ == "__main__":
    if len(sys.argv) != 3:
        print(__doc__)
        raise SystemExit(2)
    write("kor61", {
        "version": "개역한글",
        "source": "성경전서 개역한글판(대한성서공회, 1961)",
        "license": "저작재산권 보호기간 만료. 본문을 고치지 않고 이름을 밝혀 사용합니다.",
    }, load_kor61(Path(sys.argv[1])))
    write("web", {
        "version": "WEB",
        "source": "World English Bible (engwebp), https://eBible.org",
        "license": "Public Domain. 'World English Bible' is a trademark of eBible.org; do not use the name for a changed text.",
    }, load_web(Path(sys.argv[2])))
