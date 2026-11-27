<?php

declare(strict_types=1);

namespace Local\ApiDocs;

use Flarum\Foundation\Paths;

/**
 * Hält die generierte Spec in storage/api-docs/openapi.json vor.
 */
class SpecCache
{
    public function __construct(
        protected Paths $paths,
        protected ApiSpecGenerator $generator
    ) {
    }

    public function file(): string
    {
        return $this->paths->storage.'/api-docs/openapi.json';
    }

    /**
     * Spec holen – aus dem Cache, wenn er nicht älter als $ttl ist.
     */
    public function get(int $ttl, bool $refresh = false): string
    {
        if (! $refresh && $this->isFresh($ttl)) {
            $cached = @file_get_contents($this->file());

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        return $this->rebuild()['json'];
    }

    /**
     * Spec sofort neu generieren, Cache-Datei überschreiben, Statistik liefern.
     *
     * @return array{json: string, spec: array<string, mixed>, stats: array<string, int>}
     */
    public function rebuild(): array
    {
        $started = microtime(true);

        [$spec, $json] = $this->generator->build();

        $stats = ApiSpecGenerator::summarize($spec, strlen($json), microtime(true) - $started);

        $this->write($json);

        return ['json' => $json, 'spec' => $spec, 'stats' => $stats];
    }

    /**
     * Zustand der Cache-Datei, ohne neu zu generieren.
     *
     * @return array{exists: bool, file: string, generated_at?: string, age_s?: int, paths?: int, operations?: int, schemas?: int, bytes?: int}
     */
    public function info(): array
    {
        $file = $this->file();

        if (! is_file($file)) {
            return ['exists' => false, 'file' => $file];
        }

        $json = (string) @file_get_contents($file);
        $spec = json_decode($json, true);

        return [
            'exists' => true,
            'file' => $file,
            'generated_at' => date(DATE_ATOM, (int) filemtime($file)),
            'age_s' => max(0, time() - (int) filemtime($file)),
        ] + (is_array($spec) ? ApiSpecGenerator::summarize($spec, strlen($json)) : []);
    }

    public function clear(): void
    {
        if (is_file($this->file())) {
            @unlink($this->file());
        }
    }

    protected function isFresh(int $ttl): bool
    {
        $file = $this->file();

        return $ttl > 0 && is_file($file) && (time() - (int) filemtime($file)) < $ttl;
    }

    protected function write(string $json): void
    {
        $directory = dirname($this->file());

        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        @file_put_contents($this->file(), $json);
    }
}
