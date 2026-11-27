{{/*
Expand the chart name.
*/}}
{{- define "flarum.name" -}}
{{- default .Chart.Name .Values.nameOverride | trunc 63 | trimSuffix "-" }}
{{- end }}

{{/*
Fully qualified, DNS-compatible resource name.
*/}}
{{- define "flarum.fullname" -}}
{{- if .Values.fullnameOverride }}
{{- .Values.fullnameOverride | trunc 63 | trimSuffix "-" }}
{{- else }}
{{- $name := default .Chart.Name .Values.nameOverride }}
{{- if contains $name .Release.Name }}
{{- .Release.Name | trunc 63 | trimSuffix "-" }}
{{- else }}
{{- printf "%s-%s" .Release.Name $name | trunc 63 | trimSuffix "-" }}
{{- end }}
{{- end }}
{{- end }}

{{- define "flarum.chart" -}}
{{- printf "%s-%s" .Chart.Name .Chart.Version | replace "+" "_" | trunc 63 | trimSuffix "-" }}
{{- end }}

{{- define "flarum.labels" -}}
helm.sh/chart: {{ include "flarum.chart" . }}
{{ include "flarum.selectorLabels" . }}
app.kubernetes.io/version: {{ .Chart.AppVersion | quote }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
{{- end }}

{{- define "flarum.selectorLabels" -}}
app.kubernetes.io/name: {{ include "flarum.name" . }}
app.kubernetes.io/instance: {{ .Release.Name }}
{{- end }}

{{- define "flarum.serviceAccountName" -}}
{{- if .Values.serviceAccount.create }}
{{- default (include "flarum.fullname" .) .Values.serviceAccount.name }}
{{- else }}
{{- default "default" .Values.serviceAccount.name }}
{{- end }}
{{- end }}

{{- define "flarum.storageClaimName" -}}
{{- default (printf "%s-storage" (include "flarum.fullname" .)) .Values.persistence.storage.existingClaim }}
{{- end }}

{{- define "flarum.assetsClaimName" -}}
{{- default (printf "%s-assets" (include "flarum.fullname" .)) .Values.persistence.assets.existingClaim }}
{{- end }}

{{- define "flarum.validate" -}}
{{- if and .Values.autoscaling.enabled (eq .Values.database.driver "sqlite") }}
{{- fail "autoscaling cannot be used with SQLite" }}
{{- end }}
{{- if and (gt (int .Values.replicaCount) 1) (eq .Values.database.driver "sqlite") }}
{{- fail "SQLite supports exactly one replica; use MySQL/MariaDB for multiple replicas" }}
{{- end }}
{{- if and .Values.persistence.enabled (gt (int .Values.replicaCount) 1) (not .Values.persistence.shared.enabled) }}
{{- fail "Multiple replicas require persistence.shared.enabled=true and a ReadWriteMany claim" }}
{{- end }}
{{- if and .Values.persistence.shared.enabled (not .Values.persistence.shared.existingClaim) }}
{{- fail "persistence.shared.existingClaim is required when shared storage is enabled" }}
{{- end }}
{{- if and (not .Values.persistence.enabled) (ne .Values.database.driver "sqlite") }}
{{- fail "persistence.enabled=false is only supported for SQLite demos (all data is ephemeral)" }}
{{- end }}
{{- if and .Values.installation.enabled .Values.flarum.existingConfigMap }}
{{- fail "installation.enabled must be false when using flarum.existingConfigMap" }}
{{- end }}
{{- if and .Values.installation.enabled .Values.installation.admin.existingSecret (ne .Values.installation.admin.password "change-me-now") }}
{{- fail "An existing admin secret overrides installation.admin.password; remove the custom password to avoid ambiguity" }}
{{- end }}
{{- if and (ne .Values.database.driver "sqlite") (not .Values.database.existingSecret) (not .Values.database.host) }}
{{- fail "database.host is required for an external database" }}
{{- end }}
{{- if and (ne .Values.database.driver "sqlite") (not .Values.database.existingSecret) (not .Values.database.password) }}
{{- fail "database.password or database.existingSecret is required for an external database" }}
{{- end }}
{{- if and .Values.database.existingSecret .Values.database.password }}
{{- fail "Set either database.password or database.existingSecret, not both" }}
{{- end }}
{{- if and .Values.database.existingSecret .Values.database.host .Values.database.secretKeys.host }}
{{- fail "database.host must be empty when database.existingSecret supplies host" }}
{{- end }}
{{- end }}
