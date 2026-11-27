# Flarum Helm-Chart

Dieser Chart installiert das OCI-Image dieses Projekts mit PHP-FPM/Nginx,
persistentem Storage und optionaler Ingress-Anbindung. Das Image selbst wird
nicht von Helm gebaut; seine Definition liegt in `../docker/Dockerfile`.

## Voraussetzungen

- Kubernetes 1.27+ und Helm 3+
- ein OCI-Image dieses Projekts in einer erreichbaren Registry
- ein StorageClass mit dynamischem Provisioning oder vorhandene PVCs
- für Ingress: ein installierter Ingress-Controller

## Schnellstart (SQLite)

```bash
helm upgrade --install flarum ./helm \
  --namespace forum --create-namespace \
  --set image.repository=registry.example.com/flarum \
  --set image.tag=1.0.0 \
  --set flarum.url=http://flarum.local \
  --set installation.admin.password='bitte-aendern'
```

Das Standard-Adminpasswort `change-me-now` dient nur für lokale Tests und muss
produktiv ersetzt werden. SQLite ist nur mit **einer Replica** und
`strategy.type=Recreate` zulässig.

Beim ersten Start installiert ein Init-Container Flarum in den Storage-PVC.
Ein Marker verhindert erneute Installationen. Nach Updates führt derselbe
Init-Container standardmäßig `php flarum migrate` aus. Die Datenbank und der
PVC bleiben bei `helm uninstall` erhalten bzw. müssen gemäß Reclaim-Policy
behandelt werden.

## MySQL/MariaDB (empfohlen)

Datenbank und Benutzer werden nicht von diesem Chart installiert und müssen
vorher angelegt werden. Secrets können direkt über `database.password` und
`installation.admin.password` gesetzt werden; besser ist die Referenz auf
bereits vorhandene Secrets:

```bash
kubectl -n forum create secret generic flarum-database \
  --from-literal=host=mariadb.forum.svc.cluster.local \
  --from-literal=port=3306 \
  --from-literal=database=flarum \
  --from-literal=username=flarum \
  --from-literal=password='datenbank-passwort'

kubectl -n forum create secret generic flarum-admin \
  --from-literal=password='admin-passwort'
```

Dann `helm/ci/mariadb-values.yaml` kopieren und URL, Image und Hostnamen
anpassen:

```bash
helm upgrade --install flarum ./helm -n forum -f values-production.yaml
```

Die generierte `config.php` liest Datenbankdaten zur Laufzeit aus
Umgebungsvariablen; Passwörter stehen deshalb nicht in der ConfigMap.

## Ingress und URL

`flarum.url` muss der tatsächlichen externen URL entsprechen (HTTPS empfohlen).
Für das mitgelieferte Beispiel muss `flarum.local` auf den Ingress-Controller
zeigen, beispielsweise lokal über `/etc/hosts`.

```bash
helm upgrade --install flarum ./helm -n forum \
  --set image.repository=registry.example.com/flarum \
  --set image.tag=1.0.0 \
  --set flarum.url=https://forum.example.com \
  --set ingress.enabled=true \
  --set ingress.className=nginx \
  --set ingress.hosts[0].host=forum.example.com
```

## Wichtige Werte

| Wert | Standard | Zweck |
|---|---|---|
| `image.repository` / `image.tag` | Platzhalter / `latest` | Projekt-OCI-Image |
| `flarum.url` | `http://flarum.local` | Öffentliche Basis-URL |
| `flarum.debug` | `false` | Flarum-Debugmodus |
| `database.driver` | `sqlite` | `sqlite`, `mysql`, `mariadb` |
| `database.existingSecret` | leer | Secret mit DB-Zugangsdaten |
| `installation.enabled` | `true` | Initialen Init-Container aktivieren |
| `installation.migrateOnStart` | `true` | Migrationen bei Podstarts ausführen |
| `persistence.storage.size` | `10Gi` | SQLite, Cache, Logs, Sessions |
| `persistence.assets.size` | `5Gi` | Generierte Assets und Uploads |
| `ingress.enabled` | `false` | Ingress aktivieren |
| `replicaCount` | `1` | SQLite erfordert genau eine Replica |

Weitere Einstellungen (Resources, Probes, Affinity, Tolerations, HPA und
zusätzliche Volumes) stehen mit Kommentaren in `values.yaml`.

## Bestehende Installation / eigene Konfiguration

Bei einer Neuinstallation werden die Admin-Daten **nicht nachträglich** durch
Änderungen des Admin-Secrets ersetzt. Das Secret wird nur für die Erstinstallation
gelesen. Für ein bereits installiertes Forum werden normalerweise dieselben PVCs
und Secrets weiterverwendet. Alternativ kann eine vollständige Konfiguration in
einer ConfigMap übergeben werden:

```yaml
flarum:
  existingConfigMap: flarum-config
  configMapKey: config.php
installation:
  enabled: false
  migrateOnStart: true
```

Bei einer eigenen `config.php` sind die Werte unter `database` und
`installation.admin` wirkungslos; Migration und Cache-Clear bleiben im
Init-Container aktiv.

## Mehrere Replicas

Nur mit externer Datenbank und gemeinsam beschreibbarem Storage sinnvoll.
Dafür muss `persistence.shared.existingClaim` auf einen ReadWriteMany-PVC
zeigen. `persistence.shared.enabled=true` nutzt diesen Claim für Storage und
Assets. SQLite und HPA werden durch Chart-Validierungen abgelehnt.

## Prüfen und testen

```bash
helm lint ./helm
helm template flarum ./helm
helm template flarum ./helm -f helm/ci/mariadb-values.yaml
helm test flarum -n forum
kubectl -n forum logs deployment/flarum
```
