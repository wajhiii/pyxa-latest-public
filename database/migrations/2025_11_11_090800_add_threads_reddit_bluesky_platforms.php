<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Extend ENUM for MySQL installs
        if (Schema::hasTable('social_media_platforms')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                // Include ALL existing values + new ones
                DB::statement("
                    ALTER TABLE social_media_platforms
                    MODIFY COLUMN platform
                    ENUM('facebook','instagram','x','linkedin','tiktok','youtube','threads','reddit','bluesky')
                    NOT NULL
                ");
            }
        }

        // 2) Seed social_media_accounts with basic entries + SVG icons
        if (Schema::hasTable('social_media_accounts')) {

            // THREADS
            if (! DB::table('social_media_accounts')->where('key', 'threads')->exists()) {
                DB::table('social_media_accounts')->insert([
                    'title'      => 'Threads',
                    'subtitle'   => 'Share fast updates',
                    'key'        => 'threads',
                    'link'       => '#',
                    'icon'       => <<<SVG
<svg width="54" height="54" viewBox="0 0 54 54" fill="currentColor" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Threads">
  <path d="M27 7.5C16.23 7.5 7.5 16.23 7.5 27S16.23 46.5 27 46.5 46.5 37.77 46.5 27 37.77 7.5 27 7.5Zm9.36 19.06c-.37-5.13-3.45-8.2-8.77-8.77-3.14-.34-6.02.26-8.3 1.89l1.72 2.57c1.6-1.13 3.68-1.7 5.86-1.46 3.71.4 5.66 2.35 6.01 6.02-2.06-1.02-4.41-1.55-7.01-1.55-5.9 0-10.37 3.22-10.37 8.1 0 4.52 3.91 7.87 9.52 7.87 4.04 0 7.08-1.52 8.84-4.36.87-1.39 1.37-3.07 1.57-4.91.15-1.36.2-2.73-.03-5.4Zm-6.2 6.62c-.54 3.91-2.88 5.96-6.74 5.96-3.18 0-5.36-1.68-5.36-4.23 0-2.78 2.6-4.49 6.7-4.49 2.15 0 4.13.43 5.4 1.04v1.72Z"/>
</svg>
SVG,
                    'is_active'  => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // REDDIT
            if (! DB::table('social_media_accounts')->where('key', 'reddit')->exists()) {
                DB::table('social_media_accounts')->insert([
                    'title'      => 'Reddit',
                    'subtitle'   => 'Communities & discussions',
                    'key'        => 'reddit',
                    'link'       => '#',
                    'icon'       => <<<SVG
<svg width="54" height="54" viewBox="0 0 54 54" fill="currentColor" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Reddit">
  <path d="M27 7.5C16.23 7.5 7.5 16.23 7.5 27S16.23 46.5 27 46.5 46.5 37.77 46.5 27 37.77 7.5 27 7.5Zm13.03 16.01a3.15 3.15 0 0 1-4.42 0 13.3 13.3 0 0 0-7.11-2.26l1.07-5.38 4.4.92a3.16 3.16 0 1 1 .45 1.95l-3.3-.69-.9 4.54c-2.84.04-5.6.78-7.75 2.17a3.15 3.15 0 1 1-4.17.17 10.37 10.37 0 0 0-.31 2.57c0 4.86 5.27 8.81 11.77 8.81s11.77-3.95 11.77-8.81c0-.9-.12-1.77-.35-2.59Zm-18.51 5.69c0-1.24 1.08-2.25 2.41-2.25s2.41 1.01 2.41 2.25-1.08 2.25-2.41 2.25-2.41-1.01-2.41-2.25Zm11.16 4.09c-1.87 1.33-4.29 2.06-5.68 2.06s-3.81-.73-5.68-2.06a.78.78 0 1 1 .91-1.27c1.56 1.11 3.62 1.79 4.77 1.79s3.21-.68 4.77-1.79a.78.78 0 0 1 .91 1.27Zm-.73-1.84c-1.33 0-2.41-1.01-2.41-2.25s1.08-2.25 2.41-2.25 2.41 1.01 2.41 2.25-1.08 2.25-2.41 2.25Z"/>
</svg>
SVG,
                    'is_active'  => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // BLUESKY
            if (! DB::table('social_media_accounts')->where('key', 'bluesky')->exists()) {
                DB::table('social_media_accounts')->insert([
                    'title'      => 'Bluesky',
                    'subtitle'   => 'AT Protocol social',
                    'key'        => 'bluesky',
                    'link'       => '#',
                    'icon'       => <<<SVG
<svg width="54" height="54" viewBox="0 0 54 54" fill="currentColor" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Bluesky">
  <path d="M11 17.5c3.5-1.1 8.1 2.27 13.4 8.9 1.36 1.71 2.1 2.55 2.6 2.55.5 0 1.24-.84 2.6-2.55C35.9 19.77 40.5 16.4 44 17.5c2.44.77 3.54 4.03 1.7 6.7-1.46 2.1-5.33 3.74-8.2 4.52 3.1.7 7.33 2.77 8.7 5.02 1.57 2.52.1 5.47-2.7 5.58-3.3.13-7.65-3.5-11.3-7.72-1.63-1.9-2.63-2.86-3.2-2.86-.57 0-1.57.95-3.2 2.86-3.65 4.22-8 7.85-11.3 7.71-2.8-.11-4.27-3.06-2.7-5.58 1.37-2.25 5.6-4.32 8.7-5.02-2.86-.78-6.73-2.42-8.2-4.52-1.83-2.66-.73-5.93 1.7-6.7Z"/>
</svg>
SVG,
                    'is_active'  => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Remove seeded rows
        if (Schema::hasTable('social_media_accounts')) {
            DB::table('social_media_accounts')->whereIn('key', ['threads','reddit','bluesky'])->delete();
        }

        // Revert ENUM
        if (Schema::hasTable('social_media_platforms')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("
                    ALTER TABLE social_media_platforms
                    MODIFY COLUMN platform
                    ENUM('facebook','instagram','x','linkedin','tiktok','youtube')
                    NOT NULL
                ");
            }
        }
    }
};