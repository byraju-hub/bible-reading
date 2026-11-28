# 성경통독 프로그램 (bible-reading) — 구조·설계 계획서

- 작성일: 2026-11-28
- 상태: 설계 단계. 코딩 전.
- 배포 위치: `https://byraju.mycafe24.com/br/` (cafe24 `~/www/br`)
- DB 접두어: `br_`
- 저장소: `github.com/byraju-hub/bible-reading` (비공개)
- 디자인 시안: [`design/mockup.html`](../design/mockup.html)

---

## 1. 목표

교인 각자가 로그인해서 정해진 통독표에 따라 날마다 성경을 읽고, 장을 다 읽으면 장 끝에서 **읽음**을 눌러 기록하는 웹 프로그램.

1. 본문은 **개역개정**을 기본으로 보여 주고, 대조 역본으로 **쉬운성경**이나 **NIV** 중 하나를 고를 수 있다(대조 없음도 가능).
2. 통독 방법을 여러 가지 제공한다(성경 순서, 맥체인, 역사순 등. 4장 참고).
3. 장 끝의 **읽음** 버튼으로 읽은 장을 회원별로 저장하고, 진도·연속일·밀린 분량을 보여 준다.
4. 간단한 회원가입과 로그인, 그리고 관리자 화면(회원·통독표·공동 통독 현황)을 둔다.
5. 휴대폰 홈 화면에 올려 앱처럼 쓸 수 있게 한다(PWA).

### 범위 밖 (1차)
- 오디오 성경, 묵상 나눔 게시판, 푸시 알림(cafe24 cron 확인 후 2차 검토)
- 본문 검색, 형광펜·메모(2차 후보, 7장)

---

## 2. 기술 구성

기존 cafe24 프로젝트(sermon-inventory `/si`, 교적 `/cm`)와 같은 틀을 쓴다. 서버에 Node가 없고 PHP와 MariaDB만 쓸 수 있기 때문이다.

| 영역 | 선택 | 이유 |
|---|---|---|
| 화면 | 빌드 없는 바닐라 JS(ES 모듈) + 해시 라우팅(`#/read/43/3`) | `/si`와 같은 방식. 빌드 단계가 없어 배포가 단순함 |
| 서버 | PHP 7.4+ 단일 진입점 `api/index.php` + 라우트 파일 | `/si`의 `core.php`(라우터·PDO·CSRF·세션) 구조를 가져와 씀 |
| DB | MariaDB(cafe24), 테이블 접두어 `br_` | 회원·통독표·읽음 기록만 저장 |
| 본문 | 장 단위 JSON 파일 3,567개(1,189장 × 3역본), PHP가 로그인 확인 후 전달 | DB 부하 없이 빠름. 웹 루트에서 직접 열 수 없게 막음(저작권, 8장) |
| 오프라인 | Service Worker: 앱 껍데기 캐시 + 읽은 장 캐시 | 지하철 등에서도 읽기 가능 |
| 글꼴 | 본문 Noto Serif KR(명조), 화면 Pretendard | 성경 본문은 명조가 읽기 편함 |

---

## 3. 원본 자료 확인 결과

`C:\Users\byraj\projects\sermon-inventory\data\`(= cafe24 `/si/data`)에 세 역본이 **압축 없이 JSON**으로 있다.

| 파일 | 역본 | 크기 | 절 줄 수 | 합쳐진 절 | 소제목 | 장 수 |
|---|---|---|---|---|---|---|
| `bible.json` | 개역개정 | 7.7MB | 31,088 | 11 | 2,429 | 1,189 |
| `easy.json` | 쉬운성경 | 8.6MB | 31,102 | 0 | 2,214 | 1,189 |
| `niv.json` | NIV | 6.8MB | 31,034 | 0 | 없음 | 1,189 |

구조(세 파일 공통):
```json
{ "version": "개역개정", "book_count": 66,
  "books": [ { "order": 1, "name": "창세기", "short": "창", "aliases": [...], "chapters": 50,
               "verses": [ { "chapter": 1, "verse": "1", "v1": 1, "v2": 1,
                             "text": "태초에 하나님이 천지를 창조하시니라", "title": "천지 창조" } ] } ] }
