<?php

/*
 * Router für PHPs eingebauten Webserver (`php -S ... -t public router.php`).
 *
 * Der CLI-Server kennt kein URL-Rewriting: ohne Router würden /api/... oder
 * /admin mit 404 enden. Vorhandene Dateien werden direkt ausgeliefert,
 * alles andere geht an Flarums public/index.php.
 */

$docroot = realpath($_SERVER['DOCUMENT_ROOT'] ?? (__DIR__.'/public'));

if ($docroot === false) {
    http_response_code(500);
    echo 'public/ nicht gefunden – läuft der Server im Flarum-Root?';
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Kein Path-Traversal: Datei muss innerhalb von public/ liegen.
$file = realpath($docroot.$path);

if ($path !== '/' && $file !== false && is_file($file) && str_starts_with($file, $docroot)) {
    return false; // PHP liefert die Datei selbst aus
}

// Wie ein echter Webserver ins Docroot wechseln – public/index.php löst
// seine Includes (require '../site.php') relativ zum CWD auf.
chdir($docroot);

require $docroot.'/index.php';
