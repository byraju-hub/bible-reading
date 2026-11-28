<?php
// 이미 설치한 DB 를 새 구조로 올린다. 여러 번 실행해도 안전하다.

define('BR_SCHEMA', 2);

function migrate()
{
    try {
        $v = (int)val("SELECT v FROM br_settings WHERE k='schema_version'");
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') return; // 설치 전
        throw $e;
    }
    if ($v < 1 || $v >= BR_SCHEMA) return;
    // 2: 읽는 요일과 분량 방식, 형광펜, 묵상 메모, 회원별 읽음 표시, 통독 기록
    db()->exec("CREATE TABLE IF NOT EXISTS br_cycles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  from_date DATE NOT NULL,
  to_date DATE NOT NULL,
  chapters SMALLINT UNSIGNED NOT NULL,
  plans VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS br_marks (
  user_id INT UNSIGNED NOT NULL,
  cycle INT UNSIGNED NOT NULL DEFAULT 0,
  book TINYINT UNSIGNED NOT NULL,
  chapter SMALLINT UNSIGNED NOT NULL,
  round SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  v_from SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  v_to SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  version VARCHAR(8) NOT NULL DEFAULT 'krv',
  read_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, cycle, book, chapter, round, v_from),
  INDEX (user_id, read_at),
  INDEX (read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS br_notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  book TINYINT UNSIGNED NOT NULL,
  chapter SMALLINT UNSIGNED NOT NULL,
  verse_from SMALLINT UNSIGNED NOT NULL,
  verses VARCHAR(800) NOT NULL,
  body VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (user_id, book, chapter),
  INDEX (user_id, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS br_highlights (
  user_id INT UNSIGNED NOT NULL,
  book TINYINT UNSIGNED NOT NULL,
  chapter SMALLINT UNSIGNED NOT NULL,
  verse SMALLINT UNSIGNED NOT NULL,
  color TINYINT UNSIGNED NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, book, chapter, verse)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach (['br_enrollments', 'br_groups'] as $table) {
        foreach (["weekdays TINYINT UNSIGNED NOT NULL DEFAULT 127", "pace VARCHAR(4) NOT NULL DEFAULT 'fit'"] as $column) {
            try {
                db()->exec("ALTER TABLE $table ADD COLUMN $column");
            } catch (PDOException $e) {
                if ($e->getCode() !== '42S21') throw $e; // 이미 있는 칸
            }
        }
    }
    // 통독별로 남기던 기록을 장 단위 표시 하나로 모은다. 옛 테이블은 이름만 바꿔 남긴다.
    if (val("SHOW TABLES LIKE 'br\\_reads'")) {
        db()->exec("INSERT IGNORE INTO br_marks (user_id, book, chapter, round, v_from, v_to, version, read_at)
            SELECT user_id, book, chapter, 1, 0, 0, MIN(version), MIN(read_at) FROM br_reads GROUP BY user_id, book, chapter");
        db()->exec('RENAME TABLE br_reads TO br_reads_v1');
    }
    set_setting('schema_version', (string)BR_SCHEMA);
}
