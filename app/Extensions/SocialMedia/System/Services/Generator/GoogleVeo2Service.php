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

class GoogleVeo2Service
{
    public static function content(string $requestId): PromiseInterface|Response
    {
        return Http::withHeaders([
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Authorization' => 'Key ' . ApiHelper::setFalAIKey(),
        ])->get('https://queue.fal.run/fal-ai/veo2/requests/' . $requestId);
    }

    public static function status(string $requestId): PromiseInterface|Response
    {
        return Http::withHeaders([
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'Authorization' => 'Key ' . ApiHelper::setFalAIKey(),
        ])->get('https://queue.fal.run/fal-ai/veo2/requests/' . $requestId . '/status');
    }

    public static function downloadAndSaveVideoFromUrl($url): ?string
    {
        // Resmin içeriğini çek
        $response = Http::get($url);

        if ($response->successful()) {
            // Dosya uzantısını tahmin et
            $extension = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg';

            // Benzersiz bir dosya adı oluştur
            $fileName = Str::uuid() . '.' . $extension;

            // Storage path (örnek: storage/app/public/images)
            $path = 'social-meida/' . $fileName;

            // Dosyayı kaydet
            Storage::disk('public')->put($path, $response->body());

            // İsteğe bağlı: URL'yi döndür (örnek: http://.../storage/images/abc.jpg)
            return '/uploads/' . $path;
        }

        return null;
    }

    public static function generate(string $prompt): PromiseInterface|Response
    {

         // quick sanity check for the API key
        $apiKey = ApiHelper::setFalAIKey();

        if (empty($apiKey)) {
            Log::error('FalAI: API key missing (ApiHelper::setFalAIKey returned empty).');
            throw new \RuntimeException('FalAI API key missing.');
        }

        try {
            $response = Http::withHeaders([
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Key ' . $apiKey,
            ])
            // optional: set a reasonable timeout and retry
            ->timeout(30)
            ->retry(1, 100) // 1 retry with 100ms delay
            ->post('https://queue.fal.run/fal-ai/veo2', [
                'prompt'       => $prompt,
                'aspect_ratio' => '9:16',
                'duration'     => '8s',
            ]);

            // Throw an exception on 4xx/5xx so we can catch and log
            $response->throw();

            // optional: log success details for debugging
            Log::info('FalAI request successful', [
                'status' => $response->status(),
                'body_preview' => substr($response->body(), 0, 1000),
            ]);

            return $response;

        } catch (RequestException $e) {
            // HTTP errors (4xx/5xx) - $e->response() available
            Log::error('FalAI HTTP error', [
                'message' => $e->getMessage(),
            ]);

            // rethrow or return a specific response -- choose what fits your app
            throw $e;
        } catch (\Throwable $e) {
            // other errors: network, DNS, PHP errors
            Log::error('FalAI unexpected error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }
}
