<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class GeneratePostmanCollection extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate:postman';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a Postman collection from API routes';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $collection = $this->buildCollectionSkeleton();

        foreach ($this->collectGroups() as $name => $items) {
            $collection['item'][] = ['name' => $name, 'item' => $items];
        }

        $path = $this->writeCollection($collection);

        $this->info("Postman collection generated successfully at: $path");
        $this->info("Import this file into Postman to view your collection.");
    }

    // -------------------------------------------------------------------------
    // Collection skeleton
    // -------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function buildCollectionSkeleton(): array
    {
        return [
            'info' => [
                'name'   => config('app.name') . ' API',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'variable' => [
                ['key' => 'base_url', 'value' => url('/'), 'type' => 'string'],
            ],
            'item' => [],
        ];
    }

    // -------------------------------------------------------------------------
    // Route gathering
    // -------------------------------------------------------------------------

    /**
     * Walk all registered routes and return items keyed by group name.
     *
     * @return array<string, array<int, mixed>>
     */
    private function collectGroups(): array
    {
        $groups = [];

        foreach (Route::getRoutes() as $route) {
            if ($this->shouldSkip($route)) {
                continue;
            }

            $method = $this->resolveMethod($route);
            if ($method === null) {
                continue;
            }

            $uri       = $route->uri();
            $groupName = $this->resolveGroupName($uri);
            $item      = $this->buildItem($uri, $method);

            $groups[$groupName][] = $item;
        }

        return $groups;
    }

    /**
     * Decide whether a route should be excluded from the collection.
     */
    private function shouldSkip(mixed $route): bool
    {
        $uri        = $route->uri();
        $middleware = $route->gatherMiddleware();
        $isApi      = Str::startsWith($uri, 'api/') || in_array('api', $middleware);

        if (Str::startsWith($uri, ['sanctum', '_ignition'])) {
            return true;
        }

        if ($uri === '/') {
            return true;
        }

        // Keep the route only when it looks like an API endpoint.
        return !$isApi;
    }

    /**
     * Return the HTTP method to use, or null when the route should be skipped (e.g. HEAD-only).
     */
    private function resolveMethod(mixed $route): ?string
    {
        $method = $route->methods()[0] ?? null;

        return ($method === null || $method === 'HEAD') ? null : $method;
    }

    // -------------------------------------------------------------------------
    // Group / item builders
    // -------------------------------------------------------------------------

    /**
     * Derive the folder name from the URI segments.
     */
    private function resolveGroupName(string $uri): string
    {
        $parts = explode('/', $uri);

        if ($parts[0] === 'api' && isset($parts[1])) {
            return ucfirst($parts[1]);
        }

        return ucfirst($parts[0] ?? 'General');
    }

    /**
     * Build a single Postman request item.
     *
     * @return array<string, mixed>
     */
    private function buildItem(string $uri, string $method): array
    {
        $pathParts  = explode('/', $uri);
        $parameters = $this->extractPathParameters($uri);

        $item = [
            'name'    => $uri,
            'request' => [
                'method' => $method,
                'header' => [
                    ['key' => 'Accept', 'value' => 'application/json', 'type' => 'text'],
                ],
                'url' => [
                    'raw'      => '{{base_url}}/' . $uri,
                    'host'     => ['{{base_url}}'],
                    'path'     => $pathParts,
                    'variable' => $parameters,
                ],
            ],
        ];

        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $item['request']['body'] = $this->buildJsonBody();
        }

        return $item;
    }

    /**
     * Extract {param} and {param?} placeholders from a URI.
     *
     * @return array<int, array<string, string>>
     */
    private function extractPathParameters(string $uri): array
    {
        preg_match_all('/\{(.*?)\}/', $uri, $matches);

        return array_map(static function (string $param): array {
            $name = str_replace('?', '', $param);
            return ['key' => $name, 'value' => '{{' . $name . '}}', 'description' => "The $name"];
        }, $matches[1]);
    }

    /**
     * Build a raw-JSON body descriptor for mutating requests.
     *
     * @return array<string, mixed>
     */
    private function buildJsonBody(): array
    {
        return [
            'mode' => 'raw',
            'raw'  => json_encode([], JSON_PRETTY_PRINT),
            'options' => ['raw' => ['language' => 'json']],
        ];
    }

    // -------------------------------------------------------------------------
    // Output
    // -------------------------------------------------------------------------

    /**
     * Encode and persist the collection, returning the absolute file path.
     *
     * @param array<string, mixed> $collection
     */
    private function writeCollection(array $collection): string
    {
        $json = json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $path = base_path('postman_collection.json');
        file_put_contents($path, $json);

        return $path;
    }
}
