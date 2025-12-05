<?php

namespace App\Jobs;

use App\Extensions\SocialMedia\System\Enums\StatusEnum;
use App\Extensions\SocialMedia\System\Enums\LogStatusEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Models\SocialMediaSharedLog;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Services\LateManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncLatePostStatusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public ?int $postId;

    public function __construct(int $postId)
    {
        $this->postId = $postId;
    }

    public function handle(LateManager $late): void
    {
        $post = SocialMediaPost::find($this->postId);
        if (! $post) {
            return;
        }

        // we expect post_id to be the Late post id saved earlier
        $latePostId = $post->post_id;
        if (! $latePostId) {
            // nothing to sync
            return;
        }

        $resp = $late->getPost($latePostId); // array|null

        if (! is_array($resp)) {
            Log::warning('SyncLatePostStatusJob: Late getPost failed', [
                'post_id' => $post->id,
                'late_post_id' => $latePostId,
            ]);
            return;
        }

        // Late returns a post object either at top-level or under "post"
        $data = $resp['post'] ?? $resp;
        $lateStatus     = data_get($data, 'status');           // "scheduled" | "published" | "failed"
        $publishedAtIso = data_get($data, 'platforms.0.publishedAt') ?? data_get($data, 'publishedAt');
        $scheduledIso   = data_get($data, 'scheduledFor') ?? data_get($data, 'scheduledAt');

        $newStatus = match (strtolower((string)$lateStatus)) {
            'published' => StatusEnum::published->value,
            'failed'    => StatusEnum::failed->value,
            default     => StatusEnum::scheduled->value, // keep scheduled if not published/failed
        };

        $post->status = $newStatus;

        if ($publishedAtIso && strtolower((string)$lateStatus) === 'published') {
            $post->posted_at = \Carbon\Carbon::parse($publishedAtIso);
        }
        if ($scheduledIso && strtolower((string)$lateStatus) === 'scheduled') {
            $post->scheduled_at = \Carbon\Carbon::parse($scheduledIso);
        }

        $post->save();

        // If failed because platform needs reconnect, mark platform
        // $platformName = $post->social_media_platform?->value ?? null;
        // if ($platformName && isset($data['platformResults']) && is_array($data['platformResults'])) {
        //     foreach ($data['platformResults'] as $res) {
        //         if (($res['platform'] ?? null) === ($platformName === 'x' ? 'twitter' : $platformName)) {
        //             if (isset($res['error']) && str_contains(strtolower($res['error']), 'forbidden')) {
        //                 $platform = SocialMediaPlatform::where('user_id', $post->user_id)
        //                     ->where('platform', $post->social_media_platform)
        //                     ->first();
        //                 if ($platform) {
        //                     $creds = $platform->credentials ?? [];
        //                     $creds['needs_reconnect'] = true;
        //                     $platform->credentials = $creds;
        //                     $platform->expires_at = now();
        //                     $platform->saveQuietly();
        //                 }
        //             }
        //         }
        //     }
        // }
    }
}