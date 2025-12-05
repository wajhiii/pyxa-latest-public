<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('late_profiles', function (Blueprint $table) {
            $table->id();

            // Link to user
            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('late_profile_id')->index(); // from GetLate (unique identifier)
            $table->timestamps();

            // Avoid duplicates: each user cannot have same late_profile_id twice
            $table->unique(['user_id', 'late_profile_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('late_profiles');
    }
};