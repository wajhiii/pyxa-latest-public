<?php

namespace App\Services;

use App\Models\SettingTwo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ElevenlabsService
{
    public const URL = 'https://api.elevenlabs.io/v1/voices';
    public const COLLECTIONS_URL = 'https://api.elevenlabs.io/v1/collections';

    public const COLLECTION_ID = 'FbLSvEqYeUGkbU44ktBB';

    protected ?string $apiKey;

    public function __construct()
    {
        $this->apiKey = SettingTwo::query()->first()?->elevenlabs_api_key;
    }

    public function getVoices(): array|Collection
    {
        $response = Http::withHeaders([
            'xi-api-key' => $this->apiKey,
        ])->timeout(30)
            ->get(self::URL);

        if ($response->failed()) {
            return [];
        }

        $data = $response->json();

        return collect($data['voices'])->map(function ($voice) {
            return [
                'voice_id'    => $voice['voice_id'],
                'name'        => $voice['name'],
                'preview_url' => $voice['preview_url'],
                'category'    => $voice['category'],
            ];
        });
    }
    public function getCollection(): array
    {
        $url = 'https://api.elevenlabs.io/v2/voices';
        $pageSize = 100;

        $allVoices = [];
        $params = [
            'collection_id' => self::COLLECTION_ID,
            'page_size'     => $pageSize,
        ];

        do {
            $response = Http::withHeaders([
                'xi-api-key' => $this->apiKey,
                'Accept'     => 'application/json',
            ])->timeout(30)->get($url, $params);

            if ($response->failed()) {
                // Stop early and return whatever we fetched so far
                break;
            }

            $data = $response->json();

            // Append voices from this page
            foreach ($data['voices'] ?? [] as $voice) {
                $allVoices[$voice['voice_id']] = [
                    'voice_id'    => $voice['voice_id'] ?? null,
                    'name'        => $voice['name'] ?? null,
                    'preview_url' => $voice['preview_url'] ?? null,
                    'category'    => $voice['category'] ?? null,
                ];
            }

            // Check if more pages are available
            $hasMore = $data['has_more'] ?? false;
            $nextCursor = $data['next_cursor'] ?? $data['cursor'] ?? null;

            if ($hasMore && $nextCursor) {
                // Add cursor for the next request
                $params['cursor'] = $nextCursor;
            } else {
                break; // No more data
            }

        } while (true);

        // Return plain array of all unique voices
        return array_values($allVoices);
    }

    

}
