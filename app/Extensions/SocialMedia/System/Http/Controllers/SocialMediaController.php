<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Http\Controllers\Controller;
use Illuminate\Support\Carbon;

class SocialMediaController extends Controller
{
    public function __invoke()
    {
        $platforms = PlatformEnum::all();

        $posts = SocialMediaPost::query()
            ->where('user_id', auth()->id())
            ->orderBy('created_at', 'desc')
            ->take(4)
            ->get();

        $posts_stats = [
            'today'        => $this->getPostStats(Carbon::today(), Carbon::now()),
            'last_7_days'  => $this->getPostStats(Carbon::now()->subDays(7), Carbon::now()),
            'last_30_days' => $this->getPostStats(Carbon::now()->subDays(30), Carbon::now()),
        ];

        $platforms_published_posts = $this->getPublishedPostsByMonth();

        return view('social-media::index', compact('posts', 'platforms', 'posts_stats', 'platforms_published_posts'));
    }

    public function getPublishedPostsByMonth(): array
    {
        $now       = Carbon::now();
        $startDate = $now->copy()->subMonths(11)->startOfMonth();
        $endDate   = $now->copy()->endOfMonth();

        $platforms = [
            PlatformEnum::facebook->name,
            PlatformEnum::instagram->name,
            PlatformEnum::x->name,
            PlatformEnum::linkedin->name,
        ];

        // Aggregate counts per platform per month (UTC-based created_at)
        $rows = SocialMediaPost::selectRaw("
                social_media_platform as platform,
                DATE_FORMAT(created_at, '%Y-%m') as ym,
                COUNT(*) as cnt
            ")
            ->where('status', 'published')
            ->where('user_id', auth()->id())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('platform', 'ym')
            ->orderBy('ym')
            ->get();

        // Build last 12 months (oldest -> newest)
        $months  = collect(range(11, 0))->map(fn ($i) => $now->copy()->subMonths($i));
        $ymList  = $months->map->format('Y-m');   // ['2024-11','2024-12','2025-01',...]
        $labels  = $months->map->format('M');     // ['Nov','Dec','Jan',..., 'Oct']

        // Build series aligned to $labels order
        $series = collect($platforms)->map(function ($platform) use ($rows, $ymList) {
            return [
                'name' => $platform,
                'data' => $ymList->map(function ($ym) use ($rows, $platform) {
                    return (int) $rows
                        ->where('platform', $platform)
                        ->where('ym', $ym)
                        ->sum('cnt');
                })->all(),
            ];
        })->all();

        // Return both for the chart
        return [
            'labels' => $labels->all(),
            'series' => $series,
        ];
    }

    public function getPostStats($startDate, $endDate)
    {
        $query = SocialMediaPost::query()
            ->selectRaw("
            COUNT(*) as all_posts,
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published_posts,
            SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled_posts,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_posts
        ")
            ->whereBetween('scheduled_at', [$startDate, $endDate])
            ->where('user_id', auth()->id())
            ->first();

        return [
            'all_posts'       => $query->all_posts ?? 0,
            'published_posts' => $query->published_posts ?? 0,
            'scheduled_posts' => $query->scheduled_posts ?? 0,
            'failed_posts'    => $query->failed_posts ?? 0,
        ];
    }
}
