<?php

namespace App\Extensions\SocialMedia\System\Services\Generator;

use App\Helpers\Classes\ApiHelper;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\RequestException;

class GoogleKlingService
{
    /**
     * Fetch the generated video result once COMPLETED
     */
    public static function content(string $requestId): PromiseInterface|Response
    {
        $apiKey = ApiHelper::setFalAIKey();
        $url = "https://queue.fal.run/fal-ai/kling-video/requests/{$requestId}";

        try {
            Log::info('FalAI Kling content (GET)', ['url' => $url]);

            $response = Http::withHeaders([
                'Accept'        => 'application/json',
                'Authorization' => 'Key ' . $apiKey,
            ])->get($url);

            // fallback to POST if GET not allowed
            if ($response->status() === 405) {
                Log::warning('FalAI Kling content GET not allowed, retrying POST', ['url' => $url]);
                $response = Http::withHeaders([
                    'Accept'        => 'application/json',
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Key ' . $apiKey,
                ])->post($url, []);
            }

            $response->throw();

            Log::info('FalAI Kling content success', [
                'status' => $response->status(),
                'body_preview' => substr($response->body(), 0, 500),
            ]);

            return $response;
        } catch (\Throwable $e) {
            Log::error('FalAI Kling content fetch error', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Check job status (IN_QUEUE, IN_PROGRESS, COMPLETED, FAILED)
     */
    public static function status(string $requestId): Response
    {
        $apiKey = ApiHelper::setFalAIKey();
        $url = "https://queue.fal.run/fal-ai/kling-video/requests/{$requestId}/status";

        try {
            Log::info('FalAI Kling status request (POST)', ['url' => $url]);

            // Most Kling endpoints expect POST for status
            $resp = Http::withHeaders([
                'Accept'        => 'application/json',
                'Authorization' => 'Key ' . $apiKey,
            ])->get($url);

            // fallback if POST is not accepted
            if ($resp->status() === 405) {
                Log::warning('FalAI Kling status POST not allowed, trying GET', ['url' => $url]);
                $resp = Http::withHeaders([
                    'Accept'        => 'application/json',
                    'Authorization' => 'Key ' . $apiKey,
                ])->get($url);
            }

            $resp->throw();

            Log::info('FalAI Kling status response', [
                'status' => $resp->status(),
                'body'   => substr($resp->body(), 0, 500),
            ]);

            return $resp;
        } catch (\Throwable $e) {
            Log::error('FalAI Kling status fetch error', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    
    /**
     * Start a new Kling v2.5-turbo video generation
     */
    public static function generate(string $prompt): PromiseInterface|Response
    {
        $apiKey = ApiHelper::setFalAIKey();

        if (empty($apiKey)) {
            Log::error('FalAI: API key missing.');
            throw new \RuntimeException('FalAI API key missing.');
        }

        $url = "https://queue.fal.run/fal-ai/kling-video/v2.1/master/text-to-video";

        try {
            Log::info('FalAI Kling generate request', ['prompt' => $prompt]);

            $response = Http::withHeaders([
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
                'Authorization' => 'Key ' . $apiKey,
            ])
                ->timeout(60)
                ->retry(1, 200)
                ->post($url, [
                    'prompt'       => $prompt,
                    'aspect_ratio' => '9:16',
                    'duration'     => '5',  // shorter = faster generation
                ]);

            $response->throw();

            Log::info('FalAI Kling generate success', [
                'status' => $response->status(),
                'body_preview' => substr($response->body(), 0, 500),
            ]);

            return $response;
        } catch (RequestException $e) {
            Log::error('FalAI Kling HTTP error', ['message' => $e->getMessage()]);
            throw $e;
        } catch (\Throwable $e) {
            Log::error('FalAI Kling unexpected error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Download the final video and store it locally
     */
    public static function downloadAndSaveVideoFromUrl($url): ?string
    {
        $response = Http::get($url);

        if ($response->successful()) {
            $extension = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'mp4';
            $fileName  = Str::uuid() . '.' . $extension;
            $path      = 'social-media/' . $fileName;

            Storage::disk('public')->put($path, $response->body());

            return '/uploads/' . $path;
        }

        Log::error('FalAI Kling video download failed', [
            'url' => $url,
            'status' => $response->status(),
        ]);

        return null;
    }
}