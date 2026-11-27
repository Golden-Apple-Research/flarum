<?php

declare(strict_types=1);

namespace Local\ApiDocs\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Local\ApiDocs\Concerns\ChecksEnabled;
use Local\ApiDocs\SpecCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST /api/docs/regenerate – Spec sofort neu generieren (nur Admins).
 *
 * Antwort (JSON): paths, operations, schemas, bytes, duration_ms, generated_at.
 */
class RegenerateController implements RequestHandlerInterface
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

        RequestUtil::getActor($request)->assertCan('administrate');

        $result = $this->cache->rebuild();

        return new JsonResponse($result['stats'] + [
            'generated_at' => date(DATE_ATOM),
            'cache_file' => $this->cache->file(),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
