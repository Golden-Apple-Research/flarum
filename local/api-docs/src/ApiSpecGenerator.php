<?php

declare(strict_types=1);

namespace Local\ApiDocs;

use Flarum\Api\Endpoint\Concerns\HasAuthorization;
use Flarum\Foundation\Application;
use Illuminate\Contracts\Container\Container;
use ReflectionException;
use ReflectionProperty;
use Throwable;
use Tobyz\JsonApiServer\JsonApi;
use Tobyz\JsonApiServer\Schema\Field\Attribute;
use Tobyz\JsonApiServer\Schema\Field\Field;
use Tobyz\JsonApiServer\Schema\Field\ToMany;
use Tobyz\JsonApiServer\Schema\Field\ToOne;

/**
 * Baut aus der laufenden Flarum-Installation ein OpenAPI-3.1-Dokument.
 *
 * Flarum 2 liefert keine statische API-Spec aus: Endpunkte und Felder entstehen
 * zur Laufzeit aus den JSON:API-Resourcen (Flarum\Api\Resource\*) und aus allen
 * installierten Extensions. Dieses Generator liest beides aus dem Container und
 * beschreibt es als OpenAPI.
 */
class ApiSpecGenerator
{
    public function __construct(
        protected Container $container
    ) {
    }

    public function json(bool $pretty = true): string
    {
        return $this->encode($this->generate(), $pretty);
    }

    /**
     * Spec einmal bauen und als Array + JSON zurückgeben (für Cache + Statistik).
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    public function build(bool $pretty = true): array
    {
        $spec = $this->generate();

        return [$spec, $this->encode($spec, $pretty)];
    }

    /**
     * Kennzahlen zu einer Spec – für CLI-Ausgabe und den Regenerate-Endpunkt.
     *
     * @return array{paths: int, operations: int, schemas: int, bytes: int, duration_ms: int}
     */
    public static function summarize(array $spec, int $bytes = 0, float $seconds = 0.0): array
    {
        $paths = $spec['paths'] ?? [];
        $paths = $paths instanceof \stdClass ? [] : (array) $paths;

        $operations = 0;

        foreach ($paths as $methods) {
            $operations += count((array) $methods);
        }

        return [
            'paths' => count($paths),
            'operations' => $operations,
            'schemas' => count((array) ($spec['components']['schemas'] ?? [])),
            'bytes' => $bytes,
            'duration_ms' => (int) round($seconds * 1000),
        ];
    }

    protected function encode(array $spec, bool $pretty): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $json = json_encode($spec, $flags);

        if ($json === false) {
            throw new \RuntimeException('OpenAPI-Spec konnte nicht als JSON kodiert werden: '.json_last_error_msg());
        }

