<?php
// 단일 진입점: api/?r=/auth/me
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/plans.php';
require __DIR__ . '/lib/progress.php';
foreach (['auth', 'bible', 'plans', 'reads', 'admin'] as $name) {
    require __DIR__ . "/routes/$name.php";
}
dispatch();
