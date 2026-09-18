<?php

namespace App\Http\Controllers;

use App\Services\WorkerManager;
use App\Services\WorkerStatus;
use Illuminate\Http\JsonResponse;

final class WorkerController extends Controller
{
    public function status(WorkerStatus $worker): JsonResponse
    {
        return response()->json(['worker' => $worker->status()]);
    }

    public function start(WorkerManager $manager): JsonResponse
    {
        if (! config('tune-ripper.worker.allow_web_start')) {
            return response()->json(['message' => 'The worker is managed by the host environment.'], 403);
        }

        return response()->json($manager->start());
    }
}
