<?php
// 단일 진입점: api/?r=/auth/me
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/calendar.php';
require __DIR__ . '/lib/migrate.php';
require __DIR__ . '/lib/plans.php';
require __DIR__ . '/lib/marks.php';
require __DIR__ . '/lib/versions.php';
require __DIR__ . '/lib/progress.php';
require __DIR__ . '/lib/game.php';
require __DIR__ . '/lib/raju.php';
foreach (['auth', 'bible', 'cycles', 'highlights', 'notes', 'plans', 'reads', 'game', 'admin'] as $name) {
    require __DIR__ . "/routes/$name.php";
}
dispatch();
