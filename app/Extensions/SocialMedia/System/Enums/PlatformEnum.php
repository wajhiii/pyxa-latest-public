<?php

namespace App\Extensions\SocialMedia\System\Enums;

use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use Illuminate\Support\Facades\Auth;

enum PlatformEnum: string
{
    case facebook = 'facebook';

    case x = 'x';

    case instagram = 'instagram';

    case linkedin = 'linkedin';

    case tiktok = 'tiktok';
    
    case youtube   = 'youtube'; // NEW ✅
    case pinterest = 'pinterest';
      case threads   = 'threads';
    case reddit    = 'reddit';
    case bluesky   = 'bluesky';

    public function contentCharacterLength(): int
    {
        return match ($this) {
            self::facebook  => 63206,
            self::instagram => 2200,
            self::x         => 280,
            self::linkedin  => 2900,
            self::tiktok    => 2900,
            self::youtube   => 5000, // YouTube description limit
            self::pinterest => 500,    // pin title/desc are shorter; set what fits your UI
                self::threads   => 500,  // conservative default
            self::reddit    => 10000,
            self::bluesky   => 300,
        };
    }

    public static function toArray(): array
    {
        return [
            self::facebook->value,
            self::instagram->value,
            self::x->value,
            self::linkedin->value,
            self::tiktok->value,
            self::youtube->value, // NEW
            self::pinterest->value,
            self::threads->value,
            self::reddit->value,
            self::bluesky->value,
        ];
    }

    public static function all(): array
    {
        return [
            self::facebook,
            self::instagram,
            self::x,
            self::linkedin,
            self::tiktok,
            self::youtube, // NEW
            self::pinterest,
            self::threads,
            self::reddit,
            self::bluesky,

        ];
    }

    public function platform()
    {
        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->whereIn('platform', array_values(self::all()))
            ->orderByDesc('expires_at')
            ->get();

        return match ($this) {
            self::facebook  => $platforms->where('platform', self::facebook->value)->first(),
            self::instagram => $platforms->where('platform', self::instagram->value)->first(),
            self::x         => $platforms->where('platform', self::x->value)->first(),
            self::linkedin  => $platforms->where('platform', self::linkedin->value)->first(),
            self::tiktok    => $platforms->where('platform', self::tiktok->value)->first(),
            self::youtube   => $platforms->where('platform', self::youtube->value)->first(), // NEW
            self::pinterest   => $platforms->where('platform', self::pinterest->value)->first(), // NEW
            self::threads   => $platforms->where('platform', self::threads->value)->first(),
            self::reddit    => $platforms->where('platform', self::reddit->value)->first(),
            self::bluesky   => $platforms->where('platform', self::bluesky->value)->first(),
        };
    }

    public function credentials(): array
    {
        return match ($this) {
            self::facebook => [
                'facebook_app_id'         => setting('FACEBOOK_APP_ID'),
                'facebook_app_secret'     => setting('FACEBOOK_APP_SECRET'),
                //                'facebook_webhook_secret' => setting('FACEBOOK_WEBHOOK_SECRET', 'default-password'),
            ],
            self::instagram => [
                'instagram_app_id'         => setting('INSTAGRAM_APP_ID'),
                'instagram_app_secret'     => setting('INSTAGRAM_APP_SECRET'),
                'instagram_webhook_secret' => setting('INSTAGRAM_WEBHOOK_SECRET', 'default-password'),
            ],
            self::x => [
                //                'x_app_id'              => setting('X_APP_ID'),
                'x_api_key'             => setting('X_API_KEY'),
                'x_api_secret'          => setting('X_API_SECRET'),
                'x_access_token'        => setting('X_ACCESS_TOKEN'),
                'x_access_token_secret' => setting('X_ACCESS_TOKEN_SECRET'),
                'x_client_id'           => setting('X_CLIENT_ID'),
                'x_client_secret'       => setting('X_CLIENT_SECRET'),
            ],
            self::linkedin => [
                'linkedin_app_id'     => setting('LINKEDIN_APP_ID'),
                'linkedin_app_secret' => setting('LINKEDIN_APP_SECRET'),
            ],
            self::tiktok => [
                'tiktok_app_id'       => setting('TIKTOK_APP_ID'),
                'tiktok_app_key'      => setting('TIKTOK_APP_KEY'),
                'tiktok_app_secret'   => setting('TIKTOK_APP_SECRET'),
            ],
        };
    }
}
