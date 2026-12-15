"""cafe24 SFTP 배포. 접속 정보 파일("이름 : 값" 줄)은 저장소 밖에 두고, 값은 출력하지 않는다.

  python tools/deploy.py ls [서버경로]     # www 아래 목록
  python tools/deploy.py config            # api/config.php 를 만들어 올림(이미 있으면 그대로 둠)
  python tools/deploy.py upload [--dry]    # build/br 에서 바뀐 파일만 올리고 되받아 비교
  python tools/deploy.py put 로컬 www/br/… / rm 서버경로 / rmdir 서버경로

접속 정보 파일 위치: 환경 변수 BR_DEPLOY_INFO
"""
import hashlib
import json
import os
import secrets
import subprocess
import sys
import tempfile
from contextlib import contextmanager
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
BUILD = ROOT / "build" / "br"
MANIFEST = ROOT / "build" / "deploy-manifest.json"
KEYFILE = ROOT / ".env.deploy"
REMOTE = "www/br"
CURL = r"C:\Program Files\Git\mingw64\bin\curl.exe"


def info() -> dict:
    path = os.environ.get("BR_DEPLOY_INFO")
    if not path:
        raise SystemExit("환경 변수 BR_DEPLOY_INFO 에 접속 정보 파일 경로를 넣으세요.")
    raw = Path(path).read_bytes()
    try:
        text = raw.decode("utf-8-sig")
    except UnicodeDecodeError:
        text = raw.decode("cp949")
    return {k.strip(): v.strip() for k, sep, v in (line.partition(" : ") for line in text.splitlines()) if sep}


def quote(s: str) -> str:
    return '"' + s.replace("\\", "\\\\").replace('"', '\\"') + '"'


@contextmanager
def curl_config(extra: list[str]):
    c = info()
    lines = [f"user = {quote(c['FTP/SSH 아이디'] + ':' + c['FTP/SSH 비밀번호'])}", "silent", "show-error",
             "fail", "connect-timeout = 20", *extra]
    fd, name = tempfile.mkstemp(suffix=".cfg")
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as f:
            f.write("\n".join(lines) + "\n")
        yield name
    finally:
        os.unlink(name)


def url(path: str) -> str:
    c = info()
    return f"sftp://{c['FTP/SSH 주소']}:22/~/{path}"


def curl(extra: list[str], tries: int = 3) -> subprocess.CompletedProcess:
    # cafe24 는 가끔 키 교환에 실패하므로 다시 시도한다
    for _ in range(tries):
        with curl_config(extra) as cfg:
            r = subprocess.run([CURL, "-K", cfg], capture_output=True)
        if r.returncode == 0:
            break
    return r


def must(r: subprocess.CompletedProcess, what: str) -> bytes:
    if r.returncode:
        raise SystemExit(f"{what} 실패 (curl {r.returncode}): {r.stderr.decode('utf-8', 'replace').strip()[:400]}")
    return r.stdout


def listing(path: str) -> list[str]:
    out = must(curl([f"url = {quote(url(path.rstrip('/') + '/'))}"]), f"목록 {path}").decode("utf-8", "replace")
    return [line for line in out.splitlines() if line.split()[-1:] not in (["."], [".."])]


def put(local: Path, remote: str) -> None:
    if not remote.startswith("www/"):
        raise SystemExit(f"서버 경로는 www/ 로 시작해야 합니다(받은 값: {remote}). 엉뚱한 폴더에 올라가는 것을 막습니다.")
    must(curl(["ftp-create-dirs", f"upload-file = {quote(local.as_posix())}", f"url = {quote(url(remote))}"]), f"올리기 {remote}")


def fetch(remote: str) -> bytes | None:
    r = curl([f"url = {quote(url(remote))}"])
    return r.stdout if r.returncode == 0 else None


