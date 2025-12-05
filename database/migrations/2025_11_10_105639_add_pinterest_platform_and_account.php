<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) If you used MySQL ENUM for platform, extend it to include pinterest (keeping youtube if you already added it)
        if (Schema::hasTable('social_media_platforms')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("
                    ALTER TABLE social_media_platforms
                    MODIFY COLUMN platform
                    ENUM('facebook','instagram','x','linkedin','tiktok','youtube','pinterest')
                    NOT NULL
                ");
            }
            // If Postgres or others, you likely used VARCHAR; nothing to do.
        }

        // 2) Seed social_media_accounts row (used by your UI list)
        if (Schema::hasTable('social_media_accounts')) {
            $exists = DB::table('social_media_accounts')->where('key', 'pinterest')->exists();
            if (! $exists) {
                DB::table('social_media_accounts')->insert([
                    'title'      => 'Pinterest',
                    'subtitle'   => 'Inspire with Pins',
                    'key'        => 'pinterest',
                    'link'       => '#',
                    'icon'       => <<<SVG
<svg width="54" height="54" viewBox="0 0 54 54" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
  <path d="M27 5.4C15.4 5.4 6 14.8 6 26.4c0 8.7 5.2 16.2 12.7 19.3-.2-1.6-.4-4.1.1-5.9.4-1.6 2.6-11.2 2.6-11.2s-.6-1.3-.6-3.2c0-3 1.8-5.3 4-5.3 1.9 0 2.8 1.4 2.8 3.1 0 1.9-1.2 4.8-1.8 7.5-.5 2.3 1.2 4.2 3.5 4.2 4.2 0 7.4-4.4 7.4-10.7 0-5.6-4-9.5-9.7-9.5-6.6 0-10.5 4.9-10.5 10 0 2 0.8 4.1 1.9 5.3.2.2.2.3.2.5-.1.6-.4 1.9-.5 2.2-.1.3-.3.4-.7.2-2.6-1.2-4.2-5-4.2-8.1 0-6.6 4.8-12.6 13.9-12.6 7.3 0 13 5.2 13 12.1 0 7.3-4.6 13.2-10.9 13.2-2.1 0-4-1.1-4.7-2.4l-1.3 4.8c-.5 1.8-1.7 4-2.5 5.4 1.9.6 3.9.9 6 .9 11.6 0 21-9.4 21-21S38.6 5.4 27 5.4z"/>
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
            DB::table('social_media_accounts')->where('key', 'pinterest')->delete();
        }

        // Revert ENUM (remove pinterest, keep youtube if you already added it)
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