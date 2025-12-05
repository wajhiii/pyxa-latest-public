<?php

namespace App\Jobs;

use App\Extensions\SocialMedia\System\Helpers\Facebook;
use App\Extensions\SocialMedia\System\Helpers\Instagram;
use App\Extensions\SocialMedia\System\Helpers\Linkedin;
use App\Extensions\SocialMedia\System\Helpers\X;
// use App\Extensions\SocialMedia\System\Helpers\Tiktok;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use App\Extensions\SocialMedia\System\Services\Token\XRefreshAccessToken;

class RefreshAccessTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $platformId;

    /**
     * Create a new job instance.
     */
    public function __construct(int $platformId)
    {
        $this->platformId = $platformId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $platform = SocialMediaPlatform::find($this->platformId);

        if (! $platform) {
            return;
        }

        try {
            $this->refreshAccessToken($platform);
        } catch (Exception $exception) {
        
        }
    }

    private function refreshAccessToken($platform): void
    {
        try {
            $credentials = $platform->credentials ?? [];

            if (isset($credentials['refresh_token'])) {
                $accessToken = $credentials['refresh_token'] ?: '';
            } else {
                $accessToken = $credentials['access_token'] ?? '';
            }

            $platformName = $platform->platform;

            if ($platformName === 'facebook') {
                $facebook = new Facebook(accessToken: $accessToken);
                $response = $facebook->refreshAccessToken($accessToken);

                if ($response->successful()) {
                    $newAccessToken = $response->json('access_token');

                    $platform->update([
                        'credentials' => array_merge($credentials, [
                            'access_token' => $newAccessToken,
                            'access_token_expire_at' => now()->addMonths(2),
                        ]),
                        'expires_at' => now()->addMonths(2),
                    ]);
                }

                return;
            }

            if ($platformName === 'instagram') {
                $instagram = new Instagram(accessToken: $accessToken);
                $response = $instagram->refreshAccessToken($accessToken);

                if ($response->successful()) {
                    $tokenData = $response->json();

                    $platform->update([
                        'credentials' => array_merge($credentials, [
                            'access_token' => $tokenData['access_token'],
                            'access_token_expire_at' => now()->addMonths(2),
                        ]),
                        'expires_at' => now()->addMonths(2),
                    ]);
                }

                return;
            }

            if ($platformName === 'linkedin') {
                $linkedin = new Linkedin(accessToken: $accessToken);
                $response = $linkedin->refreshAccessToken($accessToken);

                if ($response->successful()) {
                    $tokenData = $response->json();

                    $credentials = array_merge($credentials, [
                        'access_token' => $tokenData['access_token'],
                        'access_token_expire_at' => now()->addSeconds($tokenData['expires_in']),

                        'refresh_token' => $tokenData['refresh_token'] ?? ($credentials['refresh_token'] ?? null),
                        'refresh_token_expire_at' => isset($tokenData['refresh_token_expires_in']) ? now()->addSeconds($tokenData['refresh_token_expires_in']) : ($credentials['refresh_token_expire_at'] ?? null),
                    ]);

                    $platform->update([
                        'credentials' => $credentials,
                        'expires_at' => now()->addSeconds($tokenData['expires_in']),
                    ]);
                }

                return;
            }

            if ($platformName === 'x') {
                $service = app(XRefreshAccessToken::class);
                $service->setPlatform($platform)->generate();
                return;
            }


            // if ($platformName === 'tiktok') {
            //     $tiktok = new Tiktok(null, $accessToken);
            //     $response = $tiktok->refreshAccessToken();

            //     if ($response->successful()) {
            //         $data = $response->json() ?? [];

            //         // Tiktok may return token data either at the root or under a 'data' key
            //         $payload = $data['data'] ?? $data;

            //         $newAccessToken = $payload['access_token'] ?? null;
            //         $newRefreshToken = $payload['refresh_token'] ?? null;
            //         $expiresIn = $payload['expires_in'] ?? null;
            //         $refreshExpiresIn = $payload['refresh_expires_in'] ?? ($payload['refresh_token_expires_in'] ?? null);

            //         $credentials = array_merge($credentials, [
            //             'access_token' => $newAccessToken ?? ($credentials['access_token'] ?? null),
            //             'access_token_expire_at' => $expiresIn ? now()->addSeconds($expiresIn) : ($credentials['access_token_expire_at'] ?? null),

            //             'refresh_token' => $newRefreshToken ?? ($credentials['refresh_token'] ?? null),
            //             'refresh_token_expire_at' => $refreshExpiresIn ? now()->addSeconds($refreshExpiresIn) : ($credentials['refresh_token_expire_at'] ?? null),
            //         ]);

            //         $platform->update([
            //             'credentials' => $credentials,
            //             'expires_at' => $expiresIn ? now()->addSeconds($expiresIn) : $platform->expires_at,
            //         ]);
            //     }

            //     return;
            // }
        } catch (Exception $exception) {
            Log::error("RefreshAccessTokenJob" . $exception->getMessage());
        }
    }
}
