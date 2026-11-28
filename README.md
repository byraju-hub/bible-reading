# 성경통독 (bible-reading)

교인마다 통독표를 정해 날마다 성경을 읽고 읽은 곳을 기록하는 웹 프로그램입니다.
휴대폰 홈 화면에 추가해 앱처럼 쓸 수 있고, PHP와 MariaDB를 쓰는 웹 호스팅에서 동작합니다.

> **개역한글(1961)과 WEB 영어 성경이 들어 있어** 설치하면 바로 읽을 수 있습니다.
> 개역개정·쉬운성경·NIV는 저작권이 있는 역본이라 들어 있지 않습니다. 사용 권한을 확보한 경우에만 직접 더하세요.

소개 페이지: https://byraju-hub.github.io/bible-reading/

## 기능

**읽기**
- 번역을 누른 순서대로 3개까지 골라 읽기: 하나만 고르면 그 번역만, 둘 이상이면 대조 (휴대폰은 절 아래, 넓은 화면은 좌우 나란히). 처음에는 개역개정(없으면 개역한글)이 첫 번째입니다.
- 글자 크기와 어두운 화면 설정, 한 번 읽은 장은 연결이 없어도 보기
- 절 단위 형광펜(5색)
- 여러 절을 골라 쓰는 묵상 메모(500자). 형광펜과 메모는 본인만 봅니다.

**통독**
- 통독표 9종: 성경 순서 1년·2년, 맥체인, 역사순, 구약·신약 함께, 90일, 신약 90일·하루 한 장, 호너 시스템
- 범위와 기간을 정해 직접 만들기
- 읽는 요일 설정(예: 주일 쉬기): 기간을 유지하고 분량을 다시 나누거나, 분량을 유지하고 기간을 늘립니다.
- 오늘 화면에서 지난 날과 다음 날 분량 읽기, 일정 다시 짜기, 일시정지
- 장 끝의 "읽음" 표시는 회원마다 성경 한 권에 남아 어느 화면에서나 같게 보입니다.
- 내 진도: 66권 격자, 달력, 연속일
- 처음부터 다시 읽기와 통독 기록(언제부터 언제까지 몇 독)

**관리**
- 가입 방식 선택(바로 사용 / 승인 후 사용 / 받지 않음), 회원 관리, 비밀번호 초기화
- 함께 읽는 공동 통독과 참여자별 진도(CSV 내려받기). 회원에게는 참여 인원과 평균 진도만 보입니다.
- CSV로 통독표 올리기, 공지 한 줄

## 구성

| 영역 | 사용 |
|---|---|
| 화면 | Svelte 5 + Vite (해시 라우팅, 서비스 워커) |
| 서버 | PHP (7.4 이상을 목표로 작성, 8.2와 8.4에서 실행) |
| DB | MariaDB (10.4와 10.6에서 실행), 테이블 이름은 `br_`로 시작 |

```
src/       Svelte 화면
bible/     함께 배포하는 본문 (개역한글, WEB)
public/    그대로 복사되는 파일 (서비스 워커, 아이콘, .htaccess)
server/    PHP API, 설치 화면, 본문 폴더(data/)
tools/     본문 변환, 통독표 생성, 빌드 묶기, 업로드
tests/     자동 시험
docs/      소개 페이지(GitHub Pages), 처음 계획서
```

## 준비

Node.js 22.12 이상과 Python 3.9 이상이 필요합니다.

```bash
npm install
python tools/split_bible.py                 # 들어 있는 개역한글·WEB 변환
```

## 성경 본문

