<p align="center">
<a href="https://flarum.org/"><img src="https://flarum.org/images/flarum.svg"></a>
</p>

<p align="center">
<a href="https://packagist.org/packages/flarum/core"><img src="https://poser.pugx.org/flarum/core/d/total.svg" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/flarum/core"><img src="https://poser.pugx.org/flarum/core/v/stable.svg" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/flarum/core"><img src="https://poser.pugx.org/flarum/core/license.svg" alt="License"></a>
</p>

## About Flarum

**[Flarum](https://flarum.org/) is a delightfully simple discussion platform for your website.** It's fast and easy to use, with all the features you need to run a successful community. It is designed to be:

* **Fast and simple.** No clutter, no bloat, no complex dependencies. Flarum is built with PHP so it’s quick and easy to deploy. The interface is powered by Mithril, a performant JavaScript framework with a tiny footprint.

* **Beautiful and responsive.** This is forum software for humans. Flarum is carefully designed to be consistent and intuitive across platforms, out-of-the-box.

* **Powerful and extensible.** Customize, extend, and integrate Flarum to suit your community. Flarum’s architecture is amazingly flexible, with a powerful Extension API.

![screenshot](https://flarum.org/assets/flarum/home-screenshot.png)

## Installation

Read the **[Installation guide](https://docs.flarum.org/install)** to get started. For support, refer to the [documentation](https://docs.flarum.org/), and ask questions on the [community forum](https://discuss.flarum.org/) or [Discord chat](https://flarum.org/discord/).

## Contributing

Thank you for considering contributing to Flarum! Please read the **[Contributing guide](https://docs.flarum.org/contributing)** to learn how you can help.

This repository only holds the Flarum skeleton application. Most development happens in [flarum/core](https://github.com/flarum/core).

## Security Vulnerabilities

If you discover a security vulnerability within Flarum, please follow our [security policy](https://github.com/flarum/core/security/policy) so we can address it promptly.

## License

Flarum is open-source software licensed under the [MIT License](https://github.com/flarum/flarum/blob/master/LICENSE).


---

## Lokale Entwicklungsumgebung (devenv / Nix)

Voraussetzungen: Nix mit Flakes, [devenv](https://devenv.sh) und optional direnv.

```bash
direnv allow     # oder: devenv shell
flarum-setup     # Skeleton + composer install + SQLite-Installation (idempotent)
devenv up        # Forum auf http://localhost:8000, Mailpit-UI auf http://localhost:8025
```

- Login: `admin` / `password` (`admin@example.com`) – konfiguriert in `devenv.nix`
- Datenbank: `storage/flarum.sqlite` (`sqlite3 storage/flarum.sqlite`)
- Reset: `rm config.php storage/flarum.sqlite && flarum-setup`
- Konsole: `php flarum list`, Tests: `devenv test`, Mail: Mailpit auf SMTP-Port 1025

## REST-API

Flarum 2 spricht **JSON:API 1.1** (`application/vnd.api+json`), keine handgeschriebene
REST-Spec. Die Endpunkte entstehen zur Laufzeit aus den PHP-Ressourcen
(`Flarum\Api\Resource\*`) plus allen installierten Extensions.

```bash
flarum-api-spec          # -> api-spec.json (OpenAPI 3.1, inkl. Extension-Felder)
```

Die Extension `local/api-docs` liefert dieselbe Spec live aus (nur für Admins):

- `http://localhost:8000/api/docs` – Swagger UI (Button „Docs neu generieren“ in der Kopfleiste)
- `http://localhost:8000/api/docs/openapi.json` – OpenAPI 3.1 (JSON)
- `POST http://localhost:8000/api/docs/regenerate` – Spec sofort neu generieren (JSON-Statistik)
- Admin → Extensions → *API Docs* → Button „Dokumentation“ führt zur Swagger UI

```bash
php flarum api-docs generate      # Spec neu generieren (Alias: regenerate, rebuild)
php flarum api-docs status        # on/off, swagger on/off, clear, url + Cache-Alter
```

Auth für externe Clients (API-Key, siehe `api_keys`-Tabelle):

```
Authorization: Token <40-Zeichen-Key>; userId=1
```
