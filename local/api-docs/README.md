# API Docs (OpenAPI / Swagger UI) für Flarum 2

Generiert aus der **laufenden** Installation eine OpenAPI-3.1-Spec (alle Resourcen und
Felder inklusive der installierten Extensions) und zeigt sie wahlweise als Swagger UI.

Flarum selbst liefert keine OpenAPI-Datei aus: die API ist JSON:API 1.1 und wird
deklarativ in PHP beschrieben (`Flarum\Api\Resource\*` + `flarum/json-api-server`).
Diese Extension liest das zur Laufzeit aus dem Container.

## Endpunkte

| Pfad | Inhalt |
|---|---|
| `GET /api/docs` | Swagger UI (HTML, Assets von jsDelivr) |
| `GET /api/docs/openapi.json` | OpenAPI 3.1 als JSON (`?refresh=1` erzwingt Neugenerierung) |
| `POST /api/docs/regenerate` | Spec sofort neu generieren, Antwort: `paths`, `operations`, `schemas`, `bytes`, `duration_ms` |

In der Swagger-UI gibt es dafür den Button **„Docs neu generieren“** in der Kopfleiste: er ruft
den POST-Endpunkt auf (mit CSRF-Token aus der Admin-Session) und lädt die frische Spec direkt
in die Oberfläche, ohne die Seite neu zu laden.

In der Administration (Admin → Extensions → *API Docs (OpenAPI / Swagger UI)*) verlinkt der
Button **„Dokumentation“** auf `/api/docs`.

Zugriff nur für Admins (`administrate`-Berechtigung) – die Spec beschreibt die
komplette API inkl. interner Endpunkte.

Warum `/api/...`: Flarum leitet jedes `/api/*` in die API-App und strippt das Präfix,
eine Forum-Route wie `/api-docs` käme dort als `/-docs` an und liefe ins Leere.

## Installation

Als Path-Repository im Flarum-Projekt (wie hier) oder als normales Composer-Package:

```json
{
  "repositories": [{ "type": "path", "url": "local/api-docs" }],
  "require": { "local/api-docs": "*" }
}
```

```bash
composer update local/api-docs
php flarum extension:enable local-api-docs
php flarum cache:clear
```

## Konfiguration

```bash
php flarum api-docs generate      # Spec sofort neu generieren (Aliase: regenerate, rebuild)
php flarum api-docs status        # aktueller Zustand inkl. Alter/Größe der Cache-Datei
php flarum api-docs on | off      # Endpunkte aktivieren / deaktivieren (off = 404)
php flarum api-docs swagger-on    # /api/docs zeigt die Swagger-Oberfläche
php flarum api-docs swagger-off   # /api/docs leitet auf openapi.json um
php flarum api-docs clear         # Spec-Cache (storage/api-docs) löschen
php flarum api-docs url           # Endpunkte auflisten
```

`generate` ist idempotent und überschreibt `storage/api-docs/openapi.json`; der HTTP-Endpunkt
tut dasselbe und antwortet mit den Kennzahlen als JSON (nur Admins, CSRF-geschützt – ohne
gültiges Token kommt 400 `csrf_token_mismatch`).

Settings-Keys: `local-api-docs.enabled`, `local-api-docs.swagger`,
`local-api-docs.cache_ttl` (Sekunden, Standard 300, `0` = immer neu generieren).

## Swagger UI benutzen

1. `/api/docs` als Admin öffnen.
2. „Authorize“ → Wert `Token <api-key>; userId=1` (API-Key aus der `api_keys`-Tabelle).
3. Oder ohne Header arbeiten: die Seite läuft in der Admin-Session und setzt für
   schreibende Requests automatisch `X-CSRF-Token`.

## Grenzen der generierten Spec

- Business-Validierung (z.B. Pflichtfelder) steckt in PHP-Validatoren, nicht im
  JSON-Schema → Fehler kommen als JSON:API `errors[]` mit `source.pointer`.
- Controller-Routen (`/token`, `/sessions`, …) sind ohne Request-/Response-Schema enthalten.
- Nach Extension- oder Flarum-Updates: `php flarum api-docs generate` bzw. der Button in der UI
  (oder TTL abwarten).
- Swagger-UI-Assets kommen per CDN; ohne Internet bleibt `openapi.json` nutzbar.
