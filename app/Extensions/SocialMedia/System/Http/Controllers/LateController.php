<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\LateManager;
use App\Models\LateProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use Carbon\Carbon;
use Illuminate\Support\Arr;

class LateController extends Controller
{
    protected LateManager $late;

    public function __construct(LateManager $late)
    {
        $this->late = $late;
    }
        /**
     * Create a GetLate platform invite and redirect user to the invite URL.
     */
    public function connect(string $platform)
    {
        $user = Auth::user();
        if (! $user) {
            return back()->withErrors('No user found.');
        }
        //Find a LateProfile for this user that does NOT already have this platform connected
        $lateProfile = $user->lateProfiles()
            ->get() // load collection
            ->first(function ($lp) use ($user, $platform) {
                $profileId = $lp->late_profile_id;

                // check if a SocialMediaPlatform exists for this user/profile+platform
                $exists = SocialMediaPlatform::where('user_id', $user->id)
                    ->where('platform', $platform)
                    ->where('credentials->late_profile_id', $profileId)
                    ->exists();

                return ! $exists;
            });
        
        $profileId = $lateProfile ? $lateProfile->late_profile_id : null;

        // final guard
        if (!$lateProfile) {
            
            $planAiTools = is_array($user->plan_ai_tools)
            ? $user->plan_ai_tools
            : json_decode($user->plan_ai_tools, true);

            // Ensure it's an array
            $planAiTools = $planAiTools ?? [];

            if(isset($planAiTools['late_unlimited']) && $planAiTools['late_unlimited']){

                $profileId = $this->late->ensureProfile($user);
            }else{

                return back()->withErrors('No Late profile available for connecting platform.');
            }
        }

        if(!$profileId){
            return back()->withErrors('No Late profile available for connecting platform.');
        }

        // 3) Build redirect_url to receive callback (ensure route exists)
        $redirectUrl = route('late.oauth.callback');

        $platform = $platform === 'x' ? 'twitter' : $platform;
        // 4) Get OAuth/connect URL from LateManager and redirect
        $oauthUrl = $this->late->getConnectRedirectUrl($platform, $profileId, $redirectUrl);

        if (! $oauthUrl) {
            return back()->withErrors('Unable to initiate connection. Try again later.');
        }

        return redirect()->away($oauthUrl);
}

    /**
     * Sync accounts from GetLate and store/update entries in ext_social_media_platforms.
     *
     * This endpoint can be triggered after the user completes the GetLate flow.
     * It will:
     *  - call LateManager::syncAccounts (which updates local late_accounts table)
     *  - read LateAccount rows for this user and map them into SocialMediaPlatform model
     */
    
    
    
    public function oauthCallback(Request $request)
    {
        $query = $request->query();
        $redirectUrl = rtrim(config('app.url'), '/') . '/dashboard/user/social-media/platforms';

        if ($request->has('error')) {
            return redirect()->to($redirectUrl)->withErrors(['error' => $request->query('error')]);
        }

        $platform  = $request->query('connected') ?? $request->query('platform');
        $profileId = $request->query('profileId') ?? $request->query('profile_id');
        $username  = $request->query('username') ?? null;

        if (! $platform || ! $profileId) {
            return redirect()->to($redirectUrl)->withErrors(['error' => 'Invalid callback: missing platform or profile ID.']);
        }

        $late = LateProfile::where('late_profile_id', $profileId)->first();
        if (! $late) {
            return redirect()->to($redirectUrl)->withErrors(['error' => 'Account connected but no matching user found.']);
        }
        $user = $late->user;
        // Fetch accounts from Late
        $accounts = $this->late->fetchAccounts();
        if (! is_array($accounts)) {
            return redirect()->to($redirectUrl)->withErrors(['error' => 'Failed to fetch connected accounts from Late.']);
        }

        // Find the specific account that matches platform + profileId.
        // Note: profileId can be either a string or an object/array with _id => "...".
        $account = collect($accounts)->first(function ($acc) use ($platform, $profileId) {
            $accPlatform = Arr::get($acc, 'platform') ?? Arr::get($acc, 'type');
            // normalize profile id from account
            $accProfileId = Arr::get($acc, 'profileId._id') ?? Arr::get($acc, 'profileId') ?? Arr::get($acc, 'profile._id') ?? Arr::get($acc, 'profileId');
            return $accPlatform === $platform && (string)$accProfileId === (string)$profileId;
        });

        if (! $account) {
            return redirect()->to($redirectUrl)->withErrors(['error' => ucfirst($platform).' account not found on Late.']);
        }

        // Normalize fields (based on the data you posted)
        $lateAccountId = Arr::get($account, '_id') ?? Arr::get($account, 'id');
        $username = Arr::get($account, 'username') ?? Arr::get($account, 'displayName') ?? $username ?? 'Unknown';
        $createdAt = Arr::get($account, 'createdAt') ?? Arr::get($account, 'connectedAt') ?? now()->toISOString();
        $tokenExpiresAt = Arr::get($account, 'tokenExpiresAt') ?? Arr::get($account, 'token_expires_at') ?? Arr::get($account, 'expiresAt');

        // Optional token fields
        $accessToken  = Arr::get($account, 'accessToken') ?? Arr::get($account, 'metadata.access_token') ?? null;
        $refreshToken = Arr::get($account, 'refreshToken') ?? Arr::get($account, 'metadata.refresh_token') ?? null;

        // Parse timestamps safely
        try {
            $connectedAt = $createdAt ? Carbon::parse($createdAt) : now();
        } catch (\Throwable $e) {
            $connectedAt = now();
        }

        try {
            $expiresAt = $tokenExpiresAt ? Carbon::parse($tokenExpiresAt) : null;
        } catch (\Throwable $e) {
            $expiresAt = null;
        }

        $platform = $platform === 'twitter' ? 'x': $platform;

        // Build credentials to store
        $credentials = [
            'late_account_id' => $lateAccountId,
            'late_profile_id' => is_array(Arr::get($account, 'profileId')) ? (Arr::get($account, 'profileId._id') ?? null) : (Arr::get($account, 'profileId') ?? $profileId),
            'platform' => $platform,
            'username' => $username,
            'display_name' => Arr::get($account, 'displayName'),
            'platform_user_id' => Arr::get($account, 'platformUserId') ?? Arr::get($account, 'userId'),
            'is_active' => Arr::get($account, 'isActive') ?? true,
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_expires_at' => $expiresAt?->toDateTimeString(),
            'metadata' => Arr::get($account, 'metadata', $account),
            'byok' => Arr::get($account, 'byokCredentials', []),
            'synced_at' => now()->toDateTimeString(),
        ];

        try {
            SocialMediaPlatform::create([
                'user_id'      => $user->id,
                'platform'     => $platform,
                'credentials'  => $credentials,
                'connected_at' => $connectedAt,
                        // 'expires_at'   => $expiresAt,
                'expires_at'   => now()->addYear(),
            ]);

            Log::info('Late OAuth callback stored platform', [
                'user_id' => $user->id,
                'platform' => $platform,
                'late_account_id' => $lateAccountId,
            ]);

            return redirect()->to($redirectUrl)->with('success', ucfirst($platform).' account connected successfully.');
        } catch (\Throwable $e) {
            Log::error('Late OAuth callback save failed', [
                'user_id' => $user->id,
                'platform' => $platform,
                'error' => $e->getMessage(),
            ]);
            return redirect()->to($redirectUrl)->withErrors(['error' => 'Connected but failed to save locally.']);
        }
    }
}
