<?php

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Http\Controllers\Controller;
use App\Services\LateManager;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SocialMediaPlatformController extends Controller
{
    protected LateManager $late;

    public function __construct(LateManager $late)
    {
        $this->late = $late;
    }

    public function __invoke()
    {
        
        $user = Auth::user();

        $planAiTools = is_array($user->plan_ai_tools)
            ? $user->plan_ai_tools
            : json_decode($user->plan_ai_tools, true);
        $lateUnlimited = isset($planAiTools['late_unlimited']) && $planAiTools['late_unlimited'] ? true : false;

        return view('social-media::platforms', [
            'platforms'     => PlatformEnum::all(),
            'userPlatforms' => SocialMediaPlatform::query()
                ->when(request('active') === 'on', fn($q) => $q->where('expires_at', '>', now()))
                ->when(request('inactive') === 'on', fn($q) => $q->where('expires_at', '<', now()))
                ->when(request('search'), fn($q, $search) => $q->where('credentials', 'like', "%{$search}%"))
                ->where('user_id', Auth::id())->get(),
            'lateProfile' => $user->lateProfiles->count(),
            'lateUnlimited' => $lateUnlimited
        ]);
    }

    public function disconnect(SocialMediaPlatform $platform): ?RedirectResponse
    {
        $user = Auth::user();
        $platformName = ucfirst($platform->platform ?? 'Unknown');

        try {
            if (! $user) {
                return back()->with([
                    'type' => 'error',
                    'message' => __('You must be logged in to disconnect a platform.'),
                ]);
            }

            // Read late_account_id from stored credentials
            $lateAccountId = $platform->credentials['late_account_id'] ?? null;

            if (! $lateAccountId) {
                return back()->with([
                    'type' => 'warning',
                    'message' => __("{$platformName} could not be disconnected remotely because no account id is available. Please reconnect then try again."),
                ]);
            }

            // Attempt remote disconnect by account id
            $remoteOk = $this->late->disconnectAccount($lateAccountId);

            if (! $remoteOk) {
                // remote disconnect failed — keep local record so user can retry
                return back()->with([
                    'type' => 'error',
                    'message' => __("{$platformName} could not be disconnected from remote provider. Please try again later."),
                ]);
            }

            // Remote disconnect succeeded (or 404). Now delete local record.
            $platform->delete();

            return back()->with([
                'type' => 'success',
                'message' => __("{$platformName} disconnected successfully."),
            ]);
        } catch (\Illuminate\Http\Client\RequestException $e) {
            Log::error('disconnect HTTP error', [
                'user_id' => $user?->id,
                'platform' => $platform->platform,
                'error' => $e->getMessage(),
                'response' => $e->response?->body(),
            ]);

            return back()->with([
                'type' => 'error',
                'message' => __('Network error: failed to contact Late API. Please try again later.'),
            ]);
        } catch (\Throwable $e) {
            Log::error('disconnect error', [
                'user_id' => $user?->id,
                'platform' => $platform->platform,
                'error' => $e->getMessage(),
            ]);

            return back()->with([
                'type' => 'error',
                'message' => __('Something went wrong while disconnecting the platform.'),
            ]);
        }
    }
}