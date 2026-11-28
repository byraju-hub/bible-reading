# bible-reading · 성경통독

교인별로 통독표를 정해 날마다 성경을 읽고, 장 끝에서 **읽음**을 눌러 기록하는 웹 프로그램.
개역개정을 기본으로 쉬운성경·NIV 대조 읽기를 지원한다.

- 화면: Svelte 5 + Vite (해시 라우팅, PWA)
- 서버: PHP 7.4+ · MariaDB (테이블 접두어 `br_`)
- 배포 위치: https://byraju.mycafe24.com/br/ (cafe24 `~/www/br`)
- 계획서: [docs/PLAN.md](docs/PLAN.md) · 디자인 시안: [design/mockup.html](design/mockup.html)

## 처음 준비

```bash
npm install
# 성경 본문(저작권 역본이라 저장소에 없음): bible.json, easy.json, niv.json 이 있는 폴더를 지정
python tools/split_bible.py ../sermon-inventory/data
```

## 만들기·시험 (Windows + XAMPP, Git Bash)

```bash
npm run stage                          # 화면 빌드 + 서버 + 본문 → build/br
bash tests/env.sh start <작업폴더>      # 임시 MariaDB(3307, 새 DB) + php -S 8090
npm test                               # 절 맞춤 시험
npm run test:api                       # API 전체 흐름 (새 DB 에서 한 번)
bash tests/env.sh stop <작업폴더>
```

화면을 고치며 볼 때는 시험 서버를 띄운 채 `npm run dev`.

## 설치 (서버)

1. `build/br/` 의 내용을 웹 폴더 `br/` 에 올린다.
2. `br/api/config.sample.php` 를 `config.php` 로 복사해 DB 정보와 `setup_key`(임의의 긴 값)를 넣는다.
3. `https://주소/br/install/` 에서 설치 키를 입력하고 첫 관리자를 만든다.
4. `br/data/` 아래 파일이 웹에서 직접 열리지 않는지(403) 확인한다.

업데이트는 파일을 덮어쓴 뒤 필요하면 `install/` 에서 "업데이트 실행".

### cafe24 로 올리기

```bash
export BR_DEPLOY_INFO='접속 정보 파일 경로'   # "이름 : 값" 줄, 저장소 밖에 둔다
npm run stage
python tools/deploy.py config                 # 처음 한 번: config.php 생성, 설치 키는 .env.deploy
python tools/deploy.py upload                 # 바뀐 파일만 올리고 되받아 비교
```

## 읽음 표시·일정 규칙

- 읽음 표시는 회원마다 성경 한 권(`br_marks`: 책·장·회차·절 범위). 어느 통독·화면에서 체크하거나 해제해도 같은 표시가 보인다.
- 회차: 한 통독표 안에서 같은 부분을 두 번째 읽는 항목(맥체인의 신약·시편 등)은 2회차로 따로 표시한다.
- 일차는 "읽는 요일"의 순번이다. 쉬는 요일을 두면 기간을 유지하고 분량을 다시 나누거나(`fit`), 분량을 유지하고 기간을 늘린다(`keep`).
- 처음부터 다시 읽기(내 진도): 기간과 장 수를 `br_cycles` 에 기록하고 표시는 지우지 않고 보관한다(`br_marks.cycle`). 달력·연속일은 계속 이어지고, 1,189장을 다 읽은 기록만 N독으로 센다.
- 형광펜(5색)은 절 단위, 묵상 메모는 여러 절에 500자까지. 둘 다 본인만 본다.

## 통독표

| 통독표 | 만드는 곳 |
|---|---|
| 성경 순서 1년·2년, 90일, 구약·신약 함께, 신약 90일·260일 | 설치할 때 절 수로 고르게 분배 (`server/api/lib/plans.php`) |
| 호너 시스템 | 열 목록에서 그때그때 계산 |
| 맥체인, 역사순 | `server/api/lib/*.csv` ← `tools/build_plans.py` (빠짐·겹침 검사) |
| 직접 만들기 / 관리자 CSV | 화면에서 |

- 맥체인 표는 1842년 R. M. M'Cheyne 의 성경읽기표(저작권 만료)이며, 공개 자료 [scottdc92/christian_json](https://github.com/scottdc92/christian_json) 을 받아 모든 절이 구약 1번, 신약·시편 2번인지 검사해 만들었다.
- 역사순 표는 이 프로젝트에서 장 단위로 직접 편성했다. 배열은 `tools/build_plans.py` 의 `CHRONO`.

## 본문 저작권

개역개정(대한성서공회), 쉬운성경(아가페), NIV(Biblica)는 저작권이 있는 역본이다.
본문 파일은 저장소에 올리지 않으며, 프로그램은 로그인한 회원에게만 본문을 보여 준다.
