<?php

/*
 * Garde-fou : RefreshDatabase exécute migrate:fresh (destructif). Les tests ne
 * démarrent que si la base ciblée est explicitement une base de test.
 */

require __DIR__.'/../vendor/autoload.php';

$database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '';

if (! is_string($database) || ! str_ends_with($database, '_test')) {
    fwrite(STDERR, "Refus d'exécuter les tests : DB_DATABASE (\"{$database}\") doit se terminer par \"_test\".\n");
    exit(1);
}