        return $json;
    }

    public function generate(): array
    {
        /** @var JsonApi $api */
        $api = $this->container->make('flarum.api.resource_handler');

        /** @var array<string, array{method: string, path: string}> $routes */
        $routes = $this->container->make('flarum.api.routes')->getRoutes();

        $config = $this->container->make('flarum.config');
        $baseUrl = (string) ($config->url() ?? 'http://localhost');

        $paths = [];
        $schemas = [];
        $resourcePaths = [];

        foreach ($api->resources as $resource) {
            $type = $resource->type();

            [$attributes, $relationships, $writableAttributes, $writableRelationships] = $this->fields($resource);

            $schemas[$type] = [
                'type' => 'object',
                'required' => ['type'],
                'properties' => [
                    'type' => ['enum' => [$type]],
                    'id' => ['type' => 'string'],
                    'attributes' => $attributes === [] ? ['type' => 'object'] : ['type' => 'object', 'properties' => $attributes],
                    'relationships' => $relationships === [] ? ['type' => 'object'] : ['type' => 'object', 'properties' => $relationships],
                    'links' => ['type' => 'object'],
                ],
            ];

            $schemas["{$type}Request"] = [
                'type' => 'object',
                'required' => ['data'],
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'required' => ['type'],
                        'properties' => [
                            'type' => ['enum' => [$type]],
                            'attributes' => $writableAttributes === [] ? ['type' => 'object'] : ['type' => 'object', 'properties' => $writableAttributes],
                            'relationships' => $writableRelationships === [] ? ['type' => 'object'] : ['type' => 'object', 'properties' => $writableRelationships],
                        ],
                    ],
                ],
            ];

            $collectionParams = $this->collectionParameters($resource, $type);

            foreach ($this->endpoints($resource, $type) as $endpoint) {
                $path = rtrim('/'.$type.$endpoint->path, '/') ?: '/'.$type;
                $method = strtolower($endpoint->method);
                $resourcePaths[$path] = true;

                $paths[$path][$method] = $this->operation($type, $endpoint, $path, $method, $collectionParams);
            }
        }

        // Übrige Routen der API: /, /token, /sessions, Extension-Routen ...
        foreach ($routes as $name => $route) {
            $path = rtrim($route['path'], '/') ?: '/';
            $method = strtolower($route['method']);

            if (isset($resourcePaths[$path]) || isset($paths[$path][$method])) {
                continue;
            }

            $paths[$path][$method] = [
                'tags' => ['core'],
                'operationId' => $this->operationId('route_'.$name),
                'summary' => $name,
                'description' => 'Controller-Endpunkt (keine JSON:API-Resource) – Request/Response siehe Controller-Quellcode.',
                'responses' => [
                    '2XX' => ['description' => 'Erfolg'],
                    '4XX' => ['description' => 'JSON:API Fehler'],
                ],
            ];

            if (str_contains($path, '{')) {
                preg_match_all('/\{(\w+)\}/', $path, $matches);
                $paths[$path][$method]['parameters'] = array_map(
                    fn ($param) => ['name' => $param, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                    $matches[1]
                );
            }
        }

        ksort($paths);
        ksort($schemas);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Flarum API',
                'version' => Application::VERSION,
                'description' => implode("\n", [
                    'Automatisch aus der laufenden Installation generiert.',
                    'Die API folgt JSON:API 1.1 (application/vnd.api+json).',
                    '',
                    'Authentifizierung mit API-Key:',
                    '    Authorization: Token <40-Zeichen-Key>; userId=<id>',
                    '',
                    'Resourcen: '.implode(', ', array_keys($api->resources)),
                ]),
            ],
            'servers' => [['url' => rtrim($baseUrl, '/').'/api', 'description' => 'Diese Installation']],
            'security' => [['apiKey' => []]],
            'components' => [
                'securitySchemes' => [
                    'apiKey' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'Authorization',
                        'description' => 'Wert: "Token <key>; userId=<user-id>" oder ein Session-Cookie (dann zusätzlich X-CSRF-Token bei schreibenden Requests).',
                    ],
                ],
                'schemas' => $schemas,
            ],
            'paths' => $paths === [] ? new \stdClass() : $paths,
        ];
    }

    /**
     * @return array{0: array, 1: array, 2: array, 3: array}
     */
    protected function fields(object $resource): array
    {
        $attributes = $relationships = $writableAttributes = $writableRelationships = [];

        try {
            $fields = $resource->resolveFields();
        } catch (Throwable) {
            return [[], [], [], []];
        }

        foreach ($fields as $field) {
            if (! $field instanceof Field) {
                continue;
            }

            $schema = $this->fieldSchema($field);

            if ($field instanceof Attribute) {
                $attributes[$field->name] = $schema;

                if ($this->isWritable($field)) {
                    $writableAttributes[$field->name] = $schema;
                }
            } else {
                $relationships[$field->name] = $schema;

                if ($this->isWritable($field)) {
                    $writableRelationships[$field->name] = $schema;
                }
            }
        }

        return [$attributes, $relationships, $writableAttributes, $writableRelationships];
    }

    protected function fieldSchema(Field $field): array
    {
        if ($field instanceof Attribute) {
            $schema = array_filter($field->type?->schema() ?? [], fn ($value) => $value !== null);
            $schema = $schema === []
                ? ['type' => ['string', 'number', 'integer', 'boolean', 'object', 'array']]
                : $schema;
        } elseif ($field instanceof ToMany) {
            $schema = [
                'description' => 'Beziehung (to-many)',
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'array',
                        'items' => $this->relationshipIdentifier($field->collections ?? []),
                    ],
                    'links' => ['type' => 'object'],
                ],
            ];
        } elseif ($field instanceof ToOne) {
            $schema = [
                'description' => 'Beziehung (to-one)',
                'type' => 'object',
                'properties' => [
                    'data' => $this->relationshipIdentifier($field->collections ?? [], true),
                    'links' => ['type' => 'object'],
                ],
            ];
        } else {
            $schema = ['description' => 'Feld'];
        }

        foreach ($field->getSchema() ?? [] as $key => $value) {
            if ($value !== null) {
                $schema[$key] = $value;
            }
        }

        if ($field->description !== null) {
            $schema['description'] = $field->description;
        }

        // OpenAPI 3.1 kennt kein "nullable" – das wird zu einem Typ-Array.
        $nullable = $field->nullable || ($schema['nullable'] ?? false) === true;
        unset($schema['nullable']);

        if ($nullable) {
            $type = $schema['type'] ?? null;
            $types = is_array($type) ? $type : ($type === null ? [] : [$type]);

            if (! in_array('null', $types, true)) {
                $types[] = 'null';
            }

            $schema['type'] = $types;
        }

        if (($schema['minLength'] ?? null) === 0) {
            unset($schema['minLength']);
        }

        return $schema;
    }

    protected function relationshipIdentifier(array $types, bool $nullable = false): array
    {
        $properties = [
            'type' => $types === [] ? ['type' => 'string'] : ['enum' => array_values($types)],
            'id' => ['type' => 'string'],
            'meta' => ['type' => 'object'],
        ];

        return [
            'type' => $nullable ? ['object', 'null'] : 'object',
            'properties' => $properties,
            'required' => ['type', 'id'],
        ];
    }

    protected function isWritable(Field $field): bool
    {
        try {
            $property = new ReflectionProperty($field, 'writable');
            $property->setAccessible(true);

            return $property->getValue($field) !== null;
        } catch (ReflectionException) {
            return true;
        }
    }

    /** @return array<int, array> */
    protected function collectionParameters(object $resource, string $type): array
    {
        $params = [
            ['name' => 'include', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Kommagetrennte Beziehungen, z.B. user,lastPost'],
            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string']],
            ['name' => 'page[limit]', 'in' => 'query', 'schema' => ['type' => 'integer']],
            ['name' => 'page[offset]', 'in' => 'query', 'schema' => ['type' => 'integer']],
            ['name' => "fields[$type]", 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Sparse fieldsets'],
        ];

        try {
            $sorts = array_map(fn ($sort) => $sort->name, $resource->sorts());

            if ($sorts !== []) {
                $params[1]['schema']['enum'] = array_merge($sorts, array_map(fn ($sort) => "-$sort", $sorts));
            }
        } catch (Throwable) {
            //
        }

        try {
            foreach ($resource->filters() as $filter) {
                $params[] = [
                    'name' => "filter[{$filter->name}]",
                    'in' => 'query',
                    'schema' => ['type' => 'string'],
                ];
            }
        } catch (Throwable) {
            // z.B. AbstractDatabaseResource: Filter laufen über den Model-Searcher
        }

        return $params;
    }

    /** @return array<int, object> */
    protected function endpoints(object $resource, string $type): array
    {
        try {
            return $resource->resolveEndpoints();
        } catch (Throwable) {
            return [];
        }
    }

    protected function operation(string $type, object $endpoint, string $path, string $method, array $collectionParams): array
    {
        $isIndex = $method === 'get' && ! str_contains($path, '{id}');

        $operation = [
            'tags' => [$type],
            'operationId' => $this->operationId("{$type}_{$endpoint->name}"),
            'summary' => "$type · {$endpoint->name}",
            'responses' => [
                '2XX' => [
                    'description' => 'JSON:API Response',
                    'content' => [
                        'application/vnd.api+json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'data' => $isIndex
                                        ? ['type' => 'array', 'items' => ['$ref' => "#/components/schemas/$type"]]
                                        : ['$ref' => "#/components/schemas/$type"],
                                    'meta' => ['type' => 'object'],
                                    'links' => ['type' => 'object'],
                                    'included' => ['type' => 'array', 'items' => ['type' => 'object']],
                                ],
                            ],
                        ],
                    ],
                ],
                '4XX' => [
                    'description' => 'JSON:API Fehler (400/401/403/404/422)',
                    'content' => [
                        'application/vnd.api+json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'errors' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'status' => ['type' => 'string'],
                                                'code' => ['type' => 'string'],
                                                'detail' => ['type' => 'string'],
                                                'source' => ['type' => 'object'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($access = $this->describeAccess($endpoint)) {
            $operation['description'] = $access;
        }

        if (str_contains($path, '{')) {
            preg_match_all('/\{(\w+)\}/', $path, $matches);

            $operation['parameters'] = array_map(
                fn ($param) => ['name' => $param, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                $matches[1]
            );
        } elseif ($isIndex) {
            $operation['parameters'] = $collectionParams;
        }

        if (in_array($method, ['post', 'patch', 'put'], true)) {
            $operation['requestBody'] = [
                'required' => true,
                'content' => [
                    'application/vnd.api+json' => [
                        'schema' => ['$ref' => "#/components/schemas/{$type}Request"],
                    ],
                ],
            ];
        }

        return $operation;
    }

    protected function describeAccess(object $endpoint): string
    {
        if (! isset($this->traitNames($endpoint)[HasAuthorization::class])) {
            return '';
        }

        $notes = [];

        $authenticated = $this->endpointFlag($endpoint, 'authenticated');
        $admin = $this->endpointFlag($endpoint, 'admin');
        $ability = $this->endpointFlag($endpoint, 'ability');

        if ($authenticated === true) {
            $notes[] = 'erfordert Anmeldung';
        } elseif ($authenticated instanceof \Closure) {
            $notes[] = 'Anmeldung situationsabhängig';
        }

        if ($admin === true) {
            $notes[] = 'nur Admin';
        }

        if (is_string($ability)) {
            $notes[] = "Berechtigung: $ability";
        } elseif ($ability instanceof \Closure) {
            $notes[] = 'Berechtigung situationsabhängig';
        }

        return implode(', ', $notes);
    }

    protected function endpointFlag(object $endpoint, string $name): mixed
    {
        try {
            $property = new ReflectionProperty($endpoint, $name);
            $property->setAccessible(true);

            return $property->getValue($endpoint);
        } catch (ReflectionException) {
            return null;
        }
    }

    /** @return array<string, string> */
    protected function traitNames(object $object): array
    {
        $traits = [];
        $class = $object::class;

        do {
            foreach (class_uses($class) ?: [] as $trait) {
                $traits[$trait] = $trait;

                foreach (class_uses($trait) ?: [] as $nested) {
                    $traits[$nested] = $nested;
                }
            }
        } while ($class = get_parent_class($class));

        return $traits;
    }

    protected function operationId(string $raw): string
    {
        return trim(preg_replace('/[^A-Za-z0-9]+/', '_', $raw), '_');
    }
}
