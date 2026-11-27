{
  pkgs,
  lib,
  config,
  inputs,
  ...
}:

let
  dotenv = {
    enable = true;
    disableHint = true;
  };
  # Flarum 2.x verlangt PHP ^8.3 (docs.flarum.org/install).
  phpVersion = "8.4";
  port = 8000;

  # Konfiguration für das nicht-interaktive `php flarum install --file`.
  # Was der Installer versteht: framework/core/src/Install/Console/FileDataProvider.php
  installConfig = pkgs.writeText "flarum-install.json" (
    builtins.toJSON {
      debug = true;
      baseUrl = "http://localhost:${toString port}";

      databaseConfiguration = {
        driver = "sqlite";
        # relativ zum Flarum-Root; der Installer legt die Datei an
        database = "storage/flarum.sqlite";
      };

      adminUser = {
        username = "admin";
        password = "password";
        email = "admin@example.com";
      };

      settings = {
        forum_title = "Flarum Dev";
        # Mailpit (services.mailpit) – UI unter http://localhost:8025
        mail_driver = "smtp";
        mail_host = "127.0.0.1";
        mail_port = "1025";
        mail_encryption = "";
        mail_from = "forum@localhost";
      };
    }
  );
in
{
  # Die .env wird von direnv geladen (siehe .envrc), damit Secrets nicht im
  # Nix-Store landen. Nur den devenv-Hinweis dazu abschalten.
  # Alternative (überall, aber Secret landet im Nix-Store):
  #   dotenv.enable = true;
  dotenv.disableHint = true;

  # https://devenv.sh/languages/
  languages.php = {
    enable = true;
    version = phpVersion;

    # nixpkgs aktiviert curl, dom, fileinfo, json, mbstring, openssl,
    # tokenizer, session bereits per Default.
    extensions = [
      "pdo_sqlite"
      "sqlite3"
      "gd"
      "zip"
      "intl"
      "opcache"
      "exif"
    ];

    ini = ''
      memory_limit = 512M
      upload_max_filesize = 20M
      post_max_size = 20M
      max_execution_time = 120
      date.timezone = "Europe/Berlin"
    '';
  };

  packages = [
    pkgs.git
    pkgs.unzip
    pkgs.curl
    pkgs.sqlite # sqlite3-CLI, z.B. für `sqlite3 storage/flarum.sqlite`
    pkgs.jq
  ];

  # SMTP-Sink für Registrierungs-/Benachrichtigungsmails
  services.mailpit.enable = true;

  # https://devenv.sh/scripts/
  scripts.flarum-setup.exec = ''
    set -euo pipefail

    if [ ! -f composer.json ]; then
      echo "→ Lade Flarum-Skeleton (composer create-project)…"
      tmpdir="$(mktemp -d)"
      trap 'rm -rf "$tmpdir"' EXIT
      composer create-project flarum/flarum:^2.0.0 "$tmpdir" --no-interaction --prefer-dist
      # -n: vorhandene Dateien (z.B. .gitignore) nicht überschreiben
      cp -a -n "$tmpdir/." .
    elif [ ! -d vendor ]; then
      echo "→ Composer-Abhängigkeiten installieren…"
      composer install --no-interaction --prefer-dist
    fi

    mkdir -p storage public/assets/avatars

    if [ ! -f config.php ]; then
      echo "→ Installiere Flarum (SQLite)…"
      php flarum install --file=${installConfig} --config=config.php
    fi

    php flarum cache:clear
    echo "✔ Fertig: devenv up  →  http://localhost:${toString port}"
  '';

  # OpenAPI-Spec aus der laufenden Installation generieren (inkl. Extensions)
  scripts.flarum-api-spec.exec = ''
    cd "$DEVENV_ROOT"
    php tools/api-spec.php "''${1:-api-spec.json}"
  '';

  scripts.flarum-serve.exec = ''
    exec php -S 127.0.0.1:${toString port} -t public router.php
  '';

  # https://devenv.sh/processes/  → `devenv up`
  processes.flarum.exec = "php -S 127.0.0.1:${toString port} -t public router.php";

  # https://devenv.sh/tests/
  enterTest = ''
    php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'
    php -m | grep -qi pdo_sqlite
  '';

  enterShell = ''
    echo "Flarum dev shell · PHP $(php -r 'echo PHP_VERSION;') · SQLite $(sqlite3 --version | cut -d' ' -f1)"
    if [ ! -f config.php ]; then
      echo "→ Erstsetup:   flarum-setup"
    else
      echo "→ Server:      devenv up   (http://localhost:${toString port})"
      echo "→ Mailpit UI:  http://localhost:8025"
    fi
  '';

  # See full reference at https://devenv.sh/reference/options/
}
