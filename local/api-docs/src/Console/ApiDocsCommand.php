<?php

declare(strict_types=1);

namespace Local\ApiDocs\Console;

use Flarum\Console\AbstractCommand;
use Flarum\Settings\SettingsRepositoryInterface;
use Local\ApiDocs\SpecCache;
use Symfony\Component\Console\Input\InputArgument;

class ApiDocsCommand extends AbstractCommand
{
    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected SpecCache $cache
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('api-docs')
            ->setDescription('OpenAPI-/Swagger-UI-Extension konfigurieren und Spec neu generieren')
            ->addArgument(
                'action',
                InputArgument::OPTIONAL,
                'generate | status | on | off | swagger-on | swagger-off | clear | url',
                'status'
            );
    }

    protected function fire(): int
    {
        $action = (string) $this->input->getArgument('action');

        switch ($action) {
            case 'generate':
            case 'regenerate':
            case 'rebuild':
                return $this->generate();

            case 'on':
            case 'enable':
                $this->settings->set('local-api-docs.enabled', true);
                $this->info('API-Docs aktiviert.');
                break;

            case 'off':
            case 'disable':
                $this->settings->set('local-api-docs.enabled', false);
                $this->info('API-Docs deaktiviert (Endpunkte antworten mit 404).');
                break;

            case 'swagger-on':
                $this->settings->set('local-api-docs.swagger', true);
                $this->info('Swagger UI aktiviert (/api/docs zeigt die Oberfläche).');
                break;

            case 'swagger-off':
                $this->settings->set('local-api-docs.swagger', false);
                $this->info('Swagger UI deaktiviert (/api/docs leitet auf openapi.json um).');
                break;

            case 'clear':
                $this->cache->clear();
                $this->info('Spec-Cache gelöscht.');
                break;

            case 'url':
                $this->info('/api/docs                 (Swagger UI)');
                $this->info('/api/docs/openapi.json    (OpenAPI 3.1)');
                $this->info('POST /api/docs/regenerate (neu generieren)');
                break;

            case 'status':
                $this->status();
                break;

            default:
                $this->error("Unbekannte Aktion '$action'.");

                return 1;
        }

        return 0;
    }

    protected function generate(): int
    {
        $result = $this->cache->rebuild();
        $stats = $result['stats'];

        $this->info(sprintf(
            'Spec neu generiert: %d Pfade, %d Operationen, %d Schemas – %s KB in %d ms',
            $stats['paths'],
            $stats['operations'],
            $stats['schemas'],
            number_format($stats['bytes'] / 1024, 1, ',', '.'),
            $stats['duration_ms']
        ));
        $this->info('Datei: '.$this->cache->file());

        return 0;
    }

    protected function status(): void
    {
        $this->info('Aktiv:        '.($this->bool('local-api-docs.enabled', true) ? 'ja' : 'nein'));
        $this->info('Swagger UI:   '.($this->bool('local-api-docs.swagger', true) ? 'ja' : 'nein'));
        $this->info('Cache (s):    '.(string) $this->settings->get('local-api-docs.cache_ttl', 300));
        $this->info('Zugriff:      nur Admins (Berechtigung "administrate")');

        $cache = $this->cache->info();

        if (! ($cache['exists'] ?? false)) {
            $this->info('Cache-Datei:  '.$cache['file'].' (noch nicht erzeugt – "php flarum api-docs generate")');

            return;
        }

        $this->info(sprintf(
            'Cache-Datei:  %s (%d Pfade, %s KB, erzeugt %s, Alter %s)',
            $cache['file'],
            $cache['paths'] ?? 0,
            number_format(($cache['bytes'] ?? 0) / 1024, 1, ',', '.'),
            $cache['generated_at'] ?? '?',
            $this->duration((int) ($cache['age_s'] ?? 0))
        ));
    }

    protected function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.' s';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60).' min';
        }

        if ($seconds < 86400) {
            return intdiv($seconds, 3600).' h';
        }

        return intdiv($seconds, 86400).' Tagen';
    }

    protected function bool(string $key, bool $default): bool
    {
        $value = $this->settings->get($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}
