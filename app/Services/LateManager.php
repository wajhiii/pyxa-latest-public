<?php

namespace App\Services;

use App\Models\LateProfile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Extensions\SocialMedia\System\Enums\LogStatusEnum;
use App\Extensions\SocialMedia\System\Enums\StatusEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Models\SocialMediaSharedLog;
use Illuminate\Support\Facades\DB;
use Throwable;
use Illuminate\Support\Collection;


/**
 * LateManager
 *
 * Single service that talks to GetLate API and syncs to local late_accounts table.
 *
 * Uses these env/config values:
 *  - GETLATE_API_BASE (default: https://getlate.dev/api/v1)
 *  - GETLATE_API_KEY
 *
 * Example usage:
 *   $late = app(\App\Services\LateManager::class);
 *   $invite = $late->createInvite($user, 'instagram');
 *   $late->syncAccounts($user);
 *   $late->createPost([...]);
 */
class LateManager
{
    protected string $base;
    protected ?string $key;
    protected int $timeout = 60;

    public function __construct()
    {
        $this->base = config('getlate.base', env('GETLATE_API_BASE', 'https://getlate.dev/api/v1'));
        $this->key  = config('getlate.key', env('GETLATE_API_KEY', null));
    }

    /**
     * Perform an HTTP request to GetLate.
     * Returns decoded JSON (array) or null on error.
     */
    protected function request(string $method, string $uri, array $data = []): ?array
    {
        try {
            $client = Http::withToken($this->key)
                          ->acceptJson()
                          ->timeout($this->timeout)
                          ->baseUrl($this->base);

            $response = match (strtoupper($method)) {
                'GET' => $client->get($uri, $data),
                'POST' => $client->post($uri, $data),
                'PUT' => $client->put($uri, $data),
                'PATCH' => $client->patch($uri, $data),
                'DELETE' => $client->delete($uri, $data),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };

            if ($response->failed()) {
                Log::warning('LateManager request failed', [
                    'method' => $method,
                    'uri' => $uri,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            return $response->json() ?? [];
        } catch (Throwable $e) {
            Log::error('LateManager request exception: '.$e->getMessage(), ['method' => $method, 'uri' => $uri]);
            return null;
        }
    }

    
    /**
     * Ensure the model (User) has a Late profile.
     * Creates a profile on GetLate if missing and stores it in late_profiles table.
     *
     * @param \Illuminate\Database\Eloquent\Model $model  Eloquent model (usually User)
     * @param array $payload  Extra payload to send to GetLate /profiles
     * @return string|null  late_profile_id from GetLate, or null on failure
     */
    public function ensureProfile($model, array $payload = []): ?string
    {
        // Always generate a UNIQUE profile name
        $uniqueName = ($model->email ?? 'User') 
            . ' - ' . Str::random(8);

        // Build payload defaults
        $payload = $payload + [
            'name' => $uniqueName,
            'metadata' => [
                'user_id' => $model->getKey(),
                'email'   => $model->email,
            ],
        ];

        try {
            $res = $this->request('POST', '/profiles', $payload);

            if (! is_array($res)) {
                return null;
            }

            // Normalize possible id locations
            $id = Arr::get($res, '_id') 
                ?? Arr::get($res, 'id') 
                ?? Arr::get($res, 'profile._id') 
                ?? Arr::get($res, 'profile.id');

            if (! $id) {
                Log::warning('LateManager::ensureProfile - no id returned from GetLate', ['resp' => $res, 'user' => $model->getKey()]);
                return null;
            }

            LateProfile::updateOrCreate(
                [
                    'user_id' => $model->id,
                    'late_profile_id' => $id,
                ],
                [
                    'updated_at' => now(),
                ]
            );

        
            return (string) $id;
        } catch (Throwable $e) {
            Log::error('LateManager::ensureProfile exception: '.$e->getMessage(), ['user' => $model->getKey()]);
            return null;
        }
    }

    /**
     * Create an invite by calling GET /connect/{platform}?profileId=...&redirect_url=...
     * We do not follow redirects so we can read the Location header and redirect the user.
     *
     * @param  string $platform
     * @param  string $profileId
     * @param  string|null $redirectUrl
     * @return string|null  Location URL to redirect browser to (or null on error)
     */
    public function getConnectRedirectUrl(string $platform, string $profileId, ?string $redirectUrl = null): ?string
    {
        $uri = "/connect/{$platform}";
        $query = ['profileId' => $profileId];
        if ($redirectUrl) {
            $query['redirect_url'] = $redirectUrl;
        }

        try {
            $response = Http::withToken($this->key)
                ->acceptJson()
                ->baseUrl($this->base)
                ->withOptions([
                    'allow_redirects' => false, // we only want the Location header
                    'timeout'         => 30,    // total time budget (was 10; 30 is safer)
                ])
                ->get($uri, $query);

            // network-level or server error
            if ($response->failed() && ! in_array($response->status(), [301,302])) {
                return null;
            }

            // ✅ Case 1: 301 / 302 redirect
            if (in_array($response->status(), [301,302])) {
                return $response->header('Location');
            }

            // ✅ Case 2: JSON with "authUrl" (like TikTok)
            $json = $response->json();
            if (isset($json['authUrl'])) {
                // optionally store $json['state'] in session or DB to verify later if needed
                session(['late_oauth_state' => $json['state'] ?? null]);

                return $json['authUrl'];
            }

            // ✅ Case 3: fallback fields
            return $json['url'] ?? $json['invite']['inviteUrl'] ?? null;
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('ConnectionException calling GetLate /connect: '.$e->getMessage());
            return null;
        } catch (\Throwable $e) {
            Log::error('Exception calling GetLate /connect: '.$e->getMessage());
            return null;
        }
    }
    public function fetchAccounts(): ?array
    {
        try {
            $response = $this->request('GET', '/accounts');

            if (! is_array($response)) {
                return null;
            }

            return $response['accounts'] ?? $response['data']['accounts'] ?? $response;
        } catch (\Throwable $e) {
            return null;
        }
    }
    /**
     * Disconnect (revoke) a specific Late account by account ID.
     *
     * Calls: DELETE /v1/accounts/{accountId}
     *
     * Returns true when remote disconnect is considered successful.
     * Treats 200/204/404 as success (404 => already removed).
     *
     * @param  string  $lateAccountId
     * @return bool
     */
    public function disconnectAccount(string $lateAccountId): bool
    {
        try {
            $response = Http::withToken($this->key)
                ->acceptJson()
                ->baseUrl($this->base)
                ->delete("/accounts/{$lateAccountId}");

            $status = $response->status();

            if (in_array($status, [200, 204, 404])) {
                return true;
            }
            return false;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('LateManager::disconnectAccount connection error', [
                'late_account_id' => $lateAccountId,
                'error' => $e->getMessage(),
            ]);
            return false;
        } catch (\Throwable $e) {
            Log::error('LateManager::disconnectAccount exception', [
                'late_account_id' => $lateAccountId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }


    /**
     * Create a post on GetLate and return a normalized result.
     *
     * @param array $payload
     * @return array  ['ok'=>bool,'post_id'=>string|null,'platform_post_id'=>string|null,'status_code'=>int,'raw'=>array|string|null,'error'=>string|null]
     */
    public function createPost(array $payload): ?array
    {
        $uri = '/posts';

        try {
            $response = Http::withToken($this->key)
                ->acceptJson()
                ->baseUrl($this->base)
                ->post($uri, $payload);

            return [
                'status' => $response->status(),
                'body'   => $response->json() ?? [],
                'ok'     => $response->successful() || in_array($response->status(), [200,201,202,207]),
            ];
        } catch (\Throwable $e) {
            Log::error('LateManager::createPost exception', [
                'url' => $this->base . $uri,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
    /**
     * Finalize post publishing (update DB and log)
     */
    public function finishPostNormalized(SocialMediaPost $post, array $result, bool $publish): void
    {
        $statusCode = $result['status_code'] ?? null;
        $raw = $result['raw'] ?? [];
        $isOk = $result['ok'] ?? false;

        try {
            // ✅ SUCCESS (200, 201, 202)
            if ($isOk && in_array($statusCode, [200, 201, 202])) {
                $postId = data_get($raw, 'post._id') ?? data_get($raw, '_id');
                $post->update([
                    'post_id'   => $postId,
                    'status'    => $publish ?  StatusEnum::published->value : StatusEnum::scheduled->value,
                    'posted_at' => now(),
                ]);

                SocialMediaSharedLog::create([
                    'social_media_post_id' => $post->id,
                    'response'             => $raw,
                    'status'               => LogStatusEnum::success,
                    'created_at'           => now(),
                ]);

                return;
            }

            // ⚠️ PARTIAL SUCCESS (207) — e.g. one platform failed
            if ($statusCode === 207) {
                SocialMediaSharedLog::create([
                    'social_media_post_id' => $post->id,
                    'response'             => $raw,
                    'status'               => LogStatusEnum::failed,
                    'created_at'           => now(),
                ]);


                $post->update([
                    'status' => StatusEnum::failed->value,
                ]);
                return;
            }

            // ❌ BUSINESS LOGIC ERRORS (400–499) — e.g., post limit, bad token, validation
            if ($statusCode >= 400 && $statusCode < 500) {
                $errorMessage = data_get($raw, 'error') ?? 'Unknown Late error';
                $planName = data_get($raw, 'planName');
                // update post as failed
                $post->update([
                    'status' => StatusEnum::failed->value,
                ]);

                // log failure
                SocialMediaSharedLog::create([
                    'social_media_post_id' => $post->id,
                    'response' => $raw,
                    'status' => LogStatusEnum::failed,
                    'created_at' => now(),
                ]);

                return;
            }

            // 💀 COMPLETE FAILURE (500+ or unknown)
            $post->update([
                'status' => StatusEnum::failed->value,
            ]);

            SocialMediaSharedLog::create([
                'social_media_post_id' => $post->id,
                'response'             => $raw,
                'status'               => LogStatusEnum::failed,
                'created_at'           => now(),
            ]);


        } catch (\Throwable $e) {
            // ensure post always marked failed if something breaks
            $post->update([
                'status' => StatusEnum::failed->value,
            ]);
        }
    }


    public function getPost(string $latePostId): ?array
    {
        try {
            $resp = Http::withToken($this->key)
                ->acceptJson()
                ->baseUrl($this->base)
                ->get('/posts/'.$latePostId);

            if ($resp->successful()) {
                return $resp->json();
            }

            Log::warning('LateManager::getPost failed', [
                'id' => $latePostId,
                'status' => $resp->status(),
                'body' => $resp->body(),
            ]);

            return null;
        } catch (\Throwable $e) {
            Log::error('LateManager::getPost exception', ['id' => $latePostId, 'error' => $e->getMessage()]);
            return null;
        }
    }
   
    /**
     * Fetch analytics for a Late post.
     *
     * GET /posts/{latePostId}/analytics
     *
     * @param  string $latePostId
     * @return array|string|null  array on success, 'rate_limit' on 429, null otherwise
     */
    public function fetchPostAnalytics(string $latePostId): array
    {
        $query = ['postId' => $latePostId];

        try {
            $resp = Http::withToken($this->key)
                ->acceptJson()
                ->baseUrl($this->base)
                ->get('/analytics', $query);

            if ($resp->status() === 429) {
                return [
                    'success' => false,
                    'rate_limited' => true,
                    'message' => 'Rate limit exceeded'
                ];
            }

            if (!$resp->successful()) {
                return [
                    'success' => false,
                    'message' => 'Failed to fetch analytics'
                ];
            }

            // analytics could be in `analytics`, or top-level response depending on platform
            $json = $resp->json();
            $analytics = $json['analytics'] ?? $json;

            return [
                'success' => true,
                'analytics' => $analytics,
                'message' => $json['message'] ?? null,
                'platformAnalytics' => $json['platformAnalytics'] ?? null,
                'syncStatus' => $json['syncStatus'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::error('LateManager::fetchPostAnalytics exception', ['error' => $e->getMessage()]);
            return [
                'success' => false,
                'message' => 'Exception while fetching analytics'
            ];
        }
    }
   
}