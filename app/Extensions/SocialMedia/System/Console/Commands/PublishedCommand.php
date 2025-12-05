<?php

namespace App\Extensions\SocialMedia\System\Console\Commands;

use App\Extensions\SocialMedia\System\Enums\StatusEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Services\Publisher\Contracts\BasePublisherService;
use App\Extensions\SocialMedia\System\Services\Publisher\PublisherDriver;
use Illuminate\Console\Command;
use App\Jobs\SyncLatePostStatusJob;
use Exception;

class PublishedCommand extends Command
{
    protected $signature = 'app:social-media-published-command {--chunk=30} {--dry : List IDs only, don\'t dispatch}';

    protected $description = 'Dispatch jobs to check Late status for scheduled posts whose time has arrived';

    public function handle(): int
    {
        $chunk = (int) $this->option('chunk') ?: 30;
        $dry   = (bool) $this->option('dry');

        $count = 0;

        SocialMediaPost::query()
            ->where('status', 'scheduled')           // or StatusEnum::scheduled->value
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('id')
            ->chunkById($chunk, function ($posts) use (&$count, $dry) {
                foreach ($posts as $post) {
                    $count++;

                    if ($dry) {
                        $this->line("Would dispatch for post #{$post->id}");
                        continue;
                    }

                    SyncLatePostStatusJob::dispatch($post->id)
                        ->onQueue('publishing');
                }
            });

        $this->info($dry
            ? "Dry run complete. {$count} posts due."
            : "Dispatched {$count} jobs to the 'publishing' queue."
        );

        return self::SUCCESS;
    }
}
