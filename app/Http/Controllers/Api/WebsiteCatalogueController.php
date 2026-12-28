<?php

namespace App\Http\Controllers\Api;

use App\Application\Catalogue\Queries\WebsiteCatalogue;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class WebsiteCatalogueController extends Controller
{
    public function __invoke(WebsiteCatalogue $catalogue): JsonResponse
    {
        return response()->json($catalogue());
    }
}
