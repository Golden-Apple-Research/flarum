#!/usr/bin/env php
<?php

declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

use Flarum\Install\AdminUser;
use Flarum\Install\DatabaseConfig;
use Flarum\Install\Steps\CreateAdminUser;
use Flarum\Install\Steps\EnableBundledExtensions;
use Flarum\Install\Steps\PublishAssets;
use Flarum\Install\Steps\RunMigrations;
use Flarum\Install\Steps\WriteSettings;
use Illuminate\Database\Capsule\Manager as Capsule;

require '/var/www/flarum/vendor/autoload.php';
$config = require '/var/www/flarum/config.php';
$dbConfig = $config['database'];

// Die Kernmigration muss vor dem Flarum-Boot laufen: Schon das Booten liest
// Einstellungen und Extensions aus der noch leeren Datenbank.
$capsule = new Capsule;
$capsule->addConnection($dbConfig, 'flarum');
$database = $capsule->getConnection('flarum');

(new RunMigrations(
    $database,
    new DatabaseConfig(
        $dbConfig['driver'],
        $dbConfig['host'] ?? null,
        (int) ($dbConfig['port'] ?? 3306),
        $dbConfig['database'],
        $dbConfig['search_path'] ?? 'public',
        $dbConfig['username'] ?? null,
        $dbConfig['password'] ?? null,
        (string) ($dbConfig['prefix'] ?? ''),
    ),
    '/var/www/flarum/vendor/flarum/core/migrations',
))->run();

$site = require '/var/www/flarum/site.php';
$app = $site->bootApp();
$container = $app->getContainer();
$database = $container->make(Illuminate\Database\ConnectionInterface::class);

$steps = [
    new WriteSettings($database, [
        'forum_title' => getenv('FLARUM_TITLE') ?: 'Flarum',
    ]),
    new CreateAdminUser($database, new AdminUser(
        getenv('FLARUM_ADMIN_USERNAME') ?: 'admin',
        getenv('FLARUM_ADMIN_PASSWORD') ?: throw new RuntimeException('FLARUM_ADMIN_PASSWORD is required'),
        getenv('FLARUM_ADMIN_EMAIL') ?: 'admin@example.com',
    )),
    new PublishAssets('/var/www/flarum/vendor', '/var/www/flarum/public/assets'),
    new EnableBundledExtensions($database, '/var/www/flarum/vendor', '/var/www/flarum/public/assets'),
];

foreach ($steps as $step) {
    echo $step->getMessage().'...';
    $step->run();
    echo "done\n";
}