| 코드 | 역본 | 들어 있음 | 조건 |
|---|---|---|---|
| `kor61` | 개역한글(대한성서공회, 1961) | 예 | 저작재산권 보호기간 만료. 본문을 고치지 말고 이름을 밝힙니다([대한성서공회 안내](https://www.bskorea.or.kr/bbs/board.php?bo_table=copyright_faq&wr_id=5)). |
| `web` | WEB (World English Bible, 66권) | 예 | 퍼블릭 도메인. 본문을 고치면 이 이름을 쓸 수 없습니다([eBible.org](https://ebible.org/details.php?id=engwebp)). |
| `krv` | 개역개정 | 아니요 | 저작권 있음 (대한성서공회) |
| `easy` | 쉬운성경 | 아니요 | 저작권 있음 (아가페) |
| `niv` | NIV | 아니요 | 저작권 있음 (Biblica) |

화면에는 서버에 있는 역본만 나타납니다.

### 다른 역본 더하기

권한이 있는 본문을 `bible.json`(개역개정), `easy.json`(쉬운성경), `niv.json`(NIV) 이름으로 한 폴더에 두고 실행합니다. 있는 파일만 변환합니다.

```bash
python tools/split_bible.py <본문 JSON 폴더>
```

각 파일은 66권을 순서대로 담은 다음 형식입니다.

```json
{
  "version": "역본 이름",
  "books": [
    {
      "order": 1,
      "name": "창세기",
      "verses": [
        { "chapter": 1, "verse": "1", "v1": 1, "v2": 1, "text": "본문", "title": "소제목(선택)" }
      ]
    }
  ]
}
```

두 절이 합쳐진 줄은 `"verse": "18-19", "v1": 18, "v2": 19`처럼 적습니다.

`bible/`의 두 파일은 `tools/build_public_bible.py`로 만들었습니다. 본문 글자는 고치지 않았습니다.
개역한글은 [bluesaurel/Korean-Bible-1961-KRV](https://github.com/bluesaurel/Korean-Bible-1961-KRV)의 자료이며 다른 공개 자료 두 벌과 대조했고,
WEB은 eBible.org의 `engwebp` 배포본입니다.

## 설치

1. `npm run stage`를 실행하면 서버에 올릴 파일이 `build/br/`에 모입니다.
2. `build/br/`의 내용을 웹 폴더(예: `br/`)에 올립니다.
3. 서버의 `api/config.sample.php`를 `config.php`로 복사하고 DB 정보와 `setup_key`(임의의 긴 값)를 넣습니다.
4. `https://내주소/br/install/`에서 설치 키를 입력하고 첫 관리자를 만듭니다.
5. `https://내주소/br/data/bible/kor61/1.json`이 **열리지 않는지(403)** 확인합니다.
   `.htaccess`를 쓰지 않는 서버(nginx 등)에서는 `data/`, `api/lib/`, `api/routes/`를 직접 막아야 합니다.

HTTPS를 사용합니다. 업데이트할 때 파일을 덮어쓰면 DB 구조는 자동으로 맞춰지고, 새로 추가된 기본 통독표는 `install/`에서 "업데이트 실행"을 눌러 넣습니다.

설치 직후의 가입 방식은 "가입하면 바로 사용"입니다. 아는 사람만 쓰게 하려면 관리 → 설정에서 바꾸세요.

`index.html`의 `/stats/t.js` 줄은 제작자 서버의 방문 집계용입니다. 다른 곳에 설치할 때는 지워 주세요.

### SFTP로 올리기 (선택, Windows)

`tools/deploy.py`는 카페24 형식(웹 폴더 `www/`, SFTP 포트 22)에 맞춘 업로드 도구입니다.
접속 정보 파일은 저장소 밖에 두고 `이름 : 값` 줄로 적습니다.
(`FTP/SSH 주소`, `FTP/SSH 아이디`, `FTP/SSH 비밀번호`, `DB 주소`, `DB 아이디`, `DB 비밀번호`, `DB 포트`)

```bash
export BR_DEPLOY_INFO='접속 정보 파일 경로'
npm run stage
python tools/deploy.py config    # 처음 한 번: config.php 생성, 설치 키는 .env.deploy 에 저장
python tools/deploy.py upload    # 바뀐 파일만 올리고 되받아 비교
```

## 개발과 시험

`tests/`는 코드를 고친 뒤 기능이 그대로 동작하는지 확인하는 자동 시험입니다. 서버에는 올리지 않습니다.

| 파일 | 확인하는 것 |
|---|---|
| `verses.test.mjs` | 역본끼리의 절 맞춤, 절 번호 표기 |
| `api.test.mjs` | 설치부터 가입, 읽음 표시, 통독 일정, 관리자까지의 서버 기능 |
| `bundled.test.mjs` | 개역한글·WEB만 있는 설치 |
| `migrate.test.sh` | 첫 버전의 DB가 새 구조로 올라가는지 |
| `env.sh` | 시험용 DB와 PHP 서버 켜고 끄기 (Windows XAMPP, Git Bash) |

```bash
npm test                               # 절 맞춤 시험 (서버 불필요)
npm run stage
bash tests/env.sh start <작업폴더>     # 임시 MariaDB(3307, 새 DB) + PHP(8090)
npm run test:api                       # 새 DB 에서 한 번
bash tests/env.sh stop <작업폴더>
```

화면을 고치며 볼 때는 시험 서버를 켠 채 `npm run dev`를 실행합니다.

## 소개 페이지

`docs/`가 GitHub Pages(main 브랜치의 `/docs`)로 공개됩니다. 빌드 과정 없이 그대로 올라갑니다.

- 통독표 그림 자료는 서버 코드로 만듭니다: `php -d extension=mbstring tools/build_site_data.php`
- 체험 본문은 함께 배포하는 개역한글(1961)과 WEB 시편 23편입니다.
- 화면 캡처의 이름과 기록은 가상의 예시입니다.

## 데이터와 규칙

- 읽음 표시(`br_marks`)는 회원·책·장·회차·절 범위입니다. 회차는 한 통독표에서 같은 부분을 다시 읽는 경우(맥체인의 신약·시편 등)를 구분합니다.
- "처음부터 다시 읽기"는 표시를 지우지 않고 보관하며(`br_cycles`), 1,189장을 모두 읽은 기록만 N독으로 셉니다.
- 일차는 읽는 요일의 순번입니다.
- 맥체인 표는 R. M. M'Cheyne(1842)의 성경읽기표이며, 공개 자료 [scottdc92/christian_json](https://github.com/scottdc92/christian_json)을 받아 모든 절이 구약 1번, 신약·시편 2번인지 검사해 만들었습니다.
- 역사순 표는 이 프로젝트에서 장 단위로 편성했습니다(`tools/build_plans.py`의 `CHRONO`).

## 라이선스와 저작권

ⓒ 2026 byraju with Claude.

이 프로그램은 [GNU AGPL-3.0](LICENSE)(AGPL-3.0-only)으로 공개합니다.

- 누구나 무료로 설치해 쓰고 고치고 나눌 수 있습니다.
- 고친 프로그램을 배포하거나 웹 서비스로 운영하면, 고친 소스도 같은 라이선스로 이용자에게 제공해야 합니다.
  화면 아래의 라이선스 링크(`src/components/Footer.svelte`)를 자신의 저장소 주소로 바꿔 주세요.
- 어떠한 보증도 없이 있는 그대로 제공합니다. 자세한 조건은 [LICENSE](LICENSE)를 따릅니다.

**라이선스가 적용되지 않는 것**
- 성경 본문: `bible/`의 개역한글과 WEB은 위 "성경 본문" 표의 조건을 따릅니다. 개역개정 ⓒ 대한성서공회, 쉬운성경 ⓒ 아가페, NIV ⓒ Biblica는 저장소에 들어 있지 않으며 각 저작권자의 조건을 따라야 합니다.
- 화면에서 불러오는 글꼴(Noto Serif KR, Pretendard)은 각자의 라이선스(SIL Open Font License)를 따릅니다.

