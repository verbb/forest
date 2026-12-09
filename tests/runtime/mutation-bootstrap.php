<?php
require_once __DIR__ . '/bootstrap.php';
$mutant = getenv('FOREST_MUTANT');
$root = realpath(dirname(__DIR__, 2) . '/.cache/forest-mutations');
if (!$root || !$mutant || !str_starts_with(realpath($mutant) ?: '', $root . '/')) {
    throw new RuntimeException('Mutation source must be an isolated generated fixture.');
}
require $mutant;
require __DIR__ . '/verify.php';
