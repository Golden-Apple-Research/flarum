#!/bin/sh
set -eu

# Wird sowohl vom Docker-Entrypoint als auch vom Helm-Init-Container genutzt.
# Zugangsdaten werden nur über Umgebungsvariablen übergeben.
install_file="$(mktemp /tmp/flarum-install.XXXXXX)"
trap 'rm -f "$install_file"' EXIT HUP INT TERM
export INSTALL_FILE="$install_file"

php -r '
$driver = getenv("DB_DRIVER") ?: "sqlite";
$database = $driver === "sqlite"
    ? ["driver" => "sqlite", "database" => "storage/flarum.sqlite"]
    : [
        "driver" => $driver,
        "host" => getenv("DB_HOST") ?: "localhost",
        "port" => (int) (getenv("DB_PORT") ?: 3306),
        "database" => getenv("DB_DATABASE") ?: "flarum",
        "username" => getenv("DB_USERNAME") ?: "flarum",
        "password" => getenv("DB_PASSWORD") ?: "",
        "prefix" => getenv("DB_PREFIX") ?: "",
    ];

$configuration = [
    "debug" => filter_var(getenv("FLARUM_DEBUG") ?: "false", FILTER_VALIDATE_BOOL),
    "baseUrl" => rtrim(getenv("FLARUM_URL") ?: "http://localhost:8080", "/"),
    "databaseConfiguration" => $database,
    "adminUser" => [
        "username" => getenv("FLARUM_ADMIN_USERNAME") ?: "admin",
        "password" => getenv("FLARUM_ADMIN_PASSWORD") ?: throw new RuntimeException("FLARUM_ADMIN_PASSWORD is required"),
        "email" => getenv("FLARUM_ADMIN_EMAIL") ?: "admin@example.com",
    ],
    "settings" => [
        "forum_title" => getenv("FLARUM_TITLE") ?: "Flarum",
    ],
];

file_put_contents(
    getenv("INSTALL_FILE"),
    json_encode($configuration, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
);
'

php flarum install \
    --file="$install_file" \
    --config="${FLARUM_CONFIG_PATH:-storage/config.php}"
