"""소개 페이지의 스타일·스크립트 주소에 내용에 따라 달라지는 표시(?v=)를 붙인다.

GitHub Pages 는 파일을 잠시 캐시하므로, 표시가 없으면 새 HTML 에 예전 스타일이 섞여 화면이 깨질 수 있다.
"""
import hashlib
import re
from pathlib import Path

DOCS = Path(__file__).resolve().parent.parent / 'docs'


def stamp(match: re.Match) -> str:
    attr, name = match.group(1), match.group(2)
    # 줄바꿈 방식이 달라도 같은 값이 나오게 한다
    data = (DOCS / name).read_bytes().replace(b'\r\n', b'\n')
    return f'{attr}="{name}?v={hashlib.sha256(data).hexdigest()[:8]}"'


page = DOCS / 'index.html'
text = page.read_text(encoding='utf-8')
text, count = re.subn(r'(href|src)="([A-Za-z0-9_-]+\.(?:css|js))(?:\?v=[0-9a-f]+)?"', stamp, text)
page.write_text(text, encoding='utf-8', newline='\n')
print(f'{count}개 주소에 표시를 붙였습니다.')
