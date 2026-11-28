"""정해진 통독표(맥체인·역사순)를 CSV 로 만들고, 빠짐·겹침을 검사한다.

사용:
  python tools/build_plans.py chronological
  python tools/build_plans.py mccheyne <원본.json>   # {"plan": [["Genesis 1", ...], ...]}

CSV 열: day,seq,book,chapter,v_from,v_to,label   (v_from·v_to 0 = 장 전체)
"""
import collections
import csv
import json
import re
import sys
from pathlib import Path

LIB = Path(__file__).resolve().parent.parent / "server" / "api" / "lib"
BOOKS = json.loads((LIB / "books.json").read_text(encoding="utf-8"))
VC = json.loads((LIB / "verse_counts.json").read_text(encoding="utf-8"))
CODE = {b[1]: i for i, b in enumerate(BOOKS, 1)}  # OSIS 코드 → 책 번호

# ---------------------------------------------------------------------------
# 역사순(연대기순) 배열 — 장 단위. 널리 알려진 연대 순서를 바탕으로 직접 편성했다.
# "Ps*" 는 그때까지 배치하지 않은 시편 전부.
# ---------------------------------------------------------------------------
CHRONO = """
Gen 1-11; Job 1-42; Gen 12-50
Exod 1-40; Lev 1-27; Num 1-36; Ps 90,91; Deut 1-34
Josh 1-24; Judg 1-21; Ruth 1-4
1Sam 1-18; 1Sam 19; Ps 59; 1Sam 20-21; Ps 56,34; 1Sam 22; Ps 52,57,142; 1Sam 23; Ps 54,63; 1Sam 24-31
1Chr 1-10; 2Sam 1-4
2Sam 5; 1Chr 11-12; Ps 133
2Sam 6; 1Chr 13-16; Ps 15,24,96,105,106
2Sam 7; 1Chr 17; Ps 2,89,110,132
2Sam 8-9; 1Chr 18; Ps 60
2Sam 10; 1Chr 19
2Sam 11-12; 1Chr 20; Ps 51,32
2Sam 13-15; Ps 3
2Sam 16-18; Ps 7
2Sam 19-21
2Sam 22; Ps 18
2Sam 23-24; 1Chr 21; Ps 30
Ps 4-6,8-14,16,17,19-23,25-29,31,35-41
Ps 53,55,58,61,62,64,65,68-70,86,101,103,108,109,122,124,131,138-141,143-145
1Chr 22-29; 1Kgs 1-2
1Kgs 3-4; 2Chr 1; Song 1-8; Prov 1-31; Ps 72,127
1Kgs 5-8; 2Chr 2-7
Ps 42-50,73,75-78,81-84,87,88
1Kgs 9-11; 2Chr 8-9; Eccl 1-12
1Kgs 12-16; 2Chr 10-17
1Kgs 17-22; 2Chr 18-20
2Kgs 1-8; 2Chr 21; Obad 1
2Kgs 9-11; 2Chr 22-23
2Kgs 12-13; 2Chr 24; Joel 1-3
2Kgs 14; 2Chr 25; Jonah 1-4
Amos 1-9; Hos 1-14
2Chr 26; Isa 1-6; 2Kgs 15; 2Chr 27; Mic 1-7
2Kgs 16-17; 2Chr 28; Isa 7-35
2Kgs 18; 2Chr 29-31; 2Kgs 19-20; 2Chr 32; Isa 36-39
Isa 40-66
2Kgs 21; 2Chr 33; Nah 1-3
2Kgs 22-23; 2Chr 34-35; Zeph 1-3
Jer 1-20; Hab 1-3
Jer 22-23,25-26,35-36,45-48
2Kgs 24; Dan 1
Jer 49,24,27-31
Ezek 1-24
Jer 21,32-34,37-39
2Kgs 25; 2Chr 36
Jer 40-44; Lam 1-5; Ps 74,79,80,137; Jer 50-52
Ezek 25-48
Dan 2-4,7,8,5,9,6
Ezra 1-3; Dan 10-12; Ezra 4; Ps 85,107,126
Hag 1-2; Zech 1-8; Ezra 5-6; Zech 9-14
Esth 1-10; Ezra 7-10; Neh 1-13; Mal 1-4
Ps*
Luke 1; Matt 1; Luke 2; Matt 2
Matt 3; Mark 1; Luke 3; Matt 4; Luke 4-5; John 1-5
Mark 2-3; Luke 6; Matt 5-7
Matt 8; Luke 7; Matt 9-12
Mark 4; Luke 8; Matt 13; Mark 5
Matt 14; Mark 6; John 6
Matt 15; Mark 7; Matt 16; Mark 8; Luke 9; Matt 17; Mark 9; Matt 18
John 7-10; Luke 10-17; John 11
Matt 19; Mark 10; Luke 18; Matt 20; Luke 19; John 12
Matt 21; Mark 11; Matt 22-23; Mark 12; Luke 20
Matt 24-25; Mark 13; Luke 21; John 13-17
Matt 26; Mark 14; Luke 22; John 18
Matt 27; Mark 15; Luke 23; John 19
Matt 28; Mark 16; Luke 24; John 20-21
Acts 1-12; Jas 1-5; Acts 13-14; Gal 1-6
Acts 15-18; 1Thess 1-5; 2Thess 1-3
Acts 19; 1Cor 1-16; 2Cor 1-13; Rom 1-16
Acts 20-28
Col 1-4; Phlm 1; Eph 1-6; Phil 1-4
1Tim 1-6; Titus 1-3; 1Pet 1-5; Heb 1-13; 2Tim 1-4; 2Pet 1-3; Jude 1
1John 1-5; 2John 1; 3John 1; Rev 1-22
"""


