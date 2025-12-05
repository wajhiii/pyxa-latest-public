<?php

namespace App\Jobs;

use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Services\Publisher\PublisherDriver;
use App\Extensions\SocialMedia\System\Services\Publisher\Contracts\BasePublisherService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublishSocialPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;          // retry 3 times
    public $backoff = 60;       // wait 60s between retries

    public function __construct(public int $postId) {}

    public function handle(PublisherDriver $service)
    {
        $post = SocialMediaPost::with('platform')->find($this->postId);
        if (! $post) return;

        $driver = $service->setPost($post)->getDriver();

        if ($driver instanceof BasePublisherService) {
            $driver->publish();
        }
    }
}