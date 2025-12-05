<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Extensions\Midjourney\System\Services\PiAPIService;
use App\Http\Controllers\Controller;
use App\Models\UserOpenai;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Helpers\Classes\ApiHelper;

class ImageStatusController extends Controller
{
    /**
     * GET /dashboard/user/social-media/image/get-status
     */
    public function getStatus(Request $request)
    {
        $requestId = $request->get('request_id');

        if (! $requestId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Missing request_id',
            ], 400);
        }

        // Find queued items for this request that were created for PI flow
        $data = UserOpenai::query()
            ->whereIn('status', ['IN_QUEUE','COMPLETED'])
            ->where('response', 'PI')
            ->where('request_id', $requestId)
            ->get();

        if ($data->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No queued images found for this request ID',
                'id' => $requestId
            ], 404);
        }

        // Attempt to update images for any queued PI items for this request
        $this->updateImagesByRequestId($requestId);

        // After update attempt, return the first item that’s completed
        $item = UserOpenai::query()
            ->whereIn('id', $data->pluck('id')->toArray())
            ->where('request_id', $requestId)
            ->where('status', '<>', 'IN_QUEUE')
            ->first();

        if ($item) {
            $item->setAttribute('nameOfImage', Str::replace('/uploads/', ' ', $item->output));
            $item->setAttribute('imgId', 'img-' . $item->response . '-' . $item->id);
            $item->setAttribute('payloadId', 'img-' . $item->response . '-' . $item->id . '-payload');
            $item->setAttribute('img', ThumbImage($item->output));

            return response()->json([
                'status' => 'success',
                'data'   => $item,
            ]);
        }

        return response()->json([
            'status' => 'processing',
            'message' => 'Image still generating. Please check again shortly.',
        ], 202);
    }

    /**
     * Update queued PI images for a specific request_id.
     */
    protected function updateImagesByRequestId(string $requestId): void
    {
        UserOpenai::query()
            ->where('status', 'IN_QUEUE')
            ->where('response', 'PI')
            ->where('request_id', $requestId)
            ->get()
            ->each(function ($item) {
                $outputs = PiAPIService::check($item->request_id);

                if (empty($outputs)) {
                    return;
                }

                $first = true;
                foreach ($outputs as $output) {
                    $imagePath = PiAPIService::downloadImageToStorage($output);

                    if ($first) {
                        $item->update([
                            'output' => $imagePath,
                            'status' => 'COMPLETED',
                        ]);
                        $first = false;
                    } else {
                        $newItem = $item->replicate();
                        $newItem->output = $imagePath;
                        $newItem->status = 'COMPLETED';
                        $newItem->save();
                    }
                }
            });
    }
}