```
- NIV는 `name`이 영어("Genesis")이고 `name_ko`가 따로 있다.
- 세 역본 모두 장 수가 1,189로 같으므로 **장 단위로 그대로 맞춰 볼 수 있다.**
- 절 수가 조금씩 다른 곳(합쳐진 절 `v1≠v2`, NIV에 없는 절 등)은 **절 번호(v1~v2) 기준으로 맞추고**, 한쪽에 없는 절은 빈칸으로 둔다. 예: 개역개정 `18-19`절 한 줄 ↔ NIV 18절, 19절 두 줄을 한 칸에 묶어 보여 줌.
- 책 이름·약어·영문 코드는 `sermon-inventory/api/lib/books.json`, 장별 절 수는 `verse_counts.json`을 가져와 쓴다.

### 변환 (tools/split_bible.py)
원본 JSON → `data/bible/{역본}/{책번호}/{장}.json` 으로 나눈다.
```json
{ "v": "krv", "b": 19, "c": 23,
  "vs": [ { "n": "1", "a": 1, "z": 1, "t": "여호와는 나의 목자시니 …", "h": "다윗의 시" } ] }
```
역본 코드: `krv`(개역개정), `easy`(쉬운성경), `niv`(NIV). 한 장 평균 6~8KB, gzip 후 2~3KB.
원본과 변환 결과는 **git에 올리지 않는다**(`.gitignore`). 저장소에는 변환 스크립트만 둔다.

---

## 4. 통독 방법 정리

웹에서 널리 쓰이는 방법을 조사해 1차에 7가지를 넣는다. 통독표는 모두 "날짜(일차) → 읽을 범위 목록" 한 가지 형식으로 저장하므로 나중에 더 넣기 쉽다.

| # | 이름 | 기간 | 하루 분량 | 구성 | 통독표 생성 |
|---|---|---|---|---|---|
| 1 | **성경 순서 1년 1독** | 365일 | 3~4장 | 창세기 → 요한계시록 순서대로 | 자동 생성 |
| 2 | **맥체인 성경읽기** | 365일 | 4곳 | 하루 네 곳(가정 2곳, 개인 2곳). 1년에 구약 1번, 신약·시편 2번 | 공개 자료(1842, 저작권 없음) 입력 |
| 3 | **역사순(연대기순) 1년** | 365일 | 3~4장 | 사건이 일어난 순서. 욥기를 창세기 11장 뒤에, 시편을 다윗 이야기 사이에, 선지서를 열왕기·역대기 해당 시대에, 서신서를 사도행전 사이에 | 직접 편성(아래 주의) |
| 4 | **구약·신약 함께 1년** | 365일 | 구약 2~3장 + 신약 1장 | 매일 구약과 신약을 나란히 읽음 | 자동 생성 |
| 5 | **90일 통독** | 90일 | 약 13장 | 성경 순서. 짧은 기간 집중 통독 | 자동 생성 |
| 6 | **신약 90일 / 신약 1년** | 90일·260일 | 약 3장·1장 | 마태복음 → 요한계시록. 처음 시작하는 사람용 | 자동 생성 |
| 7 | **호너 시스템** | 정해진 끝 없음 | 10장 | 열 목록(복음서, 모세오경, 서신 Ⅰ·Ⅱ, 지혜서, 시편, 잠언, 역사서, 선지서, 사도행전)에서 하루 한 장씩. 목록 길이가 달라 날마다 다른 조합이 됨 | 자동 생성 |
| + | **2년 1독**, **사용자 지정** | 자유 | 자유 | 범위(전체·구약·신약·책 선택)와 기간 또는 끝날을 정하면 자동 분배 | 자동 생성 |

### 분배 방식
- 자동 생성 통독표는 장 수가 아니라 **절 수로 나눠** 하루 읽는 양을 고르게 한다(시편 117편과 119편이 같은 하루치가 되지 않게). 다만 한 장을 쪼개지는 않는다.
- 맥체인·역사순처럼 정해진 표는 `plans/*.csv`로 저장소에 두고 설치할 때 DB에 넣는다.
- CSV 형식: `일차,순번,책번호,시작장,끝장,시작절,끝절,구역이름` (절은 비우면 장 전체)

### 주의
- **역사순**: 국내에서 많이 쓰는 특정 저자의 통독표(예: 통성경)는 저작물이므로 그대로 옮기지 않는다. 학계에서 널리 쓰는 연대 배열을 바탕으로 직접 편성하고, 편성 근거를 `plans/chronological.md`에 적는다. 일부 날짜는 장 일부(절 범위)를 읽게 된다.
- **맥체인**은 원래 1월 1일 시작 기준이다. 아무 날짜에나 시작해도 되도록 "1일차"부터 센다.

참고 자료: [Ligonier 통독표 모음](https://ligonier.org/blog/bible-reading-plans/), [YouVersion M'Cheyne 1년](https://my.bible.com/en/reading-plans/24), [Truth for Life 통독표 고르기](https://blog.truthforlife.org/choosing-a-bible-reading-plan-for-the-new-year), [BibleGateway 통독표](https://beta.biblegateway.com/reading-plans/), 국내 90일 통독 교재(에스라 사역원 「90일 성경일독」).

---

## 5. 화면 구성

| 경로 | 화면 | 내용 |
|---|---|---|
| `#/` | 오늘 | 오늘 읽을 범위, 진도율, 연속일, 밀린 날 수. "이어서 읽기" 버튼 |
| `#/read/{책}/{장}` | 본문 읽기 | 개역개정 + 대조 역본. 장 끝에 **읽음** 버튼. 다음 장으로 이동 |
| `#/plans` | 통독표 고르기 | 4장의 통독표 카드. 시작일을 정해 시작. 진행 중 통독표 전환·일시정지 |
| `#/plan/{id}` | 통독표 일정 | 일차별 범위와 완료 여부. 밀린 날 "따라잡기"·"일정 다시 짜기" |
| `#/progress` | 내 진도 | 66권 격자(장마다 칸 하나, 읽은 장은 칠함), 달력, 통계 |
| `#/bible` | 성경 목차 | 통독표와 상관없이 자유롭게 읽기(읽음 기록은 "자유 읽기"로 저장) |
| `#/me` | 내 정보 | 이름·비밀번호 변경, 읽기 설정(대조 역본, 글자 크기, 어두운 화면) |
| `#/login`, `#/join` | 로그인·가입 | |
| `#/admin/*` | 관리자 | 6장 |

### 본문 읽기 화면
- **대조 선택**: 위쪽에 `대조 없음 · 쉬운성경 · NIV` 세 칸 선택. 고른 값은 회원 설정에 저장.
- **배치**: 넓은 화면(태블릿 가로·PC)은 왼쪽 개역개정, 오른쪽 대조 역본을 절마다 같은 줄에 맞춤. 휴대폰은 개역개정 절 바로 아래에 대조 역본을 작은 글씨로.
- 개역개정·쉬운성경의 소제목을 단락 앞에 표시.
- 장 끝: "창세기 1장을 다 읽으셨나요?" + **읽음** 버튼. 누르면 체크 표시로 바뀌고, 오늘 범위에 남은 장이 있으면 "다음: 창세기 2장" 버튼이 나온다. 잘못 눌렀으면 다시 눌러 취소.
- 오늘 범위를 다 읽으면 "오늘 통독 완료" 표시.
- 화면 위 진행 막대: 오늘 범위 중 몇 장째인지.

---

## 6. 회원과 관리자

### 회원
- 가입: 아이디, 이름, 비밀번호(8자 이상). 이메일·소속(교구/목장)은 선택.
- 가입 방식은 관리자 설정으로 고른다: **바로 사용**(기본) / **관리자 승인 후 사용**.
- 로그인: PHP 세션 + CSRF 토큰. 로그인 실패 5번이면 1분 대기(`/si`와 같음). 로그인 유지(30일) 선택.
- 비밀번호 찾기는 메일 발송 대신 **관리자가 임시 비밀번호로 초기화**한다(cafe24 메일 발송 설정이 번거로움).

### 관리자 화면
| 메뉴 | 기능 |
|---|---|
| 현황 | 전체 회원 수, 오늘 읽은 사람 수, 통독표별 진행 인원, 최근 7일 읽은 장 수 |
| 회원 | 목록·검색, 승인, 역할(관리자/회원) 변경, 비밀번호 초기화, 정지, 회원별 진도 보기 |
| 공동 통독 | 교회 전체 통독 만들기(예: "2027 신년 통독", 맥체인, 1월 1일 시작). 회원이 참여하면 같은 일정으로 읽고, 관리자는 참여자별 진도율을 표로 봄 |
| 통독표 | 기본 통독표 공개/숨김, 순서, CSV로 새 통독표 올리기 |
| 설정 | 사이트 이름, 가입 방식, 공지 한 줄(오늘 화면 위에 표시) |

첫 관리자는 설치 화면(`/br/install/`)에서 만든다.

---

## 7. DB 설계 (`br_`)

```sql
br_users         id, username UNIQUE, password_hash, name, email, group_name,
                 role ENUM('admin','member'), status ENUM('active','pending','blocked'),
                 prefs JSON            -- {"compare":"niv","font":18,"theme":"light"}
                 created_at, last_login_at

br_settings      k PRIMARY KEY, v       -- site_name, join_mode, notice, schema_version

br_plans         id, slug UNIQUE, name, description, kind ENUM('fixed','generated','cycle'),
                 days, is_public, sort, created_by, created_at
br_plan_items    plan_id, day_no, seq, book, ch_from, ch_to, v_from NULL, v_to NULL, label
                 PRIMARY KEY(plan_id, day_no, seq)

br_groups        id, name, plan_id, start_date, description, is_open, created_by, created_at
                                        -- 공동 통독

br_enrollments   id, user_id, plan_id, group_id NULL, start_date, day_offset,
                 status ENUM('active','paused','done'), created_at, finished_at
                                        -- 회원이 시작한 통독. day_offset = 일정 다시 짜기로 미룬 날 수

br_reads         id, user_id, enrollment_id (0 = 자유 읽기), day_no (0 = 자유 읽기),
                 book, chapter, version, read_at
                 UNIQUE(user_id, enrollment_id, day_no, book, chapter)
                 INDEX(user_id, read_at), INDEX(user_id, book, chapter)
```

- **읽음 기준은 장.** 통독표 범위가 장 일부(절 범위)여도 그 항목 단위로 한 번 체크한다(`book, chapter`에 항목의 시작 장 저장).
- 맥체인처럼 1년에 같은 장을 두 번 읽는 통독표가 있어서, 읽음 기록은 `(통독, 일차, 장)`마다 따로 둔다.
- "하루 완료"는 그 날 항목이 모두 `br_reads`에 있으면 완료. 따로 저장하지 않고 계산한다.
- "성경 전체 중 읽어 본 장"(66권 격자)은 `br_reads`에서 `(book, chapter)`를 중복 없이 센다.
- 오늘 일차 = `오늘 − start_date − day_offset + 1`.
- 연속일 = 하루라도 한 장 이상 읽은 날이 끊기지 않고 이어진 날 수.

---

## 8. API

모든 요청은 `/br/api/…`, JSON 응답. 표시가 없으면 로그인 필요.

| 메서드 | 경로 | 내용 |
|---|---|---|
| GET | `/auth/me` | 로그인 정보·설정 (로그인 안 해도 됨) |
| POST | `/auth/login` · `/auth/logout` · `/auth/join` | 로그인·로그아웃·가입 |
| POST | `/auth/password` · PUT `/me/prefs` | 비밀번호 변경, 읽기 설정 저장 |
| GET | `/bible/books` | 66권 목록(이름·약어·장 수) |
| GET | `/bible/{ver}/{book}/{ch}` | 한 장 본문. `ver` = krv·easy·niv |
| GET | `/plans` · `/plans/{id}` | 통독표 목록, 일정 |
| POST | `/enrollments` | 통독 시작 `{plan_id, start_date}` 또는 `{group_id}` |
| PATCH | `/enrollments/{id}` | 일시정지·다시 시작·일정 다시 짜기 |
| GET | `/today` | 진행 중 통독별 오늘 범위와 완료 여부, 밀린 날 |
| POST·DELETE | `/reads` | 읽음 체크·취소 `{enrollment_id, day_no, book, chapter, version}` |
| GET | `/progress` | 66권 격자 자료, 달력(날짜별 읽은 장 수), 통계 |
| GET·POST·PATCH | `/admin/users…` `/admin/groups…` `/admin/plans…` `/admin/settings` | 관리자 전용 |

**본문 보호**: `data/bible/`은 `.htaccess`로 직접 열지 못하게 막고, `/bible/{ver}/{book}/{ch}`가 로그인 확인 후 파일을 읽어 준다. 응답에는 `Cache-Control: private, max-age=604800`을 붙여 같은 장을 다시 받지 않게 한다.

---

## 9. 폴더 구조

```
bible-reading/
├─ docs/PLAN.md                 이 계획서
├─ design/mockup.html           디자인 시안
├─ public/                      → cafe24 ~/www/br 에 그대로 올림
│  ├─ index.html  sw.js  manifest.webmanifest  .htaccess
│  ├─ assets/  app.js  router.js  api.js  views/*.js  style.css  icons/
│  ├─ api/  index.php  config.sample.php (config.php 는 git 제외)
│  │     lib/ core.php  books.json  verse_counts.json  schema.sql  plan_gen.php
│  │     routes/ auth.php  bible.php  plans.php  reads.php  progress.php  admin.php
│  ├─ install/  index.php       첫 설치: 테이블 만들기, 첫 관리자, 통독표 넣기
│  └─ data/bible/{krv,easy,niv}/{1..66}/{장}.json   (git 제외, 변환해서 올림)
├─ plans/  mccheyne.csv  chronological.csv  chronological.md
└─ tools/  split_bible.py  build_plans.py  deploy.sh
```

---

## 10. 배포

- 대상: cafe24 `~/www/br` → `https://byraju.mycafe24.com/br/`
- 방법: 기존 `/cm`과 같이 `curl`로 SFTP(포트 22) 업로드. 접속 정보는 기존 파일(`church_manage\자료\ftp&db-info.txt`)에서 읽고, 값은 화면이나 저장소에 남기지 않는다.
- `index.html`은 마지막에 올린다. 사이트 방문 집계 줄(`<script src="/stats/t.js" defer>`)을 다른 사이트와 같이 넣을지 확인 필요.
- 본문 파일 3,567개는 처음 한 번만 올리고, 이후에는 바뀐 파일만 올린다.
- DB는 `/si`·`/cm`과 같은 cafe24 DB를 쓰고 `br_` 접두어로 구분한다.

---

## 11. 개발 단계

| 단계 | 내용 | 끝났다고 보는 기준 |
|---|---|---|
| 0. 준비 | 저장소, 계획서, 디자인 시안 | **이번 작업** |
| 1. 자료 | `split_bible.py`, 절 맞춤 검사, 통독표 생성기·CSV(맥체인·역사순) | 3역본 1,189장 변환, 통독표 7종 일정이 빠짐없이 1,189장을 덮는지 검사 통과 |
| 2. 뼈대 | PHP 라우터·DB·설치 화면, 회원가입·로그인 | cafe24 `/br/install/`에서 설치, 로그인 됨 |
| 3. 읽기 | 성경 목차, 본문 화면, 대조(쉬운성경·NIV), 읽기 설정 | 세 역본 대조가 PC·휴대폰에서 바르게 보임 |
| 4. 통독 | 통독표 고르기·시작, 오늘 화면, 장 끝 읽음 체크, 밀린 날·일정 다시 짜기 | 한 회원이 1주일치 읽고 진도가 맞게 나옴 |
| 5. 진도 | 66권 격자, 달력, 연속일 | |
| 6. 관리자 | 현황, 회원, 공동 통독, 통독표, 설정 | 공동 통독 참여자 진도표 확인 |
| 7. 마무리 | PWA·오프라인, 어두운 화면, 접근성 점검, 배포 | 아이폰·안드로이드 홈 화면에서 실행 |

2차 후보: 본문 검색, 형광펜·메모, 하루 읽기 알림, 통독 완주 증서(PDF), 오디오 연결.

---

## 12. 정해야 할 것 (기본값으로 진행하고, 바꾸려면 말씀해 주세요)

1. **본문 공개 범위** — 개역개정(대한성서공회), 쉬운성경(아가페), NIV(Biblica)는 모두 저작권이 있는 역본이다. 기본값은 **로그인한 회원만 본문을 볼 수 있게** 하는 것이다. 교회 밖으로 공개하려면 각 출판사 허락이 필요하다.
2. **가입 방식** — 기본값 "바로 사용". 교인만 받으려면 "관리자 승인".
3. **공동 통독** — 1차에 넣는 것으로 잡음(관리자가 교회 전체 통독을 열고 진도를 봄).
4. **역사순 통독표** — 직접 편성(4장 주의). 교회에서 이미 쓰는 표가 있으면 CSV로 받아 넣을 수 있다.
5. **화면 기술** — `/si`와 같은 바닐라 JS로 잡음. 교적·플래너처럼 Svelte로 하길 원하면 1단계 전에 바꾼다.