def make_config() -> None:
    if "config.php" in [line.split()[-1] for line in listing(f"{REMOTE}/api")]:
        print("서버에 config.php 가 이미 있어 그대로 둡니다.")
        return
    c = info()
    saved = KEYFILE.read_text(encoding="utf-8").partition("BR_SETUP_KEY=")[2].strip() if KEYFILE.exists() else ""
    key = saved or secrets.token_urlsafe(18)
    KEYFILE.write_text(f"# /br/install/ 에서 입력하는 설치 키 (git 제외)\nBR_SETUP_KEY={key}\n", encoding="utf-8")

    def php(s: str) -> str:
        return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"

    body = ("<?php\nreturn [\n    'db' => [\n"
            f"        'host' => {php(c['DB 주소'])},\n        'port' => {int(c['DB 포트'])},\n"
            f"        'name' => {php(c['DB 아이디'])},\n        'user' => {php(c['DB 아이디'])},\n"
            f"        'pass' => {php(c['DB 비밀번호'])},\n    ],\n"
            f"    'setup_key' => {php(key)},\n    'timezone' => 'Asia/Seoul',\n    'debug' => false,\n];\n")
    with tempfile.TemporaryDirectory() as d:
        f = Path(d) / "config.php"
        f.write_text(body, encoding="utf-8", newline="\n")
        put(f, f"{REMOTE}/api/config.php")
    print(f"config.php 를 올렸습니다. 설치 키는 {KEYFILE} 에 있습니다.")


def local_files() -> list[str]:
    files = []
    for p in BUILD.rglob("*"):
        rel = p.relative_to(BUILD).as_posix()
        if p.is_file() and rel != "api/config.php" and not rel.startswith("data/sessions/"):
            files.append(rel)
    # 차단 설정을 가장 먼저, 그다음 본문, 새 파일을 불러오는 API 진입점과 첫 화면을 가장 나중에
    return sorted(files, key=lambda r: (r == "index.html", r == "api/index.php", not r.endswith(".htaccess"), not r.startswith("data/bible/"), r))


def upload(dry: bool) -> None:
    done = json.loads(MANIFEST.read_text()) if MANIFEST.exists() else {}
    digest = {r: hashlib.sha256((BUILD / r).read_bytes()).hexdigest() for r in local_files()}
    todo = [r for r in digest if done.get(r) != digest[r]]
    print(f"전체 {len(digest)}개 중 올릴 파일 {len(todo)}개")
    if dry:
        print("\n".join(todo[:20]))
        return
    for i in range(0, len(todo), 25):
        batch = todo[i:i + 25]
        extra = []
        for n, r in enumerate(batch):
            if n:
                extra.append("next")
                # next 뒤에는 옵션이 초기화되므로 다시 적는다
                c = info()
                extra += [f"user = {quote(c['FTP/SSH 아이디'] + ':' + c['FTP/SSH 비밀번호'])}", "silent", "show-error", "fail"]
            extra += ["ftp-create-dirs", f"upload-file = {quote((BUILD / r).as_posix())}", f"url = {quote(url(f'{REMOTE}/{r}'))}"]
        res = curl(extra)
        if res.returncode:
            for r in batch:
                put(BUILD / r, f"{REMOTE}/{r}")
        done.update({r: digest[r] for r in batch})
        MANIFEST.write_text(json.dumps(done, indent=0))
        print(f"  올림 {min(i + 25, len(todo))}/{len(todo)}", flush=True)
    bad = []
    for r in todo:
        got = fetch(f"{REMOTE}/{r}")
        if got is None or hashlib.sha256(got).hexdigest() != digest[r]:
            bad.append(r)
            done.pop(r, None)
    MANIFEST.write_text(json.dumps(done, indent=0))
    if bad:
        raise SystemExit(f"되받아 비교 실패 {len(bad)}개: {bad[:10]} — 다시 실행하세요.")
    print(f"되받아 비교: {len(todo)}개 일치")


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    args = sys.argv[1:]
    if args[:1] == ["ls"]:
        print("\n".join(listing(args[1] if len(args) > 1 else "www")))
    elif args == ["config"]:
        make_config()
    elif args[:1] == ["upload"]:
        upload("--dry" in args)
    elif args[:1] == ["put"] and len(args) == 3:
        put(Path(args[1]), args[2])
    elif args[:1] == ["rmdir"] and len(args) == 2:
        must(curl([f"quote = {quote('rmdir ' + args[1])}", f"url = {quote(url('www/'))}", "head"], tries=1), f"폴더 지우기 {args[1]}")
    elif args[:1] == ["rm"] and len(args) == 2:
        must(curl([f"quote = {quote('rm ' + args[1])}", f"url = {quote(url('www/'))}", "head"], tries=1), f"지우기 {args[1]}")
    else:
        print(__doc__)
        raise SystemExit(2)
