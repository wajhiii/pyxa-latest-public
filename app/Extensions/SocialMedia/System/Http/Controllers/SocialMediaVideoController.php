<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Extensions\SocialMedia\System\Services\Generator\GoogleKlingService;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SocialMediaVideoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['prompt' => 'required']);

        $driver = Entity::driver(EntityEnum::KLING)->inputVideoCount(1)->calculateCredit();

        try {
            $driver->redirectIfNoCreditBalance();
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        $driver->decreaseCredit();

        $generate = GoogleKlingService::generate($request->get('prompt'));

        if ($generate->json('status') === 'IN_QUEUE' && $generate->json('request_id')) {

            session(['video_id_' . Auth::id() => $generate->json('request_id')]);
            session()->save();
        }

        return response()->json([
            'status'  => 'success',
            'message' => trans('Video is generating...'),
        ]);
    }

    public function status(): JsonResponse
    {
        $id = session('video_id_' . Auth::id());
        $status = GoogleKlingService::status($id);

        try {
            $statusJson = $status->json('status');

            if ($statusJson === 'COMPLETED') {
                return response()->json([
                    'id' =>  $id,
                    'status'     => 'COMPLETED',
                ]);
            }

            if ($statusJson === 'IN_PROGRESS' || $statusJson === 'IN_QUEUE') {
                return response()->json([
                    'status'  => 'IN_PROGRESS',
                    'id' => $id,
                    'message' => trans('Video is processing..'),
                ]);
            }

        } catch (Exception $e) {
            return response()->json([
                'message'  => trans('Video is not completed.'),
                'status'   => 'error',
            ], 422);
        }

        return response()->json([
            'message'  => trans('Video is not completed.'),
            'status'   => 'ERROR',
        ], 422);
    }
    public function content($id): JsonResponse
    {
        try {
            $content = GoogleKlingService::content($id);

            $contentData = $content->json();

            $video = $contentData['result']['video']['url']
                ?? $contentData['video_url']
                ?? $contentData['video']['url']
                ?? null;

            if ($video) {
                $videoPath = GoogleKlingService::downloadAndSaveVideoFromUrl($video);

                return response()->json([
                    'status'     => 'COMPLETED',
                    'video_path' => $videoPath,
                ]);
            }

            return response()->json([
                'message'  => trans('Video is not completed.'),
                'status'   => 'error',
            ], 422);

        } catch (Exception $e) {
            return response()->json([
                'message'  => trans('Video is not completed.'),
                'status'   => 'error',
            ], 422);
        }

    }
    
}
