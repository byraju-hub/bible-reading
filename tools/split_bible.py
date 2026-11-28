"""원본 성경 JSON(개역개정·쉬운성경·NIV)을 역본/책 단위 파일로 나눈다.

사용: python tools/split_bible.py <원본 폴더> [출력 폴더]
  기본 출력: server/data/bible/{krv,easy,niv}/{1..66}.json  (git 에 올리지 않음)
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VERSIONS = {"krv": "bible.json", "easy": "easy.json", "niv": "niv.json"}


def main() -> int:
    if len(sys.argv) < 2:
        print(__doc__)
        return 2
    src = Path(sys.argv[1])
    out = Path(sys.argv[2]) if len(sys.argv) > 2 else ROOT / "server" / "data" / "bible"
    counts = json.loads((ROOT / "server/api/lib/verse_counts.json").read_text(encoding="utf-8"))
    problems = 0
    for code, name in VERSIONS.items():
        data = json.loads((src / name).read_text(encoding="utf-8-sig"))
        books = data["books"]
        assert len(books) == 66, f"{name}: 책 수 {len(books)}"
        (out / code).mkdir(parents=True, exist_ok=True)
        total_ch = total_v = 0
        for i, book in enumerate(books, 1):
            assert book["order"] == i, f"{name}: 책 순서 {i}"
            chapters: dict[str, list] = {}
            for v in book["verses"]:
                row = {"n": str(v["verse"]), "a": v["v1"], "z": v["v2"], "t": v["text"].strip()}
                if v.get("title"):
                    row["h"] = v["title"].strip()
                chapters.setdefault(str(v["chapter"]), []).append(row)
                total_v += 1
            expected = len(counts[i - 1])
            if sorted(map(int, chapters)) != list(range(1, expected + 1)):
                print(f"  ! {code} {i} {book['name']}: 장 구성 불일치 ({len(chapters)}/{expected})")
                problems += 1
            for rows in chapters.values():
                rows.sort(key=lambda r: r["a"])
            total_ch += len(chapters)
            (out / code / f"{i}.json").write_text(
                json.dumps({"v": code, "b": i, "chapters": chapters}, ensure_ascii=False, separators=(",", ":")),
                encoding="utf-8",
            )
        print(f"{code}: 66권 {total_ch}장 {total_v}절줄 → {out / code}")
        if total_ch != 1189:
            problems += 1
    print("문제 없음" if not problems else f"문제 {problems}건")
    return 1 if problems else 0


if __name__ == "__main__":
    raise SystemExit(main())
