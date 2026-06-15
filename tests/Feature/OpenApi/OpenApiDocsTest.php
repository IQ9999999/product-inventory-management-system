<?php

namespace Tests\Feature\OpenApi;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class OpenApiDocsTest extends TestCase
{

    private const EXPECTED_PATHS = [
        '/api/login' => ['post'],
        '/api/logout' => ['post'],
        '/api/products' => ['get', 'post'],
        '/api/products/{id}' => ['get', 'put', 'patch', 'delete'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $exitCode = Artisan::call('l5-swagger:generate');

        $this->assertSame(
            0,
            $exitCode,
            'l5-swagger:generate should exit cleanly so the OpenAPI document is available.'
        );
    }

    private function loadGeneratedDocument(): array
    {
        $config = config('l5-swagger.documentations.default');
        $docPath = $config['paths']['docs'] ?? storage_path('api-docs');
        $jsonFile = rtrim($docPath, '/').'/'.($config['paths']['docs_json'] ?? 'api-docs.json');

        $this->assertFileExists(
            $jsonFile,
            'The generated OpenAPI document should exist at the configured path.'
        );

        $doc = json_decode((string) file_get_contents($jsonFile), true);

        $this->assertIsArray($doc, 'The generated OpenAPI document should be valid JSON.');

        return $doc;
    }

    public function test_generated_document_documents_every_route(): void
    {
        $doc = $this->loadGeneratedDocument();

        $this->assertNotEmpty(
            Arr::get($doc, 'openapi'),
            'The document should declare an OpenAPI version.'
        );
        $this->assertNotEmpty(
            Arr::get($doc, 'info.title'),
            'The document should declare an info.title.'
        );

        foreach (self::EXPECTED_PATHS as $path => $methods) {
            $this->assertArrayHasKey(
                $path,
                $doc['paths'] ?? [],
                "The OpenAPI document should document the [{$path}] path."
            );

            foreach ($methods as $method) {
                $this->assertArrayHasKey(
                    $method,
                    $doc['paths'][$path],
                    "The [{$path}] path should document the [{$method}] method."
                );
            }
        }

        $this->assertArrayHasKey(
            'sanctum',
            Arr::get($doc, 'components.securitySchemes', []),
            'The document should define the sanctum security scheme.'
        );
    }

    public function test_openapi_json_endpoint_returns_valid_document(): void
    {
        $response = $this->get('/api/openapi.json');

        $response->assertOk();

        $doc = $response->json();

        $this->assertIsArray($doc, 'GET /api/openapi.json should return a JSON object.');

        $this->assertNotEmpty(
            Arr::get($doc, 'openapi'),
            'The response document should declare an OpenAPI version.'
        );
        $this->assertNotEmpty(
            Arr::get($doc, 'info.title'),
            'The response document should declare an info.title.'
        );

        foreach (self::EXPECTED_PATHS as $path => $methods) {
            $this->assertArrayHasKey(
                $path,
                $doc['paths'] ?? [],
                "GET /api/openapi.json should document the [{$path}] path."
            );

            foreach ($methods as $method) {
                $this->assertArrayHasKey(
                    $method,
                    $doc['paths'][$path],
                    "The [{$path}] path should document the [{$method}] method."
                );
            }
        }

        $this->assertArrayHasKey(
            'sanctum',
            Arr::get($doc, 'components.securitySchemes', []),
            'GET /api/openapi.json should expose the sanctum security scheme.'
        );
    }

    public function test_documentation_ui_endpoint_renders_swagger_ui(): void
    {
        $response = $this->get('/api/documentation');

        $response->assertOk();

        $response->assertSee('swagger-ui', false);
    }
}
