"""성경 JSON 을 역본/책 단위 파일로 나눈다.

사용: python tools/split_bible.py [내 본문 폴더] [--out 출력 폴더]
  - 저장소의 bible/ (개역한글·WEB)은 항상 변환한다.
  - 내 본문 폴더의 bible.json(개역개정)·easy.json(쉬운성경)·niv.json(NIV)은 있는 것만 변환한다.
  - 기본 출력: server/data/bible/{역본}/{1..66}.json  (git 에 올리지 않음)
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BUNDLED = {"kor61": "kor61.json", "web": "web.json"}
OWN = {"krv": "bible.json", "easy": "easy.json", "niv": "niv.json"}


def main() -> int:
    args = sys.argv[1:]
    out = ROOT / "server" / "data" / "bible"
    if "--out" in args:
        i = args.index("--out")
        out = Path(args[i + 1])
        del args[i:i + 2]
    if len(args) > 1 or (args and args[0].startswith("-")):
        print(__doc__)
        return 2
    files = {code: ROOT / "bible" / name for code, name in BUNDLED.items()}
    if args:
        own = {code: Path(args[0]) / name for code, name in OWN.items()}
        found = {code: path for code, path in own.items() if path.is_file()}
        if not found:
            print(f"{args[0]} 에 bible.json, easy.json, niv.json 이 없습니다.")
            return 2
        files.update(found)
    counts = json.loads((ROOT / "server/api/lib/verse_counts.json").read_text(encoding="utf-8"))
    problems = 0
    for code, path in files.items():
        name = path.name
        data = json.loads(path.read_text(encoding="utf-8-sig"))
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
