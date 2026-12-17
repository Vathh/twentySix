<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Home\HomeHubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeBriefController extends Controller
{
    public function __construct(
        private HomeHubService $homeHub,
    ) {}

    /**
     * Lekki hub pod home mobilki: powitanie + liczba zaproszeń.
     * GET /api/home/brief
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(
            $this->homeHub->briefForApp($request->user()),
        );
    }
}
