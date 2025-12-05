<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Http\Requests\SocialMediaPostStoreRequest;
use App\Extensions\SocialMedia\System\Http\Requests\SocialMediaPostUpdateRequest;
use App\Extensions\SocialMedia\System\Models\SocialMediaCampaign;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Services\Publisher\Contracts\BasePublisherService;
use App\Extensions\SocialMedia\System\Services\Publisher\PublisherDriver;
use App\Extensions\SocialMedia\System\Services\SocialMediaShareService;
use App\Helpers\Classes\Helper;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Exception;
use App\Services\LateManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
class SocialMediaPostController extends Controller
{
    public function __construct(
        public SocialMediaShareService $service
    ) {}

    public function getUserTimezone(Request $request): string
    {
        // Get the client IP (Laravel handles X-Forwarded-For if proxies are trusted)
        $ip = $request->ip();

        // Override for localhost (optional)
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return 'UTC';
        }

        try {
            // Fetch IP info (ipinfo is fast and free for basic usage)
            $response = @file_get_contents("http://ipinfo.io/{$ip}/json");

            if ($response) {
                $data = json_decode($response, true);
                if (!empty($data['timezone'])) {
                    return $data['timezone'];
                }
            }
        } catch (\Throwable $e) {
            return config('app.timezone', 'UTC');
        }

