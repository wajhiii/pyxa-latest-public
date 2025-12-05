<?php

return [
    'version'   => 1.0,

    'facebook'  => [
        'app_id'       => 'FACEBOOK_APP_ID', // FACEBOOK_APP_ID
        'app_secret'   => 'FACEBOOK_APP_SECRET', // FACEBOOK_APP_SECRET
        'redirect_uri' => '/social-media/oauth/callback/facebook',
        'base_url'     => 'https://www.facebook.com',
        'api_url'      => 'https://graph.facebook.com',
        'api_version'  => 'v18.0',
        'scopes'       => [
            'pages_manage_posts',
            'pages_show_list',
            'pages_read_user_content',
            'pages_read_engagement',
            'read_insights',
        ],
        'requirements' => [
            'text' => [
                'limit' => 1000,
            ],
            'images' => [
                'limit'  => 10,
                'width'  => 640,
                'height' => 640,
                'size'   => 1024, // in kb
            ],
            'videos' => [
                'limit'  => 10,
                'width'  => 640,
                'height' => 640,
                'size'   => 1024, // in kb
            ],
        ],
        'access_token_expire_at' => now()->addMonths(2),
    ],

    'instagram' => [
        'app_id'       => 'INSTAGRAM_APP_ID', // INSTAGRAM_APP_ID
        'app_secret'   => 'INSTAGRAM_APP_SECRET', // INSTAGRAM_APP_SECRET
        'base_url'     => 'https://www.facebook.com',
        'api_url'      => 'https://graph.facebook.com',
        'redirect_uri' => '/social-media/oauth/callback/instagram',
        'api_version'  => 'v18.0',
        'scopes'       => [
            'pages_manage_posts',
            'pages_show_list',
            'pages_read_user_content',
            'pages_read_engagement',
            'read_insights',
            'ads_management',
            'business_management',
            'instagram_basic',
            'instagram_content_publish',
        ],
        'requirements' => [
            'text' => [
                'limit' => 1000,
            ],
            'images' => [
                'limit'  => 10,
                'width'  => 640,
                'height' => 640,
                'size'   => 1024, // in kb
            ],
            'videos' => [
                'limit'  => 10,
                'width'  => 640,
                'height' => 640,
                'size'   => 1024, // in kb
            ],
        ],
    ],

    'linkedin' => [
        'app_id'       => 'LINKEDIN_APP_ID', // LINKEDIN_APP_ID
        'app_secret'   => 'LINKEDIN_APP_SECRET', // LINKEDIN_APP_SECRET
        'base_url'     => 'https://linkedin.com',
        'api_url'      => 'https://api.linkedin.com',
        'redirect_uri' => '/social-media/oauth/callback/linkedin',
        'scopes'       => ['openid profile email w_member_social'],
        // 'api_version' => 'v2',
        'header_version'          => '202408',
        'restli_protocol_version' => '2.0.0',
        'options'                 => [
            'visibility'       => 'PUBLIC',
            'feedDistribution' => 'MAIN_FEED',
        ],
        'requirements' => [
            'text' => [
                'limit' => 1300,
            ],
        ],
    ],

    'x' => [
        'app_id'              => 'X_CLIENT_ID',
        'client_secret'       => 'X_CLIENT_SECRET',
        'consumer_api_key'    => 'X_API_KEY',
        'consumer_api_secret' => 'X_API_KEY_SECRET',
        'access_token'        => 'X_ACCESS_TOKEN',
        'access_token_secret' => 'X_ACCESS_TOKEN_SECRET',

        'base_url'     => 'https://x.com',
        'api_url'      => 'https://api.x.com',
        'redirect_uri' => '/social-media/oauth/callback/x',
        'api_version'  => '2',

        'options'      => [],
        'requirements' => [
            'text' => [
                'limit' => 280,
            ],
        ],
    ],
    'tiktok' => [
        'app_id'       => env('TIKTOK_APP_ID'),
        'app_key'      => env('TIKTOK_APP_KEY'),
        'app_secret'   => env('TIKTOK_APP_SECRET'),
        'redirect_uri' => env('APP_URL') . 'social-media/oauth/callback/tiktok',

        'base_url'    => 'https://tiktok.com',
        'api_url'     => 'https://open.tiktokapis.com',
        'api_version' => 'v2',

        'scope' => [
            'user.info.basic',
            'user.info.profile',
            'user.info.stats',
            'video.list',
            'video.publish',
            'video.upload',
        ],

        'options' => [
            'privacy_level'            => 'SELF_ONLY',
            'disable_comment'          => false,
            'disable_duet'             => false,
            'disable_stitch'           => false,
            'video_cover_timestamp_ms' => 1000,
            'auto_add_music'           => true,
        ],
        'requirements' => [
            'text' => [
                'limit' => 1000, // official TikTok caption limit
            ],
        ],
    ],
      // NEW: YouTube
    'youtube' => [
        'client_id'     => env('YOUTUBE_CLIENT_ID', 'YOUTUBE_CLIENT_ID'),
        'client_secret' => env('YOUTUBE_CLIENT_SECRET', 'YOUTUBE_CLIENT_SECRET'),
        'redirect_uri'  => '/social-media/oauth/callback/youtube',

        'base_url'     => 'https://youtube.com',
        'api_url'      => 'https://www.googleapis.com',
        'api_version'  => 'v3',

        // Minimal scopes for upload + read
        'scopes' => [
            'openid',
            'email',
            'profile',
            'https://www.googleapis.com/auth/youtube.upload',
            'https://www.googleapis.com/auth/youtube.readonly',
        ],

        // Optional posting options; adjust if you expose them in UI
        'options' => [
            // 'privacyStatus' => 'public', // public | unlisted | private
            // 'isShorts'      => false,    // if you want to hint Shorts flow
        ],

        'requirements' => [
            'text' => [
                // YouTube description limit
                'limit' => 5000,
            ],
            'thumbnails' => [
                // Recommended minimum for HD thumbnail
                'width'  => 1280,
                'height' => 720,
            ],
            'videos' => [
                'limit' => 1,
                // NOTE: YouTube allows very large files (up to 12 hours / 256 GB).
                // This is a soft, app-side cap (in KB) to guard uploads if you want:
                // ~2 GB default cap here (adjust to your infra limits).
                'size'  => 2 * 1024 * 1024, // 2,097,152 KB ≈ 2 GB
            ],
        ],
    ],
        // NEW: Pinterest
    'pinterest' => [
        'client_id'     => env('PINTEREST_CLIENT_ID', 'PINTEREST_CLIENT_ID'),
        'client_secret' => env('PINTEREST_CLIENT_SECRET', 'PINTEREST_CLIENT_SECRET'),
        'redirect_uri'  => '/social-media/oauth/callback/pinterest',

        'base_url'    => 'https://www.pinterest.com',
        'api_url'     => 'https://api.pinterest.com',
        'api_version' => 'v5', // Pinterest Marketing API v5

        // Typical Pinterest scopes
        'scopes' => [
            'boards:read',
            'boards:write',
            'pins:read',
            'pins:write',
            // add 'user_accounts:read' if you need it
        ],

        'options' => [
            // add any default pin options you want to surface in UI
        ],

        'requirements' => [
            // Pinterest supports both images and video pins
            'text' => [
                // pin title/description soft limit (Pinterest truncates in UI)
                'limit' => 500,
            ],
            'images' => [
                'limit'  => 5,
                // Pinterest prefers 2:3; these are soft recommendations
                'width'  => 1000,
                'height' => 1500,
                // soft cap ~10 MB
                'size'   => 10 * 1024, // KB
            ],
            'videos' => [
                'limit'  => 1,
                // soft cap ~200 MB (tune as needed)
                'size'   => 200 * 1024, // KB
            ],
        ],
    ],
    // NEW: Threads
    'threads' => [
        'client_id'     => env('THREADS_CLIENT_ID', 'THREADS_CLIENT_ID'),
        'client_secret' => env('THREADS_CLIENT_SECRET', 'THREADS_CLIENT_SECRET'),
        'redirect_uri'  => '/social-media/oauth/callback/threads',

        'base_url'    => 'https://www.threads.net',
        'api_url'     => 'https://graph.threads.net',
        'api_version' => 'v1',

        // Threads APIs are currently limited (mostly text + images)
        'scopes' => [
            'openid',
            'profile',
            'email',
        ],

        'options' => [],

        'requirements' => [
            'text' => [
                'limit' => 500, // Threads text soft limit
            ],
            'images' => [
                'limit'  => 10,
                'width'  => 1080,
                'height' => 1080,
                'size'   => 10 * 1024, // 10 MB
            ],
            // Only include if your provider supports video
            'videos' => [
                'limit' => 1,
                'size'  => 200 * 1024, // 200 MB
            ],
        ],
    ],

    // NEW: Reddit
    'reddit' => [
        'client_id'     => env('REDDIT_CLIENT_ID', 'REDDIT_CLIENT_ID'),
        'client_secret' => env('REDDIT_CLIENT_SECRET', 'REDDIT_CLIENT_SECRET'),
        'redirect_uri'  => '/social-media/oauth/callback/reddit',

        'base_url'    => 'https://www.reddit.com',
        'api_url'     => 'https://oauth.reddit.com',
        'api_version' => 'v1',

        // Needed for posting content
        'scopes' => [
            'identity',
            'read',
            'submit',
            'edit',
            'history',
        ],

        'options' => [],

        'requirements' => [
            'text' => [
                'limit' => 10000, // Reddit supports long text
            ],
            'images' => [
                'limit'  => 20,
                'width'  => 1024,
                'height' => 1024,
                'size'   => 20 * 1024, // 20 MB
            ],
            'videos' => [
                'limit' => 1,
                'size'  => 400 * 1024, // 400 MB
            ],
        ],
    ],

    // NEW: Bluesky
    'bluesky' => [
        'client_id'     => env('BLUESKY_CLIENT_ID', 'BLUESKY_CLIENT_ID'),
        'client_secret' => env('BLUESKY_CLIENT_SECRET', 'BLUESKY_CLIENT_SECRET'),
        'redirect_uri'  => '/social-media/oauth/callback/bluesky',

        'base_url'    => 'https://bsky.app',
        'api_url'     => 'https://bsky.social',
        'api_version' => 'v1',

        // Bluesky supports session-based auth; using OAuth-like keys in config
        'scopes' => [
            'openid',
            'profile',
        ],

        'options' => [],

        'requirements' => [
            'text' => [
                'limit' => 300, // Typical Bluesky text size
            ],
            'images' => [
                'limit'  => 4,
                'width'  => 1024,
                'height' => 1024,
                'size'   => 5 * 1024, // 5 MB
            ],
            // Optional — depends on provider support
            'videos' => [
                'limit' => 1,
                'size'  => 200 * 1024, // 200 MB
            ],
        ],
],
];
