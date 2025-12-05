<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System;

use App\Domains\Marketplace\Contracts\UninstallExtensionServiceProviderInterface;
use App\Extensions\SocialMedia\System\Console\Commands\FacebookPostMetricsCommand;
use App\Extensions\SocialMedia\System\Console\Commands\InstagramPostMetricsCommand;
use App\Extensions\SocialMedia\System\Console\Commands\PublishedCommand;
use App\Extensions\SocialMedia\System\Console\Commands\XPostMetricsCommand;
use App\Extensions\SocialMedia\System\Console\Commands\RefreshTokenCommand;
use App\Extensions\SocialMedia\System\Http\Controllers\Common\DemoDataController;
use App\Extensions\SocialMedia\System\Http\Controllers\Common\SocialMediaCampaignCommonController;
use App\Extensions\SocialMedia\System\Http\Controllers\Common\SocialMediaCompanyCommonController;
use App\Extensions\SocialMedia\System\Http\Controllers\FalAISettingController;
use App\Extensions\SocialMedia\System\Http\Controllers\ImageStatusController;
use App\Extensions\SocialMedia\System\Http\Controllers\Oauth\FacebookController;
use App\Extensions\SocialMedia\System\Http\Controllers\Oauth\InstagramController;
use App\Extensions\SocialMedia\System\Http\Controllers\Oauth\LinkedinController;
use App\Extensions\SocialMedia\System\Http\Controllers\Oauth\TiktokController;
use App\Extensions\SocialMedia\System\Http\Controllers\LateController;
use App\Extensions\SocialMedia\System\Http\Controllers\Oauth\XController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaCalendarController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaCampaignController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaPlatformController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaPostController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaSettingController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaUploadController;
use App\Extensions\SocialMedia\System\Http\Controllers\SocialMediaVideoController;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use App\Http\Middleware\CheckTemplateTypeAndPlan;

class SocialMediaServiceProvider extends ServiceProvider implements UninstallExtensionServiceProviderInterface
{
    public function register(): void
    {
        $this->registerConfig();

        // Register console commands early so Artisan knows about them before schedule runs
        $this->registerCommand();
    }

    public function boot(Kernel $kernel): void
    {
        $this->registerTranslations()
            ->registerViews()
            ->registerRoutes()
            ->registerMigrations()
            ->publishAssets()
            ->registerComponents();
            // registerCommand() is already called in register() to ensure commands are available early
    }

    public function registerCommand(): static
    {
        if ($this->app->runningInConsole()) {
            // use imported command classes to avoid namespace resolution issues
            $this->commands([
                PublishedCommand::class,
            ]);

            // schedule tasks after the app boots so Schedule is available
            $this->app->booted(function () {
                $schedule = $this->app->make(Schedule::class);
                $schedule->command('app:social-media-published-command --chunk=30')->everyTwoMinutes();
            });
        }

        return $this;
    }

    public function registerComponents(): static
    {
        //        $this->loadViewComponentsAs('example', []);

        return $this;
    }

    public function publishAssets(): static
    {
        $this->publishes([
            __DIR__ . '/../resources/assets' => public_path('vendor/social-media'),
        ], 'extension');

        return $this;
    }

    public function registerConfig(): static
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/social-media.php', 'social-media');

