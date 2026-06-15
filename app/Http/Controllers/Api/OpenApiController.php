<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use L5Swagger\GeneratorFactory;
use Throwable;

class OpenApiController extends Controller
{
    public function __invoke(GeneratorFactory $generatorFactory): JsonResponse|Response
    {
        try {
            $config = config('l5-swagger.documentations.default');
            $docPath = $config['paths']['docs'] ?? storage_path('api-docs');
            $jsonFile = rtrim($docPath, '/').'/'.($config['paths']['docs_json'] ?? 'api-docs.json');

            if (! is_file($jsonFile)) {
                $generatorFactory->make('default')->generateDocs();
            }

            if (! is_file($jsonFile) || ($json = file_get_contents($jsonFile)) === false) {
                return $this->unavailable('OpenAPI document could not be retrieved.');
            }

            return response($json, Response::HTTP_OK, [
                'Content-Type' => 'application/json',
            ]);
        } catch (Throwable $e) {
            report($e);

            return $this->unavailable('OpenAPI document could not be generated.');
        }
    }

    private function unavailable(string $detail): JsonResponse
    {
        return response()->json([
            'message' => 'Documentation unavailable.',
            'detail' => $detail,
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
}