def spread(spec: str) -> list[int]:
    out: list[int] = []
    for part in spec.split(","):
        a, _, z = part.strip().partition("-")
        out.extend(range(int(a), int(z or a) + 1))
    return out


def chrono_units() -> list[tuple[int, int]]:
    units: list[tuple[int, int]] = []
    for token in re.split(r"[;\n]", CHRONO):
        token = token.strip()
        if not token:
            continue
        if token == "Ps*":
            used = {c for b, c in units if b == CODE["Ps"]}
            units.extend((CODE["Ps"], c) for c in range(1, 151) if c not in used)
            continue
        code, spec = token.split(" ", 1)
        units.extend((CODE[code], c) for c in spread(spec))
    return units


def split_days(units, days):
    """절 수가 고르게 되도록 순서를 지켜 days 일로 나눈다. 하루 최소 1장."""
    weights = [VC[b - 1][c - 1] for b, c in units]
    total, done, i, out = sum(weights), 0, 0, []
    for d in range(1, days + 1):
        target = total * d / days
        day = [units[i]]
        done += weights[i]
        i += 1
        while i < len(units) and len(units) - i > days - d and done + weights[i] / 2 <= target:
            day.append(units[i])
            done += weights[i]
            i += 1
        if d == days:
            day.extend(units[i:])
        out.append(day)
    return out


def write(name: str, rows) -> None:
    path = LIB / f"{name}.csv"
    with path.open("w", encoding="utf-8", newline="") as f:
        w = csv.writer(f, lineterminator="\n")
        w.writerow(["day", "seq", "book", "chapter", "v_from", "v_to", "label"])
        w.writerows(rows)
    print(f"{path} : {len(rows)}행")


def check(rows, expected_reads) -> None:
    """모든 절이 기대 횟수만큼 읽히는지, 같은 날 같은 장이 두 번 없는지 확인."""
    cnt: collections.Counter = collections.Counter()
    seen = set()
    for day, _seq, b, c, a, z, _label in rows:
        assert (day, b, c) not in seen, f"{day}일차에 같은 장 중복: {b} {c}"
        seen.add((day, b, c))
        for v in range(a or 1, (z or VC[b - 1][c - 1]) + 1):
            cnt[(b, c, v)] += 1
    bad = [
        (b, c, v, cnt[(b, c, v)])
        for b in range(1, 67)
        for c in range(1, len(VC[b - 1]) + 1)
        for v in range(1, VC[b - 1][c - 1] + 1)
        if cnt[(b, c, v)] != expected_reads(b)
    ]
    assert not bad, f"빠짐/겹침 {len(bad)}절, 예: {bad[:10]}"


def build_chronological() -> None:
    units = chrono_units()
    dup = [u for u, n in collections.Counter(units).items() if n > 1]
    assert not dup, f"겹친 장: {dup}"
    missing = [(b, c) for b in range(1, 67) for c in range(1, len(VC[b - 1]) + 1) if (b, c) not in set(units)]
    assert not missing, f"빠진 장: {missing}"
    rows = []
    for d, day in enumerate(split_days(units, 365), 1):
        rows.extend([d, s, b, c, 0, 0, ""] for s, (b, c) in enumerate(day, 1))
    check(rows, lambda b: 1)
    write("chronological", rows)


def build_mccheyne(src: Path) -> None:
    names = {}
    for i, b in enumerate(BOOKS, 1):
        for n in [b[0], b[1], b[2], b[4], *b[5]]:
            names.setdefault(re.sub(r"[^a-z0-9]", "", n.lower()), i)
    names.update({"psalm": 19, "psalms": 19, "songofsolomon": 22, "songofsongs": 22, "1thes": 52, "2thes": 53,
                  "1corinthians": 46, "2corinthians": 47, "philemon": 57})
    plan = json.loads(src.read_text(encoding="utf-8-sig"))["plan"]
    assert len(plan) == 365
    rows = []
    for d, readings in enumerate(plan, 1):
        assert len(readings) == 4, f"{d}일차 항목 수 {len(readings)}"
        seq = 0
        for idx, ref in enumerate(readings):
            m = re.fullmatch(r"\s*((?:[1-3]\s*)?[A-Za-z][A-Za-z ]*?)\s*([\d:\-]*)\s*", ref)
            assert m, ref
            book = names[re.sub(r"[^a-z0-9]", "", m[1].lower())]
            spec = m[2] or "1"
            if ":" in spec:
                ch, vs = spec.split(":")
                a, _, z = vs.partition("-")
                parts = [(int(ch), int(a), int(z or a))]
            else:
                parts = [(c, 0, 0) for c in spread(spec)]
            for ch, a, z in parts:
                seq += 1
                rows.append([d, seq, book, ch, a, z, "가정" if idx < 2 else "개인"])
    check(rows, lambda b: 2 if b >= 40 or b == 19 else 1)
    write("mccheyne", rows)


if __name__ == "__main__":
    if len(sys.argv) >= 2 and sys.argv[1] == "chronological":
        build_chronological()
    elif len(sys.argv) == 3 and sys.argv[1] == "mccheyne":
        build_mccheyne(Path(sys.argv[2]))
    else:
        print(__doc__)
        raise SystemExit(2)
