# Produktions-Image für Flarum

Das Image enthält dieses Projekt inklusive der lokalen `api-docs`-Extension,
PHP 8.4-FPM, Nginx und Supervisor. Es lauscht als nicht-root Benutzer auf
Port `8080`. `config.php` und lokale Entwicklungsdaten werden nicht ins Image
kopiert.

```bash
docker build -f docker/Dockerfile -t flarum:local .
```

Für Kubernetes wird das Image in eine für den Cluster erreichbare Registry
gepusht. Danach `image.repository` und `image.tag` im Helm-Chart setzen.

## Lokaler Test

`docker/compose.yaml` ist ein einfacher Smoke-Test mit persistentem SQLite und
Port `8080`. Er setzt ein Entwicklungs-Adminpasswort und ist keine produktive
Kurzbeschreibung für Secret-Management.

```bash
docker compose -f docker/compose.yaml up --build
# http://localhost:8080 (admin / change-me)
```

Das Helm-Deployment nutzt denselben Entrypoint und dasselbe Standard-Kommando.
Der initiale Installations-Job wird durch den Helm-Chart übernommen.