        return $this;
    }

    protected function registerTranslations(): static
    {
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'social-media');

        return $this;
    }

    public function registerViews(): static
    {
        $this->loadViewsFrom([__DIR__ . '/../resources/views'], 'social-media');

        return $this;
    }

    public function registerMigrations(): static
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        return $this;
    }

    private function registerRoutes(): static
    {
        $this->router()
            ->group([
                'middleware' => ['web', 'auth'],
            ], function (Router $router) {
          
                $router->get('late/connect/{platform}', [LateController::class, 'connect'])->name('late.connect');

                $router->get('tiktok/verify', [TiktokController::class, 'verify'])->name('tiktok.verify');

                $router->get('social-media-demo-data', DemoDataController::class)->name('demo-data');

                $router->any('social-media/webhook/instagram', [InstagramController::class, 'webhook'])->name('social-media.oauth.webhook.instagram')->withoutMiddleware('auth');
                $router->any('social-media/webhook/facebook', [FacebookController::class, 'webhook'])->name('social-media.oauth.webhook.facebook')->withoutMiddleware('auth');

                $router->group([
                    'prefix' => 'social-media/oauth',
                ], function (Router $router) {
                    $router->get('redirect/tiktok', [TiktokController::class, 'redirect'])->name('social-media.oauth.connect.tiktok');
                    $router->get('callback/tiktok', [TiktokController::class, 'callback'])->name('social-media.oauth.callback.tiktok');

                    $router->get('redirect/instagram', [InstagramController::class, 'redirect'])->name('social-media.oauth.connect.instagram');
                    $router->get('callback/instagram', [InstagramController::class, 'callback'])->name('social-media.oauth.callback.instagram');

                    $router->get('redirect/x', [XController::class, 'redirect'])->name('social-media.oauth.connect.x');
                    $router->get('callback/x', [XController::class, 'callback'])->name('social-media.oauth.callback.x');

                    $router->get('redirect/facebook', [FacebookController::class, 'redirect'])->name('social-media.oauth.connect.facebook');
                    $router->get('callback/facebook', [FacebookController::class, 'callback'])->name('social-media.oauth.callback.facebook');

                    $router->get('redirect/linkedin', [LinkedinController::class, 'redirect'])->name('social-media.oauth.connect.linkedin');
                    $router->get('callback/linkedin', [LinkedinController::class, 'callback'])->name('social-media.oauth.callback.linkedin');
                });

                $router
                    ->name('dashboard.user.social-media.')
                    ->prefix('dashboard/user/social-media')
                    ->group(function (Router $router) {
                        $router->get(
                            'analytics/{post}',
                            [SocialMediaPostController::class, 'analytics']
                        )->name('analytics');
                        
                        // POST routes (no CheckTemplateTypeAndPlan)
                        $router->get('post/create', [SocialMediaPostController::class, 'create'])->name('post.create');
                        $router->get('post/{post}/edit', [SocialMediaPostController::class, 'edit'])->name('post.edit');
                        $router->post('post/{post}/update', [SocialMediaPostController::class, 'update'])->name('post.update');
                        $router->get('post/{id}', [SocialMediaPostController::class, 'show'])->name('post.show');
                        $router->post('post', [SocialMediaPostController::class, 'store'])->name('post.store');
                        $router->post('post/{post}/duplicate', [SocialMediaPostController::class, 'duplicate'])->name('post.duplicate');
                        $router->get('post/{post}/delete', [SocialMediaPostController::class, 'destroy'])->name('post.delete');
                        $router->post('upload/image', [SocialMediaUploadController::class, 'image'])->name('upload.image');
                        $router->post('upload/video', [SocialMediaUploadController::class, 'video'])->name('upload.video');

                        // Routes that SHOULD have CheckTemplateTypeAndPlan
                        $router->get('', SocialMediaController::class)
                            ->name('index')
                            ->middleware(CheckTemplateTypeAndPlan::class);

                        $router->get('platforms', SocialMediaPlatformController::class)
                            ->name('platforms')
                            ->middleware(CheckTemplateTypeAndPlan::class);

                        $router->get('post', [SocialMediaPostController::class, 'index'])
                            ->name('post.index')
                            ->middleware(CheckTemplateTypeAndPlan::class);

                        // Split resource so only index has middleware
                        $router->get('campaign', [SocialMediaCampaignController::class, 'index'])
                            ->name('campaign.index')
                            ->middleware(CheckTemplateTypeAndPlan::class);

                        $router->post('campaign', [SocialMediaCampaignController::class, 'store'])
                            ->name('campaign.store');

                        $router->get('calendar', SocialMediaCalendarController::class)
                            ->name('calendar')
                            ->middleware(CheckTemplateTypeAndPlan::class);

                        // Other routes (no CheckTemplateTypeAndPlan)
                        $router->get('platforms/{platform}/disconnect', [SocialMediaPlatformController::class, 'disconnect'])->name('platforms.disconnect');
                        $router->post('campaign/generate', [SocialMediaCampaignController::class, 'generate'])->name('campaign.generate');
                        $router->get('image/get-status', [ImageStatusController::class, 'getStatus'])->name('image.get.status');
                        $router->get('campaign/{campaign}/delete', [SocialMediaCampaignController::class, 'destroy'])->name('campaign.destroy');

                        $router->post('video/generate', SocialMediaVideoController::class)->name('video.generate');
                        $router->get('video/status', [SocialMediaVideoController::class, 'status'])->name('video.status');
                        $router->get('video/content/{id}', [SocialMediaVideoController::class, 'content'])->name('video.content');

                    });

                $router
                    ->name('dashboard.user.social-media.common.')
                    ->prefix('dashboard/user/social-media/common')
                    ->group(function (Router $router) {
                        $router->get('companies', SocialMediaCompanyCommonController::class)->name('companies');
                        $router->post('campaigns', SocialMediaCampaignCommonController::class)->name('campaigns');
                        $router->get('generate-content', [SocialMediaCampaignCommonController::class, 'generate'])->name('campaigns.generate.content');
                    });

                $router->post(
                    'genContent',
                    [SocialMediaCampaignCommonController::class, 'generate']
                )
                    ->name('dashboard.user.automation.campaign.genContent')
                    ->prefix('dashboard/user/automation/campaign');

                $router
                    ->middleware('admin')
                    ->prefix('dashboard/admin/social-media/setting')
                    ->name('dashboard.admin.social-media.setting.')
                    ->controller(SocialMediaSettingController::class)
                    ->group(function () {
                        Route::get('', 'index')->name('index');
                        Route::post('{platform}/update', 'update')->name('update');
                    });

                $router->controller(FalAISettingController::class)
                    ->prefix('dashboard/admin/settings')
                    ->middleware(['auth', 'admin'])
                    ->name('dashboard.admin.settings.')
                    ->group(function (Router $router) {
                        $router->get('fal-ai', 'index')->name('fal-ai');
                        $router->post('fal-ai', 'update')->name('fal-ai.update');
                    });
            });

        return $this;
    }

    private function router(): Router|Route
    {
        return $this->app['router'];
    }

    public static function uninstall(): void
    {
        // TODO: Implement uninstall() method.
    }
}