        // Fallback timezone
        return config('app.timezone', 'UTC');
    }
    public function index(Request $request)
    {
        $listOnly = $request->listOnly;
        $filter = $request->filter ?? 'all';
        $sort = $request->sort ?? 'created_at';
        $sortAscDesc = $request->sortAscDesc ?? 'desc';
        $platforms = PlatformEnum::all();

        if ($sort === 'platform') {
            $sort = 'social_media_platform_id';
        }
        $userTz = $this->getUserTimezone($request);

        $posts = SocialMediaPost::query()
            ->where('user_id', Auth::id())
            ->orderBy($sort, $sortAscDesc)
            ->paginate(10);

        $posts->getCollection()->transform(function ($post) use ($userTz) {
            if ($post->scheduled_at) {
                $post->scheduled_at = Carbon::parse($post->scheduled_at, 'UTC')
                    ->setTimezone($userTz)
                    ->format('Y-m-d H:i:s');
            }
            return $post;
        });

        if ($listOnly) {
            return view('social-media::post.index', compact('posts', 'platforms'))->render();
        }

        return view('social-media::post.index', compact('posts', 'platforms'));
    }

    public function show(Request $request, string $id)
    {
        $filter = $request->filter ?? 'all';
        $sort = $request->sort ?? 'created_at';
        $sortAscDesc = $request->sortAscDesc ?? 'desc';

        $post = SocialMediaPost::find($id);
        $userTz = $this->getUserTimezone($request);

        if ($post && $post->scheduled_at) {
            $post->scheduled_at = Carbon::parse($post->scheduled_at, 'UTC')
                ->setTimezone($userTz) 
                ->format('Y-m-d H:i:s');
        }
        $prev_post_id = SocialMediaPost::where('id', '<', $id)
            ->orderBy('id', 'asc')
            ->max('id');
        $next_post_id = SocialMediaPost::where('id', '>', $id)
            ->orderBy('id', 'desc')
            ->min('id');

        return view('social-media::post.show', compact('post', 'prev_post_id', 'next_post_id'))->render();
    }

    public function create(Request $request)
    {
        $this->service->setRequest($request);

        $currentPlatform = $this->service->setRequest($request)->selectedPlatform();

        $userPlatforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->connected()
            ->get();

        $platform = $request->platform;
        $limit = config('social-media.' . $platform . '.requirements.text.limit', null);

        return view('social-media::post.create', [
            'companies'       => Company::query()->where('user_id', Auth::id())->get(),
            'campaigns'       => SocialMediaCampaign::query()->where('user_id', Auth::id())->get(),
            'platforms'       => PlatformEnum::all(),
            'currentPlatform' => $currentPlatform,
            'userPlatforms'   => $userPlatforms,
            'limit' => $limit
        ]);
    }

    public function edit(Request $request,SocialMediaPost $post)
    {
        if ($post && $post->scheduled_at) {
            $userTz = $this->getUserTimezone($request);

            $post->scheduled_at = Carbon::parse($post->scheduled_at, 'UTC')
                ->setTimezone($userTz) // Asia/Karachi
                ->format('Y-m-d H:i:s');
        }

        $userPlatforms = SocialMediaPlatform::query()
            ->where('platform', $post->social_media_platform)
            ->where('user_id', Auth::id())
            ->connected()
            ->get();

        $platformDetail = SocialMediaPlatform::query()
        ->where('id', $post->social_media_platform_id)
        ->where('user_id', Auth::id())
        ->first();

        $platform = $post->social_media_platform->value;
        $limit = config('social-media.' . $platform . '.requirements.text.limit', null);

        return view('social-media::post.edit', [
            'companies'       => Company::query()->where('user_id', Auth::id())->get(),
            'campaigns'       => SocialMediaCampaign::query()->where('user_id', Auth::id())->get(),
            'platforms'       => PlatformEnum::all(),
            'currentPlatform' => $post->social_media_platform,
            'editingPost'     => $post,
            'userPlatforms'   => $userPlatforms,
            'platformDetail' => $platformDetail,
            'limit' => $limit
        ]);
    }

    public function duplicate(Request $request, SocialMediaPost $post)
    {
        $request->validate([
            'platform_id' => 'required|exists:ext_social_media_platforms,id',
        ]);

        $replicate = $post->replicate();

        $replicate->status = 'draft';

        $replicate->social_media_platform_id = $request->platform_id;

        $replicate->save();

        return response()->json([
            'redirect' => route('dashboard.user.social-media.post.edit', $replicate->id),
            'status'   => 'success',
            'message'  => 'Post duplicated successfully',
        ]);
    }


   
    public function store(SocialMediaPostStoreRequest $request): JsonResponse
    {
        try {
            if (Helper::appIsDemo()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This feature is disabled in demo mode.'
                ]);
            }

            $validated = $request->validated();

            // Normalize scheduled time to UTC for DB
            if (!empty($validated['scheduled_at'])) {
                $userTz = $this->getUserTimezone($request);
                $validated['scheduled_at'] = Carbon::parse(
                    $request->boolean('post_now') ? now() : $validated['scheduled_at'],
                    $userTz
                )->setTimezone('UTC')->format('Y-m-d H:i:s');
            }

            // Create post record(s) in DB
            $posts = $this->service->storeBulk($validated);

            $late = app(LateManager::class);

            // Fetch all selected platforms
            $selectedPlatforms = SocialMediaPlatform::whereIn('id', $validated['selectedUserPlatforms'])
                ->where('user_id', Auth::id())
                ->get();

            if ($selectedPlatforms->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No connected platform selected.'
                ]);
            }

            // --- Prepare media
            $mediaUrl = null;
            $mediaType = null;

            if ($request->hasFile('image')) {
                $file = $request->file('image');
                $path = 'temp/late-media/' . Str::random(12) . '/' . $file->getClientOriginalName();
                Storage::disk(config('filesystems.default'))->put($path, file_get_contents($file->getRealPath()));
                $mediaUrl  = Storage::disk(config('filesystems.default'))->url($path);
                $mediaType = 'image';
            } elseif ($request->hasFile('video')) {
                $file = $request->file('video');
                $path = 'temp/late-media/' . Str::random(12) . '/' . $file->getClientOriginalName();
                Storage::disk(config('filesystems.default'))->put($path, file_get_contents($file->getRealPath()));
                $mediaUrl  = Storage::disk(config('filesystems.default'))->url($path);
                $mediaType = 'video';
            } elseif (!empty($validated['image'])) {
                $mediaUrl  = $validated['image'];
                $mediaType = 'image';
            } elseif (!empty($validated['video'])) {
                $mediaUrl  = $validated['video'];
                $mediaType = 'video';
            }

            // Make URL absolute if it starts with /
            if (!empty($mediaUrl) && Str::startsWith($mediaUrl, '/')) {
                $base = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');
                $mediaUrl = $base . $mediaUrl;
            }

            // --- Build platforms array (multiple accountIds for same platform)
            $platformsArray = [];
            $hasTikTok = false;

            foreach ($selectedPlatforms as $platform) {
                $lateAccountId = data_get($platform->credentials, 'late_account_id');
                if (!$lateAccountId) continue;

                $platformName = $platform->platform === 'x' ? 'twitter' : $platform->platform;

                $entry = [
                    'accountId' => $lateAccountId,
                    'platform'  => $platformName,
                ];

                if ($platform->platform === 'tiktok') {
                    $hasTikTok = true;
                    $entry['options'] = [
                        'duetEnabled'   => false,
                        'stitchEnabled' => false,
                    ];
                    $entry['tiktok'] = [
                        'duetEnabled'   => false,
                        'stitchEnabled' => false,
                    ];
                }

                $platformsArray[] = $entry;
            }

            if (empty($platformsArray)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No valid connected platforms found.'
                ]);
            }

            // TikTok validation (requires video)
            if ($hasTikTok && $mediaType !== 'video') {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'TikTok requires a video. Please upload a video instead of an image.',
                ]);
            }

            // --- Build single payload for all accounts
            $payload = [
                'content'   => $validated['content'],
                'platforms' => $platformsArray,
            ];

            // Add schedule or publishNow
            if (!empty($validated['scheduled_at'])) {
                $userTimezone = $this->getUserTimezone($request) ?: 'UTC';
                $localDt = Carbon::parse($validated['scheduled_at'], 'UTC')
                    ->setTimezone($userTimezone)
                    ->format('Y-m-d\TH:i:s');
                $payload['scheduledFor'] = $localDt;
                $payload['timezone'] = $userTimezone;
            }

            if ($request->boolean('post_now')) {
                $payload['publishNow'] = true;
            }

            // Add media
            if (!empty($mediaUrl)) {
                $payload['mediaItems'] = [[
                    'type' => $mediaType ?? 'image',
                    'url'  => $mediaUrl,
                    // 'url'  => 'https://storage.pyxa.ai/image_690899f193342.png',
                ]];
            }

            // Add TikTok flags if present
            if ($hasTikTok) {
                $payload['duetEnabled']   = false;
                $payload['stitchEnabled'] = false;
                $payload['platformOptions'] = [
                    'tiktok' => [
                        'duetEnabled'   => false,
                        'stitchEnabled' => false,
                    ],
                ];
            }

            $response = $late->createPost($payload);

            if (!is_array($response)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Post failed',
                ]);
            }
            $statusCode = $response['status'] ?? 0;
            $rawBody    = $response['body'] ?? [];

            foreach ($posts as $post) {
                $late->finishPostNormalized($post, [
                'status_code' => $statusCode,
                'raw'         => $rawBody,
                'ok'          => $response['ok'] ?? in_array($statusCode, [200,201,202,207]),
                ], ($request->boolean('post_now') ? true : false));
            }
            return response()->json([
                'status'  => 'success',
                'message' => trans('Post created successfully.'),
                'payload' => $payload, // optional debug preview
            ]);
        } catch (\Throwable $e) {
            Log::error('SocialMediaPostController@store exception', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }
    public function update(SocialMediaPostUpdateRequest $request, SocialMediaPost $post): JsonResponse
    {
        try {
            if (Helper::appIsDemo()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => trans('This feature is disabled in demo mode.'),
                ]);
            }

            $validated = $request->validated();

            // Normalize scheduled time to UTC for DB
            if (!empty($validated['scheduled_at'])) {
                $userTz = $this->getUserTimezone($request);
                $validated['scheduled_at'] = Carbon::parse(
                    $request->boolean('post_now') ? now() : $validated['scheduled_at'],
                    $userTz
                )->setTimezone('UTC')->format('Y-m-d H:i:s');
            }

            // Update the post locally
            $this->service->update($post, $validated);

            // If "Post Now" => publish immediately via Late
                $late = app(LateManager::class);

                $platform = $post->platform;
                if (!$platform) {
                    return response()->json(['status' => 'error', 'message' => 'No connected platform on this post.']);
                }

                $lateAccountId = data_get($platform->credentials, 'late_account_id');
                $contentText   = $validated['content'] ?? $post->content;

                // ---- media
                $mediaUrl  = null;
                $mediaType = null;

                if ($request->hasFile('image')) {
                    $file = $request->file('image');
                    $path = 'temp/late-media/' . Str::random(12) . '/' . $file->getClientOriginalName();
                    Storage::disk(config('filesystems.default'))->put($path, file_get_contents($file->getRealPath()));
                    $mediaUrl  = Storage::disk(config('filesystems.default'))->url($path);
                    $mediaType = 'image';
                } elseif ($request->hasFile('video')) {
                    $file = $request->file('video');
                    $path = 'temp/late-media/' . Str::random(12) . '/' . $file->getClientOriginalName();
                    Storage::disk(config('filesystems.default'))->put($path, file_get_contents($file->getRealPath()));
                    $mediaUrl  = Storage::disk(config('filesystems.default'))->url($path);
                    $mediaType = 'video';
                } elseif (!empty($validated['image'])) {
                    $mediaUrl  = $validated['image'];
                    $mediaType = 'image';
                } elseif (!empty($validated['video'])) {
                    $mediaUrl  = $validated['video'];
                    $mediaType = 'video';
                }

                if (!empty($mediaUrl) && Str::startsWith($mediaUrl, '/')) {
                    $base = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');
                    $mediaUrl = $base . $mediaUrl;
                }

                // ---- Platform entry
                $platformName  = $platform->platform === 'x' ? 'twitter' : $platform->platform;
                $platformEntry = [
                    'accountId' => $lateAccountId,
                    'platform'  => $platformName,
                ];

                $isTikTok = $platform->platform === 'tiktok';
                if ($isTikTok) {
                    if ($mediaType === 'image') {
                        return response()->json([
                            'status'  => 'error',
                            'message' => 'TikTok requires a video. Please upload a video instead of an image.',
                        ]);
                    }
                    $platformEntry['options'] = [
                        'duetEnabled'   => false,
                        'stitchEnabled' => false,
                    ];
                    $platformEntry['tiktok'] = [
                        'duetEnabled'   => false,
                        'stitchEnabled' => false,
                    ];
                }

                // ---- Payload
                $payload = [
                    'content'   => $contentText,
                    'platforms' => [$platformEntry],
                ];

                if (!empty($validated['scheduled_at'])) {
                    $userTimezone = $this->getUserTimezone($request) ?: 'UTC';
                    $localDt = Carbon::parse($validated['scheduled_at'], 'UTC')->setTimezone($userTimezone)->format('Y-m-d\TH:i:s');
                    $payload['scheduledFor'] = $localDt;
                    $payload['timezone']     = $userTimezone;
                }

                $publish = false;
                if ($request->boolean('post_now')) {
                    $payload['publishNow'] = true;
                    $publish = true;
                }

                if (!empty($mediaUrl)) {
                    if (!$isTikTok || $mediaType === 'video') {
                        $payload['mediaItems'] = [[
                            'type' => $mediaType ?? 'image',
                            'url'  => $mediaUrl,
                        ]];
                    }
                }

                if ($isTikTok) {
                    $payload['duetEnabled']   = false;
                    $payload['stitchEnabled'] = false;
                    $payload['platformOptions'] = [
                        'tiktok' => [
                            'duetEnabled'   => false,
                            'stitchEnabled' => false,
                        ],
                    ];
                }

                // ---- Send to Late
                $response = $late->createPost($payload);
                if (!is_array($response)) {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'Post failed',
                        'type'    => 'error',
                    ]);
                }

                $statusCode = $response['status'] ?? 0;
                $rawBody    = $response['body'] ?? [];
                // ---- Finalize
                $late->finishPostNormalized($post, [
                'status_code' => $statusCode,
                'raw'         => $rawBody,
                'ok'          => $response['ok'] ?? in_array($statusCode, [200,201,202,207]),
                ], $publish);

            return response()->json([
                'status'  => 'success',
                'message' => trans('Post updated successfully.'),
            ]);
        } catch (\Throwable $e) {
            Log::error('SocialMediaPostController@update exception', ['error' => $e->getMessage()]);
            return response()->json([
                'message' => $e->getMessage(),
                'status'  => 'error',
                'type'    => 'error',
            ]);
        }
    }

    public function destroy(SocialMediaPost $post): RedirectResponse
    {
        if (Helper::appIsDemo()) {
            return back()->with([
                'type'    => 'error',
                'message' => trans('This feature is disabled in demo mode.'),
            ]);
        }

        if ($post->user_id != Auth::id()) {
            return back()->with([
                'type'    => 'error',
                'message' => trans('You are not authorized to delete this post'),
            ]);
        }

        $post->delete();

        return back()->with([
            'type'    => 'success',
            'message' => trans('Post deleted successfully'),
        ]);
    }
    public function analytics($latePostId): JsonResponse
    {
        try {
            if (!$latePostId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No Late post ID found.'
                ]);
            }

            $late = app(LateManager::class);
            $res = $late->fetchPostAnalytics($latePostId);

            if (!($res['success'] ?? false)) {
                if (!empty($res['rate_limited'])) {
                    return response()->json(['status' => 'rate_limit', 'message' => 'Rate limit exceeded'], 429);
                }
                return response()->json(['success' => false, 'message' => $res['message'] ?? 'Failed'], 422);
            }

             return response()->json([
                'success' => true,
                'analytics' => $res['analytics'],
                'message' => $res['message'] ?? null,
                'platformAnalytics' => $res['platformAnalytics'] ?? null,
                'syncStatus' => $res['syncStatus'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
        
    }
}
