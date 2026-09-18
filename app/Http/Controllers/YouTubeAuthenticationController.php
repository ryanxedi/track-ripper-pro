<?php

namespace App\Http\Controllers;

use App\Services\YouTubeAuthenticationStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class YouTubeAuthenticationController extends Controller
{
    public function __invoke(Request $request, YouTubeAuthenticationStatus $status): JsonResponse
    {
        return response()->json([
            'youtube_auth' => $status->status($request->boolean('refresh')),
        ]);
    }
}
