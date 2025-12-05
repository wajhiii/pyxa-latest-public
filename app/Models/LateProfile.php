<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LateProfile extends Model
{
    protected $fillable = [
        'user_id',
        'late_profile_id',
    ];

    protected $casts = [
    ];

    // Each LateProfile belongs to one user
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Each profile can have multiple connected social media accounts
    public function socialMediaAccounts(): HasMany
    {
        return $this->hasMany(\App\Extensions\SocialMedia\System\Models\SocialMediaPlatform::class, 'late_profile_id', 'late_profile_id');
    }
}