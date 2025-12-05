<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) If you used MySQL ENUM for platform, extend it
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
            // If Postgres or others, you likely used VARCHAR; nothing to do.
        }

        // If any other tables keep an ENUM of platform, add similar ALTER here.

        // 2) Seed social_media_accounts row (used by your UI list)
        if (Schema::hasTable('social_media_accounts')) {
            $exists = DB::table('social_media_accounts')->where('key', 'youtube')->exists();
            if (! $exists) {
                DB::table('social_media_accounts')->insert([
                    'title'      => 'YouTube',
                    'subtitle'   => 'Grow with video',
                    'key'        => 'youtube',
                    'link'       => '#',
                    'icon'       => <<<SVG
<svg width="54" height="54" viewBox="0 0 54 54" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
  <path d="M45.7 18.4c-.5-2-2.1-3.5-4.1-4.1C38.5 13.5 27 13.5 27 13.5s-11.5 0-14.6.8c-2 .5-3.6 2.1-4.1 4.1C7.5 21.6 7.5 27 7.5 27s0 5.4.8 8.6c.5 2 2.1 3.6 4.1 4.1 3.1.8 14.6.8 14.6.8s11.5 0 14.6-.8c2-.5 3.6-2.1 4.1-4.1.8-3.2.8-8.6.8-8.6s0-5.4-.8-8.6zM23.5 33V21l9.8 6-9.8 6z"/>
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
        // Remove seeded row
        if (Schema::hasTable('social_media_accounts')) {
            DB::table('social_media_accounts')->where('key', 'youtube')->delete();
        }

        // Revert ENUM if needed
        if (Schema::hasTable('social_media_platforms')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("
                    ALTER TABLE social_media_platforms
                    MODIFY COLUMN platform
                    ENUM('facebook','instagram','x','linkedin','tiktok')
                    NOT NULL
                ");
            }
        }
    }
};