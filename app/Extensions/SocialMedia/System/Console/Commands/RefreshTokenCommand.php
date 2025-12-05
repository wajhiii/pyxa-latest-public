<?php

namespace App\Extensions\SocialMedia\System\Console\Commands;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use Illuminate\Console\Command;
use Exception;
use App\Jobs\RefreshAccessTokenJob;

class RefreshTokenCommand extends Command
{
    protected $signature = 'app:social-media-access-token-command';

    protected $description = 'Publish scheduled social media posts';

    public function handle(): void
    {
        $tokens = SocialMediaPlatform::query()
            ->where('expires_at', '<', now()->addHours(12)->format('Y-m-d H:i:s'))
            ->get();

        foreach ($tokens as $token) {
            try {
                // Dispatch a job per platform so refreshing runs on the publishing queue
                RefreshAccessTokenJob::dispatch($token->id)->onQueue('publishing');
            } catch (Exception $exception) {
                // Optionally log or handle dispatch failure
                // logger()->error('Failed to dispatch RefreshAccessTokenJob', ['id' => $token->id, 'error' => $exception->getMessage()]);
            }
        }
    }
}
