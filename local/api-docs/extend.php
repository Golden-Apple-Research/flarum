<?php

/*
 * Flarum-Extension: OpenAPI-Spec + optionale Swagger UI.
 *
 *   GET /api/docs                 – Swagger UI (nur Admins)
 *   GET /api/docs/openapi.json    – generierte OpenAPI-3.1-Spec (nur Admins)
 *   POST /api/docs/regenerate     – Spec sofort neu generieren (nur Admins)
 *
 * Hinweis: Pfade müssen in der "api"-App liegen – Flarum schickt jedes /api/*
 * in die API-Anwendung und strippt das Präfix.
 *
 * Schalter (Settings, per CLI: php flarum api-docs on|off):
 *   local-api-docs.enabled    – Endpunkte überhaupt aktiv
 *   local-api-docs.swagger    – Swagger-UI-Seite statt reinem JSON
 *   local-api-docs.cache_ttl  – Cache-Dauer der Spec in Sekunden (0 = immer neu)
 */

use Flarum\Extend;
use Local\ApiDocs\Console\ApiDocsCommand;
use Local\ApiDocs\Controller\OpenApiController;
use Local\ApiDocs\Controller\RegenerateController;
use Local\ApiDocs\Controller\SwaggerUiController;

return [
    (new Extend\Routes('api'))
        ->get('/docs', 'api-docs.swagger', SwaggerUiController::class)
        ->get('/docs/openapi.json', 'api-docs.openapi', OpenApiController::class)
        ->post('/docs/regenerate', 'api-docs.regenerate', RegenerateController::class),

    (new Extend\Settings())
        ->default('local-api-docs.enabled', true)
        ->default('local-api-docs.swagger', true)
        ->default('local-api-docs.cache_ttl', 300),

    (new Extend\Console())
        ->command(ApiDocsCommand::class),
];
