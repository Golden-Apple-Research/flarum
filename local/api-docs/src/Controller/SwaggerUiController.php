<?php

declare(strict_types=1);

namespace Local\ApiDocs\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Local\ApiDocs\Concerns\ChecksEnabled;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/docs – Swagger UI für die generierte Spec (nur Admins).
 */
class SwaggerUiController implements RequestHandlerInterface
{
    use ChecksEnabled;

    public function __construct(
        SettingsRepositoryInterface $settings,
        protected UrlGenerator $url
    ) {
        $this->settings = $settings;
    }

    public function handle(Request $request): ResponseInterface
    {
        if (! $this->docsEnabled()) {
            return new EmptyResponse(404);
        }

        RequestUtil::getActor($request)->assertCan('administrate');

        $specUrl = $this->url->to('api')->route('api-docs.openapi');

        if (! $this->swaggerEnabled()) {
            return new RedirectResponse($specUrl);
        }

        $regenUrl = $this->url->to('api')->route('api-docs.regenerate');

        $title = htmlspecialchars((string) ($this->settings->get('forum_title') ?: 'Flarum'), ENT_QUOTES);
        $spec = htmlspecialchars($specUrl, ENT_QUOTES);
        $regen = htmlspecialchars($regenUrl, ENT_QUOTES);
        $csrf = htmlspecialchars((string) ($request->getAttribute('session')?->token()), ENT_QUOTES);

        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="de">
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{$title} · API</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
        <style>
          body { margin: 0; }
          .docs-bar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
                      padding: .6rem 1.2rem; background: #1f2937; color: #fff;
                      font: .9rem/1.4 system-ui, -apple-system, "Segoe UI", sans-serif; }
          .docs-bar a, .docs-bar button { color: #93c5fd; }
          .docs-bar nav { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
          .docs-bar button { background: transparent; border: 1px solid #4b5563; border-radius: .35rem;
                             padding: .25rem .6rem; font: inherit; cursor: pointer; }
          .docs-bar button:hover:not(:disabled) { border-color: #93c5fd; background: #374151; }
          .docs-bar button:disabled { opacity: .5; cursor: progress; }
          .docs-status { color: #9ca3af; font-size: .8rem; }
          .swagger-ui .topbar { display: none; }
          .docs-hint { padding: .75rem 1.2rem; font: .85rem/1.5 system-ui, sans-serif; color: #6b7280; }
        </style>
        </head>
        <body>
        <div class="docs-bar">
          <span><strong>{$title}</strong> · OpenAPI 3.1</span>
          <nav>
            <span id="docs-status" class="docs-status"></span>
            <button id="docs-regenerate" type="button">Docs neu generieren</button>
            <a href="{$spec}" target="_blank" rel="noopener">openapi.json</a>
            <a href="/admin" >Admin</a>
          </nav>
        </div>
        <div class="docs-hint">
          „Authorize“ setzt den Header <code>Authorization</code> – als Wert z.B. <code>Token &lt;api-key&gt;; userId=1</code>.
          Schreibende Requests laufen über die aktuelle Admin-Session (CSRF-Token wird automatisch gesetzt).
        </div>
        <div id="swagger-ui"></div>
        <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js" crossorigin></script>
        <script>
          const specUrl = '{$spec}';
          const regenerateUrl = '{$regen}';
          const csrfToken = '{$csrf}';

          window.ui = SwaggerUIBundle({
            url: specUrl,
            dom_id: '#swagger-ui',
            deepLinking: true,
            persistAuthorization: true,
            withCredentials: true,
            tryItOutEnabled: true,
            requestInterceptor: (request) => {
              const method = (request.method || 'GET').toUpperCase();
              if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
                request.headers['X-CSRF-Token'] = csrfToken;
              }
              return request;
            }
          });

          const button = document.getElementById('docs-regenerate');
          const status = document.getElementById('docs-status');

          button.addEventListener('click', async () => {
            button.disabled = true;
            status.textContent = 'generiere …';

            try {
              const response = await fetch(regenerateUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfToken }
              });

              if (!response.ok) {
                throw new Error('HTTP ' + response.status);
              }

              const stats = await response.json();
              status.textContent = stats.paths + ' Pfade · ' + stats.operations + ' Operationen · '
                + stats.schemas + ' Schemas · ' + stats.duration_ms + ' ms';

              // Frische Spec nachladen und direkt in der UI ersetzen.
              const fresh = await fetch(specUrl, { credentials: 'same-origin', cache: 'no-store' });

              if (fresh.ok) {
                window.ui.specActions.updateSpec(await fresh.json());
              }
            } catch (error) {
              status.textContent = 'Fehler: ' + error.message;
            } finally {
              button.disabled = false;
            }
          });
        </script>
        </body>
        </html>
        HTML;

        return new HtmlResponse($html, 200, ['Cache-Control' => 'no-store']);
    }
}
