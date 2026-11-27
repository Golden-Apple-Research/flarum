<?php

declare(strict_types=1);

namespace Local\ApiDocs\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\EmptyResponse;
use Local\ApiDocs\Concerns\ChecksEnabled;
use Local\ApiDocs\SpecCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/docs/openapi.json – generierte OpenAPI-3.1-Spec (nur Admins).
 */
class OpenApiController implements RequestHandlerInterface
{
    use ChecksEnabled;

    public function __construct(
        SettingsRepositoryInterface $settings,
        protected SpecCache $cache
    ) {
        $this->settings = $settings;
    }

    public function handle(Request $request): ResponseInterface
    {
        if (! $this->docsEnabled()) {
            return new EmptyResponse(404);
        }

        // Die Spec beschreibt die komplette API – also nur für Admins.
        RequestUtil::getActor($request)->assertCan('administrate');

        $ttl = (int) $this->settings->get('local-api-docs.cache_ttl', 300);
        $refresh = (bool) ($request->getQueryParams()['refresh'] ?? false);

        $json = $this->cache->get($ttl, $refresh);

        $response = new Response();
        $response->getBody()->write($json);

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');
    }
}
