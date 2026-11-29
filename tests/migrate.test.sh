#!/usr/bin/env bash
# 첫 버전(e7c2ef9)의 DB 가 /auth/me 한 번으로 새 구조가 되는지. env.sh start 직후에 실행한다.
set -e
cd "$(dirname "$0")/.."
SQL() { /c/xampp/mysql/bin/mysql.exe -uroot -proot -P3307 -h127.0.0.1 br_test "$@"; }
git show e7c2ef9:server/api/lib/schema.sql | SQL
SQL -e "INSERT INTO br_settings VALUES ('schema_version','1');
  INSERT INTO br_enrollments (user_id, plan_id, start_date, created_at) VALUES (1, 1, '2026-01-01', NOW());
  INSERT INTO br_reads (user_id, enrollment_id, day_no, book, chapter, read_at) VALUES
    (1, 1, 1, 1, 1, '2026-01-01 08:00'), (1, 0, 0, 1, 1, '2026-01-02 08:00'), (1, 1, 1, 1, 2, '2026-01-03 08:00')"
for _ in 1 2; do curl -sf "http://127.0.0.1:8090/api/index.php?r=/auth/me" >/dev/null; done
OUT=$(SQL -N -e "SELECT weekdays, pace FROM br_enrollments; SELECT v FROM br_settings WHERE k='schema_version';
  SHOW TABLES LIKE 'br_highlights'; SHOW TABLES LIKE 'br_notes'; SELECT COUNT(*), MIN(read_at) < '2026-01-02' FROM br_marks;
  SHOW TABLES LIKE 'br_reads%'; SELECT COUNT(*) FROM br_cycles; SELECT SUM(cycle) FROM br_marks;
  SHOW TABLES LIKE 'br_tokens'; SHOW TABLES LIKE 'br_gifts'; SELECT COUNT(*) FROM br_groups WHERE week_goal = 0" | tr -d '\r' | tr '\t\n' '  ')
[ "$OUT" = "127 fit 3 br_highlights br_notes 2 1 br_reads_v1 0 0 br_tokens br_gifts 0 " ] && echo "ok  업그레이드" || { echo "실패: [$OUT]"; exit 1; }
