<?php

/*
 * Schreibt die OpenAPI-3.1-Spec der aktuellen Installation als Datei.
 *
 *   php tools/api-spec.php [ziel.json]
 *
 * Die Logik steckt in der Extension local/api-docs (src/ApiSpecGenerator.php),
 * damit Tool, Swagger-UI-Route und CLI identisch generieren.
 */

declare(strict_types=1);

use Local\ApiDocs\ApiSpecGenerator;

$base = dirname(__DIR__);

require $base.'/vendor/autoload.php';

if (! class_exists(ApiSpecGenerator::class)) {
    require $base.'/local/api-docs/src/ApiSpecGenerator.php';
}

$site = require $base.'/site.php';
$app = $site->bootApp();

$generator = new ApiSpecGenerator($app->getContainer());

$target = $argv[1] ?? $base.'/api-spec.json';

$json = $generator->json();

if (file_put_contents($target, $json."\n") === false) {
    fwrite(STDERR, "Konnte $target nicht schreiben\n");
    exit(1);
}

printf("✓ %s geschrieben (%d Bytes)\n", $target, strlen($json) + 1);
