#!/usr/bin/env bash
# 로컬 시험 환경(XAMPP): 임시 MariaDB(3307) + php -S(8090, build/br)
#   bash tests/env.sh start <작업폴더>   # DB 를 새로 만들고 서버를 띄운다
#   bash tests/env.sh stop  <작업폴더>
set -e
cd "$(dirname "$0")/.."
WORK="$2"
[ -n "$WORK" ] || { echo "작업 폴더가 필요합니다"; exit 2; }
MY=/c/xampp/mysql/bin
PHP=/c/xampp/php/php.exe
if [ "$1" = start ]; then
  if [ ! -d "$WORK/db/mysql" ]; then
    mkdir -p "$WORK"
    "$MY/mysql_install_db.exe" --datadir="$(cygpath -w "$WORK")\\db" --password=root >/dev/null
  fi
  "$MY/mysqld.exe" --no-defaults --datadir="$(cygpath -w "$WORK")\\db" --port=3307 --bind-address=127.0.0.1 >"$WORK/mysqld.log" 2>&1 &
  for _ in $(seq 60); do "$MY/mysqladmin.exe" -uroot -proot -P3307 -h127.0.0.1 ping >/dev/null 2>&1 && break; sleep 0.5; done
  "$MY/mysql.exe" -uroot -proot -P3307 -h127.0.0.1 -e "DROP DATABASE IF EXISTS br_test; CREATE DATABASE br_test CHARACTER SET utf8mb4"
  rm -rf build/br/data/sessions
  cat > build/br/api/config.php <<'EOF'
<?php
return ['db' => ['host' => '127.0.0.1', 'port' => 3307, 'name' => 'br_test', 'user' => 'root', 'pass' => 'root'],
    'setup_key' => 'local-test-key', 'timezone' => 'Asia/Seoul', 'debug' => true,
    'push_test_endpoint' => 'http://127.0.0.1:8091/', 'openssl_cnf' => 'C:/xampp/php/extras/ssl/openssl.cnf'];
EOF
  "$PHP" -d extension_dir=C:/xampp/php/ext -S 127.0.0.1:8090 -t build/br >"$WORK/php.log" 2>&1 &
  echo $! > "$WORK/php.pid"
  sleep 1
  echo "http://127.0.0.1:8090/ (설치 키: local-test-key)"
else
  # 3307 로 띄운 서버만 끈다(다른 mysqld 는 건드리지 않음)
  "$MY/mysqladmin.exe" -uroot -proot -P3307 -h127.0.0.1 shutdown || true
  for _ in $(seq 60); do netstat -ano | grep -qE "127\.0\.0\.1:3307 .*LISTEN" || break; sleep 0.5; done
  sleep 2  # 데이터 폴더 잠금이 풀릴 때까지
  [ -f "$WORK/php.pid" ] && kill "$(cat "$WORK/php.pid")" 2>/dev/null || true
fi
