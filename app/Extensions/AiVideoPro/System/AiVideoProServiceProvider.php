<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System;

use App\Extensions\AiVideoPro\System\Http\Controllers\AiVideoProController;
use App\Extensions\AiVideoPro\System\Http\Controllers\FalAISettingController;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use App\Http\Middleware\CheckTemplateTypeAndPlan;

class AiVideoProServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(Kernel $kernel): void
    {
        $this->registerTranslations()
            ->registerViews()
            ->registerRoutes()
            ->registerMigrations();
    }

    protected function registerTranslations(): static
    {
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'ai-video-pro');

        return $this;
    }

    public function registerViews(): static
    {
        $this->loadViewsFrom([__DIR__ . '/../resources/views'], 'ai-video-pro');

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
                $router
                    ->prefix('dashboard')
                    ->name('dashboard.')
                    ->group(function (Router $router) {
                        $router->prefix('user')
                            ->name('user.')
                            ->group(function (Router $router) {
                                // Apply middleware only to 'index'
                                $router->get('ai-video-pro', [AiVideoProController::class, 'index'])
                                    ->name('ai-video-pro.index')
                                    ->middleware(CheckTemplateTypeAndPlan::class);

                                // Other routes without the middleware
                                $router->post('ai-video-pro', [AiVideoProController::class, 'store'])->name('ai-video-pro.store');
                                $router->get('ai-video-pro/create', [AiVideoProController::class, 'create'])->name('ai-video-pro.create');
                                $router->get('ai-video-pro/{ai_video_pro}/edit', [AiVideoProController::class, 'edit'])->name('ai-video-pro.edit');
                                $router->put('ai-video-pro/{ai_video_pro}', [AiVideoProController::class, 'update'])->name('ai-video-pro.update');
                                $router->get('ai-video-pro-delete/{id}', [AiVideoProController::class, 'delete'])->name('ai-video-pro.delete');
                                $router->get('ai-video-pro-check', [AiVideoProController::class, 'checkVideoStatus'])->name('ai-video-pro.check');
                            });
                        $router->controller(FalAISettingController::class)
                            ->prefix('admin/settings')
                            ->middleware('admin')
                            ->name('admin.settings.')->group(function (Router $router) {
                                $router->get('fal-ai', 'index')->name('fal-ai');
                                $router->post('fal-ai', 'update')->name('fal-ai.update');
                            });
                    });
            });

        return $this;
    }

    private function router(): Router|Route
    {
        return $this->app['router'];
    }
}
