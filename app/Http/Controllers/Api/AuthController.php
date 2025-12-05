<?php

namespace App\Http\Controllers\Api;

use App\Actions\EmailConfirmation;
use App\Domains\Entity\Contracts\EntityDriverInterface;
use App\Domains\Entity\Contracts\WithCreditInterface;
use App\Domains\Entity\EntityStats;
use App\Helpers\Classes\Helper;
use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetEmail;
use App\Models\Setting;
use App\Models\User;
use App\Models\Plan;
use App\Models\UserOrder;
use Carbon\Carbon;
use App\Models\Currency;
use App\Models\Gateways;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Subscription as Subscriptions;
use App\Enums\Plan\FrequencyEnum;
use App\Actions\CreateActivity;
use App\Services\GatewaySelector;
use App\Services\LateManager;
use App\Services\PaymentGateways\Contracts\CreditUpdater;
use App\Domains\Entity\Enums\EntityEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class AuthController extends Controller
{
    use CreditUpdater;
    
     protected LateManager $late;

    public function __construct(LateManager $late)
    {
        $this->late = $late;
    }
    /**
     * @OA\Post(
     *      path="/api/auth/register",
     *      operationId="register",
     *      tags={"Authentication"},
     *      summary="Register a new user",
     *      description="Registers a new user with the provided data",
     *
     *      @OA\RequestBody(
     *          required=true,
     *
     *          @OA\JsonContent(
     *              required={"name", "surname", "email", "password", "password_confirmation"},
     *
     *              @OA\Property(property="name", type="string", example="John"),
     *              @OA\Property(property="surname", type="string", example="Doe"),
     *              @OA\Property(property="email", type="string", format="email", example="john.doe@example.com"),
     *              @OA\Property(property="password", type="string", format="password", example="password123"),
     *              @OA\Property(property="password_confirmation", type="string", format="password", example="password123"),
     *              @OA\Property(property="affiliate_code", type="string", nullable=true, example="your_affiliate_code"),
     *          ),
     *      ),
     *
     *      @OA\Response(
     *          response=201,
     *          description="User registered successfully",
     *      ),
     *      @OA\Response(
     *          response=422,
     *          description="Validation error or user already exists",
     *      ),
     * )
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'     => ['required', 'string', 'max:255'],
            'surname'  => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()], 422);
        }

        $affCode = null;
        if ($request->affiliate_code !== null) {
            $affUser = User::where('affiliate_code', $request->affiliate_code)->first();
            if ($affUser !== null) {
                $affCode = $affUser->id;
            }
        }

        if (Helper::appIsDemo()) {
            $user = User::query()->create([
                'name'                    => $request->name,
                'surname'                 => $request->surname,
                'email'                   => $request->email,
                'email_confirmation_code' => Str::random(67),
                'password'                => Hash::make($request->password),
                'email_verification_code' => Str::random(67),
                'affiliate_id'            => $affCode,
                'affiliate_code'          => Str::upper(Str::random(12)),
            ]);
            EntityStats::all()->map(function ($entity) use ($user) {
                return $entity->forUser($user)->list()->each(function (EntityDriverInterface&WithCreditInterface $entity) {
                    return $entity->setDefaultCreditForDemo();
                });
            });
        } else {
            $user = User::query()->create([
                'name'                    => $request->name,
                'surname'                 => $request->surname,
                'email'                   => $request->email,
                'email_confirmation_code' => Str::random(67),
                'password'                => Hash::make($request->password),
                'email_verification_code' => Str::random(67),
                'affiliate_id'            => $affCode,
                'affiliate_code'          => Str::upper(Str::random(12)),
            ]);

            $user->updateCredits(setting('freeCreditsUponRegistration', User::getFreshCredits()));
        }

        return response()->json('OK', 200);
    }

    /**
     * @OA\Post(
     *      path="/api/auth/logout",
     *      operationId="logout",
     *      tags={"Authentication"},
     *      summary="Logout the authenticated user",
     *      description="Logs out the authenticated user and revokes the access token",
     *      security={{ "passport": {} }},
     *
     *      @OA\Response(
     *          response=200,
     *          description="Logout successful",
     *      ),
     *      @OA\Response(
     *          response=401,
     *          description="Unauthenticated",
     *      ),
     * )
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->tokens()->each(function ($token, $key) {
            $token->delete();
        });

        return response()->json(['message' => 'Logout successful'], 200);
    }

    /**
     * Send a password reset link to the given user.
     *
     * @OA\Post(
     *      path="/api/auth/forgot-password",
     *      operationId="forgotPassword",
     *      tags={"Authentication"},
     *      summary="Initiate password reset",
     *      description="Initiate the password reset process by sending an email with a reset link.",
     *
     *      @OA\RequestBody(
     *          required=true,
     *
     *          @OA\JsonContent(
     *              required={"email"},
     *
     *              @OA\Property(property="email", type="string", format="email", example="user@example.com"),
     *          ),
     *      ),
     *
     *      @OA\Response(
     *          response=200,
     *          description="Password reset link sent successfully",
     *      ),
     *      @OA\Response(
     *          response=422,
     *          description="Validation error or user not found",
     *      ),
     * )
     */
    public function sendPasswordResetMail(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()], 422);
        }

        $user = User::where('email', $request->email)->first();

        if ($user !== null) {
            $user->password_reset_code = Str::random(67);
            $user->save();

            // Dispatch the job to send the password reset email asynchronously
            dispatch(new SendPasswordResetEmail($user));

            return response()->json(['message' => __('Password reset link sent successfully')], 200);
        }

        return response()->json(['error' => __('User not found')], 422);
    }

    /**
     * Verify user's email using the provided confirmation code.
     *
     * @OA\Get(
     *      path="/api/auth/email/verify",
     *      operationId="verifyEmail",
     *      tags={"Authentication"},
     *      summary="Verify user's email",
     *      description="Verify the user's email using the provided confirmation code.",
     *
     *      @OA\Parameter(
     *          name="email_confirmation_code",
     *          in="query",
     *          required=true,
     *          description="Email confirmation code",
     *
     *          @OA\Schema(type="string"),
     *      ),
     *
     *      @OA\Response(
     *          response=200,
     *          description="Email verified successfully",
     *      ),
     *      @OA\Response(
     *          response=422,
     *          description="Validation error or user not found",
     *      ),
     * )
     */
    public function emailConfirmationMail(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email_confirmation_code' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()], 422);
        }

        $user = User::where('email_confirmation_code', $request->email_confirmation_code)->first();

        if ($user !== null) {
            $user->email_confirmation_code = null;
            $user->email_confirmed = 1;
            $user->status = 1;
            $user->save();

            return response()->json(['message' => 'Email verified successfully'], 200);
        }

        return response()->json(['error' => __('Email not found')], 422);
    }

    /**
     * Resend the confirmation email.
     *
     * @OA\Post(
     *      path="/api/auth/email/verify/resend",
     *      operationId="resendConfirmationEmail",
     *      tags={"Authentication"},
     *      summary="Resend confirmation email",
     *      description="Resend the confirmation email to the user if not already verified.",
     *
     *      @OA\RequestBody(
     *          required=true,
     *
     *          @OA\JsonContent(
     *              required={"email"},
     *
     *              @OA\Property(property="email", type="string", format="email", example="user@example.com"),
     *          ),
     *      ),
     *
     *      @OA\Response(
     *          response=200,
     *          description="Confirmation email resent successfully",
     *
     *          @OA\JsonContent(
     *              type="object",
     *              example={"message": "Confirmation email resent successfully"},
     *          ),
     *      ),
     *
     *      @OA\Response(
     *          response=403,
     *          description="Email already verified",
     *
     *          @OA\JsonContent(
     *              type="object",
     *              example={"error": "Email already verified"},
     *          ),
     *      ),
     * )
     */
    public function resend(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $request->email)->firstOrFail();

        if (! $user->isConfirmed() && ! $user->isAdmin()) {
            EmailConfirmation::forUser($user)->resend();

            return response()->json(['message' => __('Confirmation email resent successfully')], 200);
        }

        return response()->json(['error' => __('Email not found or already verified')], 403);
    }

    /**
     * Get actively supported login methods.
     *
     * @OA\Get(
     *      path="/api/auth/social-login",
     *      operationId="getSupportedLoginMethods",
     *      tags={"Authentication"},
     *      summary="Get supported login methods",
     *      description="Get actively supported login methods as a list.",
     *
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *
     *          @OA\JsonContent(
     *              type="array",
     *
     *              @OA\Items(
     *                  type="string",
     *                  example="github",
     *              ),
     *              example={"github", "google"},
     *          ),
     *      ),
     * )
     */
    public function getSupportedLoginMethods(): JsonResponse
    {
        $setting = Setting::getCache();

        $supportedLoginMethods = [];

        if ($setting->github_active) {
            $supportedLoginMethods[] = 'github';
        }

        if ($setting->twitter_active) {
            $supportedLoginMethods[] = 'twitter';
        }

        if ($setting->google_active) {
            $supportedLoginMethods[] = 'google';
        }

        if ($setting->facebook_active) {
            $supportedLoginMethods[] = 'facebook';
        }

        return response()->json($supportedLoginMethods, 200);
    }
    
    
public function registerUser(Request $request)
{
    // Validate incoming request
    $request->validate([
        'name'      => 'required|string|max:255',
        'email'     => 'required|email|max:255|unique:users,email',
        'surname'   => 'nullable|string|max:255',
        'password'  => 'required|string|min:6',
        'plan'      => 'nullable|exists:plans,id'
    ]);

    // Fetch the selected plan or default to Plan ID 1
    $plan = $request->plan ? Plan::findOrFail($request->plan) : Plan::findOrFail(1);

    
    // Ensure these are arrays (handle potential JSON stored in DB)
    $planAiTools = is_array($plan->plan_ai_tools) ? $plan->plan_ai_tools : json_decode($plan->plan_ai_tools, true);
    $planFeatures = is_array($plan->plan_features) ? $plan->plan_features : json_decode($plan->plan_features, true);
    $openAiItems = is_array($plan->open_ai_items) ? $plan->open_ai_items : json_decode($plan->open_ai_items, true);

    // Ensure we have arrays, even if they were NULL or invalid
    $planAiTools = is_array($planAiTools) ? $planAiTools : [];
    $planFeatures = is_array($planFeatures) ? $planFeatures : [];
    $openAiItems = is_array($openAiItems) ? $openAiItems : [];


    // Create user with default false values
    $user = User::create([
        'name'          => $request->name,
        'email'         => $request->email,
        'surname'       => $request->surname ?? '',
        'password'      => Hash::make($request->password),
        'affiliate_code' => Str::upper(Str::random(12)), 
        'open_ai_items' => json_encode($openAiItems),  // Store as JSON
        'plan_ai_tools' => json_encode($planAiTools),  // Store as JSON
        'plan_features' => json_encode($planFeatures), // Store as JSON
    ]);
    

        $total = $plan->price;
        $gateway = Gateways::where('is_active', 1)->first();
       
        if ($gateway) {
            
            
            $taxValue = taxToVal($plan->price, $gateway->tax);
            $total += $taxValue;
            $gatewayCode = $gateway->code;
            $tax = $taxValue;
            $taxRate = $gateway->tax;
            $status = $gateway->code . '_approved';
            // dd($status);
            
            GatewaySelector::selectGateway($gatewayCode)::subscribe($plan);
            
        }
        $currency = Currency::where('id', $gateway->currency)->first()->code;
        $settings = Setting::getCache();

        
            // Create the subscription with the customer ID, price ID, and necessary options.
            $subscription = new Subscriptions;
            $subscription->user_id = $user->id;
            $subscription->name = $plan->name;
            $subscription->stripe_id = 'FLS-' . strtoupper(Str::random(13));
            $subscription->stripe_status = $status;
            $subscription->stripe_price = 'Not Needed';
            $subscription->quantity = 1;
            $subscription->trial_ends_at = null;
            $subscription->ends_at = $plan->frequency === FrequencyEnum::LIFETIME_MONTHLY->value ? Carbon::now()->addMonths(1) : Carbon::now()->addYears(1);
            $subscription->auto_renewal = 1;
            $subscription->plan_id = $plan->id;
            $subscription->paid_with = $gatewayCode;
            $subscription->tax_rate = $taxRate;
            $subscription->tax_value = $tax;
            $subscription->total_amount = $total;
            $subscription->save();

            // save the order
            $order = new UserOrder;
            $order->order_id = $subscription->stripe_id;
            $order->plan_id = $plan->id;
            $order->user_id = $user->id;
            $order->payment_type = $gatewayCode;
            $order->price = $total;
            $order->affiliate_earnings = ($total * $settings->affiliate_commission_percentage) / 100;
            $order->status = 'Success';
            $order->country = $user->country ?? 'Unknown';
            $order->tax_rate = $taxRate;
            $order->tax_value = $tax;
            $order->save();

            self::creditIncreaseSubscribePlan($user, $plan);
            
            CreateActivity::for($user, __('Subscribed to'), $plan->name . ' ' . __('Plan'), null);
            
    return response()->json([
        'message' => 'User registered successfully!',
        'user' => $user
    ], 201);
}

public function addFeatureToUser(Request $request)
{
   
    $user = User::where('email', $request->email)->firstOrFail();

    // ---- Handle plan_ai_tools ---- //
    $userFeatures = $user->plan_ai_tools ?? [];

    if (is_string($userFeatures)) {
        $userFeatures = json_decode($userFeatures, true);
    }
    
    if (!is_array($userFeatures)) {
        $userFeatures = [];
    }
    
    // Now this will work:
    if (array_key_exists($request->feature_tag, $userFeatures)) {
        $userFeatures[$request->feature_tag] = true;
    } else {
        return response()->json([
            'message' => 'Feature does not exist in plan_ai_tools!',
            'available_features' => $userFeatures
        ], 400);
    }

    // ---- Handle entity_credits ---- //
    $entityCredits = $user->entity_credits ?? [];
    if (!is_array($entityCredits)) $entityCredits = [];

    if (!isset($entityCredits[$request->tool_name])) {
        return response()->json([
            'message' => 'Tool name does not exist in entity_credits!',
            'available_tools' => array_keys($entityCredits)
        ], 400);
    }

    if (!isset($entityCredits[$request->tool_name][$request->model_name])) {
        return response()->json([
            'message' => 'Model name does not exist under tool!',
            'available_models' => array_keys($entityCredits[$request->tool_name])
        ], 400);
    }

    $entityCredits[$request->tool_name][$request->model_name]['credit'] = $request->credit;
    $entityCredits[$request->tool_name][$request->model_name]['isUnlimited'] = $request->isUnlimited;

    // ---- Update User ---- //
    $user->update([
        'plan_ai_tools' => $userFeatures,
        'entity_credits' => $entityCredits,
    ]);

    return response()->json([
        'message' => 'Feature & credits updated successfully!',
        'updated_features' => $userFeatures,
        'updated_entity_credits' => $entityCredits
        // 'model_name' => 
    ], 200);
}

public function addTokensToUser(Request $request)
{
    // dd($request->all());
    
    // Validate the request: At least one of the two parameters must be provided
    $request->validate([
        'email'       => 'required|exists:users,email',
        'word_tokens'   => 'nullable|integer|min:0',
        'image_tokens'  => 'nullable|integer|min:0',
    ]);
    
    $user = User::where('email',$request->email)->firstOrFail();
    
    // Add the new tokens to the existing values
    if ($request->has('word_tokens')) {
        $user->remaining_words += $request->word_tokens;
    }

    if ($request->has('image_tokens')) {
        $user->remaining_images += $request->image_tokens;
    }

    // Save the updated user data
    $user->save();

    return response()->json([
        'message' => 'Tokens added successfully!',
        'updated_remaining_words' => $user->remaining_words,
        'updated_remaining_images' => $user->remaining_images,
    ], 200);
}

public function addCreditToNovita(Request $request)
{
    // Validate the request: At least one of the two parameters must be provided
    $request->validate([
        'email'       => 'required|exists:users,email',
        'credit'   => 'integer|min:0',
    ]);
    
    $user = User::where('email', $request->email)->firstOrFail();
    
    $credit = $request->credit;
   
    // Decode entity_credits if it's a string (to handle it as an array)
    $entityCredits = $user->entity_credits ?? [];
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);
    }

     // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }
    
    if(isset($entityCredits[EntityEnum::NOVITA->value])){
        $entityCredits[EntityEnum::NOVITA->value][EntityEnum::NOVITA->value]['credit'] =  $entityCredits[EntityEnum::NOVITA->value][EntityEnum::NOVITA->value]['credit'] + $credit;
    }
 
    // Update the user's entity_credits field
    $user->update([
        'entity_credits' => $entityCredits,
    ]);

    // Return a success response
    return response()->json([
        'message' => 'Novita credit added successfully!',
        'updated_entity_credits' => $entityCredits
    ], 200);
}

public function aiVideoProWithRollover(Request $request)
{
     $email = $request->query('email'); 

    if (!$email) {
        return response()->json([
            'message' => 'Email is required.',
        ], 422);
    }

    $user = User::where('email', $email)->first();

    if (!$user) {
        return response()->json([
            'message' => 'The selected email is invalid.',
        ], 422);
    }

    $planAiTools = is_array($user->plan_ai_tools)
        ? $user->plan_ai_tools
        : json_decode($user->plan_ai_tools, true);

    // Ensure it's an array
    $planAiTools = $planAiTools ?? [];

     // Add or update ai_video_pro to true
    if (!isset($planAiTools['ai_video_pro']) || $planAiTools['ai_video_pro'] === false) {
        $planAiTools['ai_video_pro'] = true;
    }
    
    // Decode entity_credits if it's a string (to handle it as an array)
    $entityCredits = $user->entity_credits ?? [];
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);
    }

     // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }
    $model = "fal_ai";
    // Tools and how much to add
    $creditsToAdd = [
        'veo3-fast' => 5,
        'luma-dream-machine' => 10,
        'kling' => 10,
        'klingImage' => 10,
        'minimax' => 10,
    ];

    foreach ($creditsToAdd as $tool => $amount) {
        if (isset($entityCredits[$model][$tool])) {
            $entityCredits[$model][$tool]['credit'] += $amount;
        } 
    }

    $user->update([
        'plan_ai_tools' => $planAiTools,
        'entity_credits' => $entityCredits,
    ]);
    
    return response()->json([
        'message' => 'AI Video Pro added successfully!',
        'entityCredits' => $entityCredits
    ]);
}
public function aiVideoProNoRollover(Request $request)
{
      $email = $request->query('email'); 

    if (!$email) {
        return response()->json([
            'message' => 'Email is required.',
        ], 422);
    }

    $user = User::where('email', $email)->first();

    if (!$user) {
        return response()->json([
            'message' => 'The selected email is invalid.',
        ], 422);
    }

    $planAiTools = is_array($user->plan_ai_tools)
        ? $user->plan_ai_tools
        : json_decode($user->plan_ai_tools, true);

    // Ensure it's an array
    $planAiTools = $planAiTools ?? [];

     // Add or update ai_video_pro to true
    if (!isset($planAiTools['ai_video_pro']) || $planAiTools['ai_video_pro'] === false) {
        $planAiTools['ai_video_pro'] = true;
    }
    
    // Decode entity_credits if it's a string (to handle it as an array)
    $entityCredits = $user->entity_credits ?? [];
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);
    }

     // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }
    $model = "fal_ai";
    // Tools and how much to add
    $creditsToAdd = [
        'veo3-fast' => 5,
        'luma-dream-machine' => 10,
        'kling' => 10,
        'klingImage' => 10,
        'minimax' => 10,
    ];

    foreach ($creditsToAdd as $tool => $amount) {
        if (isset($entityCredits[$model][$tool])) {
            $entityCredits[$model][$tool]['credit'] = $amount;
        } 
    }

    $user->update([
        'plan_ai_tools' => $planAiTools,
        'entity_credits' => $entityCredits,
    ]);
    
    return response()->json([
        'message' => 'AI Video Pro added successfully!',
        'entityCredits' => $entityCredits
    ]);
}

public function aiVideoProWithRolloverWithoutVeo(Request $request)
{
     $email = $request->query('email'); 

    if (!$email) {
        return response()->json([
            'message' => 'Email is required.',
        ], 422);
    }

    $user = User::where('email', $email)->first();

    if (!$user) {
        return response()->json([
            'message' => 'The selected email is invalid.',
        ], 422);
    }

    $planAiTools = is_array($user->plan_ai_tools)
        ? $user->plan_ai_tools
        : json_decode($user->plan_ai_tools, true);

    // Ensure it's an array
    $planAiTools = $planAiTools ?? [];

     // Add or update ai_video_pro to true
    if (!isset($planAiTools['ai_video_pro']) || $planAiTools['ai_video_pro'] === false) {
        $planAiTools['ai_video_pro'] = true;
    }
    
    // Decode entity_credits if it's a string (to handle it as an array)
    $entityCredits = $user->entity_credits ?? [];
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);
    }

     // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }
    $model = "fal_ai";
    // Tools and how much to add
    $creditsToAdd = [
        'veo3-fast' => 0,
        'luma-dream-machine' => 5,
        'kling' => 5,
        'klingImage' => 5,
        'minimax' => 5,
    ];

    foreach ($creditsToAdd as $tool => $amount) {
        if (isset($entityCredits[$model][$tool])) {

            if($tool == 'veo3-fast') {
                $entityCredits[$model][$tool]['credit'] = $amount;
            }else{
                $entityCredits[$model][$tool]['credit'] += $amount;
            }
        } 
    }

    $user->update([
        'plan_ai_tools' => $planAiTools,
        'entity_credits' => $entityCredits,
    ]);
    
    return response()->json([
        'message' => 'AI Video Pro added successfully!',
        'entityCredits' => $entityCredits
    ]);
}

public function updateEntityCreditsToUnlimited(Request $request)
{
   
    // Find the user
    $user = User::where('email', $request->email)->firstOrFail();

    // Decode entity_credits if it's a string (to handle it as an array)
    $entityCredits = $user->entity_credits ?? [];
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);
    }

    // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }

    $skipModel = [
        'novita',
        'stable_diffusion'
    ];

    $subModel = [
        'dall-e-3',
        'veo3-fast',
        'luma-dream-machine',
        'kling',
        'klingImage',
        'minimax',
    ];
    $model = ['midjourney'];

    // Iterate over all tool names in entity_credits and set isUnlimited to true for all models
    foreach ($entityCredits as $toolName => $models) {
        if(in_array($toolName, $skipModel)){
            continue;
        }
        foreach ($models as $modelName => $modelData) {
            if(in_array($modelName, $subModel)){
                continue;
            }
            if ($entityCredits[$toolName][$modelName]['credit'] > 0 && $entityCredits[$toolName][$modelName]['isUnlimited'] == false) 
            {
                $entityCredits[$toolName][$modelName]['isUnlimited'] = true;
            }else if (in_array($modelName, $model)){
                $entityCredits[$toolName][$modelName]['isUnlimited'] = true;
            }
        }
    }

    // Update the user's entity_credits field
    $user->update([
        'entity_credits' => $entityCredits,
    ]);

    // Return a success response
    return response()->json([
        'message' => 'All models updated to isUnlimited true successfully!',
        'updated_entity_credits' => $entityCredits
    ], 200);
}


public function updateTextModelsToUnlimited(Request $request)
{
    // Validate the request
    $request->validate([
        'email' => 'required|exists:users,email',
    ]);

    // Find the user
    $user = User::where('email', $request->email)->firstOrFail();

    // Get the entity_credits and ensure it's an array
    $entityCredits = $user->entity_credits;

    // If it's a string, decode it to an array
    if (is_string($entityCredits)) {
        $entityCredits = json_decode($entityCredits, true);

        // If json_decode fails, fallback to an empty array
        if (json_last_error() !== JSON_ERROR_NONE) {
            $entityCredits = [];
        }
    }

    // Ensure it's an array
    if (!is_array($entityCredits)) {
        $entityCredits = [];
    }

    // Define the list of text-based models that should have `isUnlimited` set to true
    $textModels = [
        'davinci-002',
        'o1-preview',
        'o1-mini',
        'o3-mini',
        'text-embedding-004',
        'gemini-1__5-pro-latest',
        'gemini-pro',
        'gpt-4__5-preview',
        'plagiarismcheck',
        'text-davinci-003',
        'gpt-3__5-turbo-16k',
        'gpt-3__5-turbo',
        'gpt-3.5-turbo-16k',
        'gpt-3__5-turbo-0125',
        'gpt-3.5-turbo',
        'gpt-3__5-turbo-1106',
        'gpt-3.5-turbo-0125',
        'gpt-3.5-turbo-1106',
        'gpt-4',
        'gpt-4-turbo',
        'gpt-4-1106-preview',
        'gpt-4-0125-preview',
        'gpt-4-vision-preview',
        'gpt-4o',
        'gpt-4o-mini',
        'text-embedding-ada-002',
        'text-embedding-3-small',
        'text-embedding-3-large',
        'whisper-1',
        'tts-1',
        'tts-1-hd',
        'claude-3-5-sonnet-20240620',
        'claude-3-7-sonnet-20250219',
        'claude-3-haiku-20241022',
        'claude-3-5-sonnet-20241022',
        'claude-3-sonnet-20240229',
        'claude-2__1',
        'claude-2__0',
        'claude-3-opus-20240229',
        'claude-3-haiku-20240307',
        'claude-2.1',
        'claude-2.0',
        'voyage-2',
        'voyage-large-2',
        'voyage-code-2',
        'gemini-1.5-pro-latest',
        'gemini-pro',
        'gemini-1.5-flash',
        'gemini-pro-vision',
        'deepseek-chat',
        'deepseek-reasoner',
        'davinci-002',
        'azure',
        'speechify',
        'serper',
        'perplexity',
        'x_ai/grok-2-1212',
        'grok-2-1212',
        'x_ai/grok-2-vision-1212',
        'grok-2-vision-1212',
        'anthropic/claude-3-5-haiku-20241022',
        'anthropic/claude-3-5-haiku-20241022:beta',
        'anthropic/claude-3-5-haiku',
        'anthropic/claude-3-5-haiku:beta',
        'neversleep/llama-3__1-lumimaid-70b',
        'anthracite-org/magnum-v4-72b',
        'x-ai/grok-beta',
        'mistralai/ministral-8b',
        'mistralai/ministral-3b',
        'qwen/qwen-2__5-7b-instruct',
        'nvidia/llama-3__1-nemotron-70b-instruct',
        'inflection/inflection-3-pi',
        'inflection/inflection-3-productivity',
        'liquid/lfm-40b:free',
        'liquid/lfm-40b',
        'thedrummer/rocinante-12b',
        'eva-unit-01/eva-qwen-2__5-14b',
        'anthracite-org/magnum-v2-72b',
        'meta-llama/llama-3__2-3b-instruct:free',
        'meta-llama/llama-3__2-1b-instruct:free',
        'meta-llama/llama-3__2-3b-instruct',
        'meta-llama/llama-3__2-1b-instruct',
        'perplexity/llama-3__1-sonar-huge-128k-online',
        'perplexity/llama-3__1-sonar-large-128k-online',
        'perplexity/llama-3__1-sonar-large-128k-chat',
        'perplexity/llama-3__1-sonar-small-128k-online',
        'perplexity/llama-3__1-sonar-small-128k-chat'
    ];

    //Ignore
    $creditsToIgnore = [
        'veo3-fast',
        'luma-dream-machine',
        'kling',
        'klingImage',
        'minimax',
    ];
    // Iterate through all tool names in entity_credits and set `isUnlimited` for text-based models
    foreach ($entityCredits as $toolName => $models) {
        foreach ($models as $modelName => $modelData) {
        
            if (in_array($modelName, $creditsToIgnore)) {
                continue;
            }
            if (in_array(strtolower($modelName), $textModels)) 
            {
                if ($entityCredits[$toolName][$modelName]['credit'] > 0 && $entityCredits[$toolName][$modelName]['isUnlimited'] == false) 
                {
                    $entityCredits[$toolName][$modelName]['isUnlimited'] = true;
                }
            }
        }
    }

    // Update the user's entity_credits with the new data
    $user->update([
        'entity_credits' => $entityCredits
    ]);

    // Return a success response
    return response()->json([
        'message' => 'Text models updated to isUnlimited true successfully!',
        'updated_entity_credits' => $entityCredits
    ], 200);
}

    public function ensureVeo3Fast(Request $request)
    {
        // ---- Input parsing ----
        $emailsParam = $request->input('emails', $request->query('emails'));
        if (is_string($emailsParam)) {
            $emails = array_filter(array_map(fn ($e) => trim(mb_strtolower($e)), explode(',', $emailsParam)));
        } elseif (is_array($emailsParam)) {
            $emails = array_values(array_filter(array_map(fn ($e) => trim(mb_strtolower((string)$e)), $emailsParam)));
        } else {
            $emails = [];
        }

        if (empty($emails)) {
            throw ValidationException::withMessages([
                'emails' => ['Provide one or more emails (CSV string or array).'],
            ]);
        }

        $invalid = [];
        $emails = array_values(array_filter($emails, function ($e) use (&$invalid) {
            $ok = filter_var($e, FILTER_VALIDATE_EMAIL);
            if (!$ok) $invalid[] = $e;
            return $ok;
        }));

        if (empty($emails)) {
            return response()->json([
                'updated' => [], 'skipped' => [], 'not_found' => [],
                'invalid' => $invalid, 'errors' => [],
                'message' => 'No valid emails to process.',
            ], 422);
        }

        // ---- Work sets ----
        $updated = [];
        $skipped = [];
        $notFound = [];
        $errors  = [];

        // Prefetch users case-insensitively
        $users = User::whereIn(DB::raw('LOWER(email)'), $emails)->get()
            ->keyBy(fn ($u) => mb_strtolower($u->email));

        foreach ($emails as $email) {
            if (!isset($users[$email])) {
                $notFound[] = $email;
                continue;
            }
            $user = $users[$email];

            try {
                DB::transaction(function () use ($user, &$updated) {
                    // Lock row
                    $locked = User::where('id', $user->id)
                        ->lockForUpdate()
                        ->first(['id','email','entity_credits']);

                    // Read RAW DB value to bypass accessors/casts
                    $raw = $locked->getRawOriginal('entity_credits');

                    // Safe decode
                    $credits = [];
                    if (is_string($raw) && $raw !== '') {
                        $tmp = json_decode($raw, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($tmp)) {
                            $credits = $tmp;
                        }
                    }

                    // Prefer fal_ai container if present, else root
                    $containerKey = (array_key_exists('fal_ai', $credits) && is_array($credits['fal_ai']))
                        ? 'fal_ai'
                        : null;

                    if ($containerKey) {
                        $target = &$credits['fal_ai'];
                    } else {
                        $target = &$credits;
                    }

                    // Ensure veo3-fast exists, and reset credits to 4
                    $target['veo3-fast'] = [
                        'isUnlimited' => false,
                        'credit'      => 4,
                    ];

                    // Save via query builder (bypass mutators)
                    DB::table('users')
                        ->where('id', $locked->id)
                        ->update([
                            'entity_credits' => json_encode($credits, JSON_UNESCAPED_UNICODE)
                        ]);

                    $updated[] = mb_strtolower($locked->email);
                }, 3);
            } catch (\Throwable $e) {
                $errors[$email] = 'Update failed: '.$e->getMessage();
            }
        }

        return response()->json([
            'updated'   => array_values(array_unique($updated)),
            'skipped'   => array_values(array_unique($skipped)),
            'not_found' => array_values(array_unique($notFound)),
            'invalid'   => array_values(array_unique($invalid)),
            'errors'    => (object) $errors,
            'message'   => sprintf(
                'Processed %d email(s): %d updated, %d skipped, %d not found, %d invalid, %d errors.',
                count($emails), count($updated), count($skipped),
                count($notFound), count($invalid), count($errors)
            ),
        ]);
    }


    public function gptData(Request $request)
    {
        // ---- Input parsing ----
        $credit = $request->input('credit', $request->query('credit')) ?? 2000;

        $emailsParam = $request->input('emails', $request->query('emails'));

        if (is_string($emailsParam)) {
            $emails = array_filter(array_map(fn ($e) => trim(mb_strtolower($e)), explode(',', $emailsParam)));
        } elseif (is_array($emailsParam)) {
            $emails = array_values(array_filter(array_map(fn ($e) => trim(mb_strtolower((string)$e)), $emailsParam)));
        } else {
            $emails = [];
        }

        if (empty($emails)) {
            throw ValidationException::withMessages([
                'emails' => ['Provide one or more emails (CSV string or array).'],
            ]);
        }

        $invalid = [];
        $emails = array_values(array_filter($emails, function ($e) use (&$invalid) {
            $ok = filter_var($e, FILTER_VALIDATE_EMAIL);
            if (!$ok) $invalid[] = $e;
            return $ok;
        }));

        if (empty($emails)) {
            return response()->json([
                'updated' => [], 'skipped' => [], 'not_found' => [],
                'invalid' => $invalid, 'errors' => [],
                'message' => 'No valid emails to process.',
            ], 422);
        }

        // ---- Work sets ----
        $updated = [];
        $skipped = [];
        $notFound = [];
        $errors  = [];

        // Prefetch users case-insensitively
        $users = User::whereIn(DB::raw('LOWER(email)'), $emails)->get()
            ->keyBy(fn ($u) => mb_strtolower($u->email));

        foreach ($emails as $email) {
            if (!isset($users[$email])) {
                $notFound[] = $email;
                continue;
            }
            $user = $users[$email];

            try {
                DB::transaction(function () use ($user, &$updated,$credit) {
                    // Lock row
                    $locked = User::where('id', $user->id)
                        ->lockForUpdate()
                        ->first(['id','email','entity_credits']);

                    // Read RAW DB value to bypass accessors/casts
                    $raw = $locked->getRawOriginal('entity_credits');

                    // Safe decode
                    $credits = [];
                    if (is_string($raw) && $raw !== '') {
                        $tmp = json_decode($raw, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($tmp)) {
                            $credits = $tmp;
                        }
                    }

                    // Prefer openai container if present, else root
                    $containerKey = (array_key_exists('openai', $credits) && is_array($credits['openai']))
                        ? 'openai'
                        : null;

                    if ($containerKey) {
                        $target = &$credits['openai'];
                    } else {
                        $target = &$credits;
                    }

                    // Ensure gpt-5-chat-latest exists, and reset credits to 4
                    $target['gpt-5-chat-latest'] = [
                        'isUnlimited' => false,
                        'credit'      => (int) $credit,
                    ];

                    // Save via query builder (bypass mutators)
                    DB::table('users')
                        ->where('id', $locked->id)
                        ->update([
                            'entity_credits' => json_encode($credits, JSON_UNESCAPED_UNICODE)
                        ]);

                    $updated[] = mb_strtolower($locked->email);
                }, 3);
            } catch (\Throwable $e) {
                $errors[$email] = 'Update failed: '.$e->getMessage();
            }
        }

        return response()->json([
            'updated'   => array_values(array_unique($updated)),
            'skipped'   => array_values(array_unique($skipped)),
            'not_found' => array_values(array_unique($notFound)),
            'invalid'   => array_values(array_unique($invalid)),
            'errors'    => (object) $errors,
            'message'   => sprintf(
                'Processed %d email(s): %d updated, %d skipped, %d not found, %d invalid, %d errors.',
                count($emails), count($updated), count($skipped),
                count($notFound), count($invalid), count($errors)
            ),
        ]);
    }

    public function geminiCredit(Request $request)
    {
        // ---- Input parsing ----
        $credit = $request->input('credit', $request->query('credit')) ?? 2000;

        $emailsParam = $request->input('emails', $request->query('emails'));

        if (is_string($emailsParam)) {
            $emails = array_filter(array_map(fn ($e) => trim(mb_strtolower($e)), explode(',', $emailsParam)));
        } elseif (is_array($emailsParam)) {
            $emails = array_values(array_filter(array_map(fn ($e) => trim(mb_strtolower((string)$e)), $emailsParam)));
        } else {
            $emails = [];
        }

        if (empty($emails)) {
            throw ValidationException::withMessages([
                'emails' => ['Provide one or more emails (CSV string or array).'],
            ]);
        }

        $invalid = [];
        $emails = array_values(array_filter($emails, function ($e) use (&$invalid) {
            $ok = filter_var($e, FILTER_VALIDATE_EMAIL);
            if (!$ok) $invalid[] = $e;
            return $ok;
        }));

        if (empty($emails)) {
            return response()->json([
                'updated' => [], 'skipped' => [], 'not_found' => [],
                'invalid' => $invalid, 'errors' => [],
                'message' => 'No valid emails to process.',
            ], 422);
        }

        // ---- Work sets ----
        $updated = [];
        $skipped = [];
        $notFound = [];
        $errors  = [];

        // Prefetch users case-insensitively
        $users = User::whereIn(DB::raw('LOWER(email)'), $emails)->get()
            ->keyBy(fn ($u) => mb_strtolower($u->email));

        foreach ($emails as $email) {
            if (!isset($users[$email])) {
                $notFound[] = $email;
                continue;
            }
            $user = $users[$email];

            try {
                DB::transaction(function () use ($user, &$updated,$credit) {
                    // Lock row
                    $locked = User::where('id', $user->id)
                        ->lockForUpdate()
                        ->first(['id','email','entity_credits']);

                    // Read RAW DB value to bypass accessors/casts
                    $raw = $locked->getRawOriginal('entity_credits');

                    // Safe decode
                    $credits = [];
                    if (is_string($raw) && $raw !== '') {
                        $tmp = json_decode($raw, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($tmp)) {
                            $credits = $tmp;
                        }
                    }

                    // Prefer gemini container if present, else root
                    $containerKey = (array_key_exists('gemini', $credits) && is_array($credits['gemini']))
                        ? 'gemini'
                        : null;

                    if ($containerKey) {
                        $target = &$credits['gemini'];
                    } else {
                        $target = &$credits;
                    }

                    // Ensure gpt-5-chat-latest exists, and reset credits to 4
                    $target['gemini-2.5-pro'] = [
                        'isUnlimited' => false,
                        'credit'      => (int) $credit,
                    ];

                    // Save via query builder (bypass mutators)
                    DB::table('users')
                        ->where('id', $locked->id)
                        ->update([
                            'entity_credits' => json_encode($credits, JSON_UNESCAPED_UNICODE)
                        ]);

                    $updated[] = mb_strtolower($locked->email);
                }, 3);
            } catch (\Throwable $e) {
                $errors[$email] = 'Update failed: '.$e->getMessage();
            }
        }

        return response()->json([
            'updated'   => array_values(array_unique($updated)),
            'skipped'   => array_values(array_unique($skipped)),
            'not_found' => array_values(array_unique($notFound)),
            'invalid'   => array_values(array_unique($invalid)),
            'errors'    => (object) $errors,
            'message'   => sprintf(
                'Processed %d email(s): %d updated, %d skipped, %d not found, %d invalid, %d errors.',
                count($emails), count($updated), count($skipped),
                count($notFound), count($invalid), count($errors)
            ),
        ]);
    }

    public function deleteZeroUsers()
    {
        try {
            $deletedIds = DB::transaction(function () {
                // Lock rows to prevent other processes from deleting same records
                $ids = DB::table('users')
                    ->where('remaining_words', 0)
                    ->where('remaining_images', 0)
                    ->where('type', 'user')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->take(10)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    return [];
                }

                // Delete selected users
                DB::table('users')->whereIn('id', $ids)->delete();

                return $ids->toArray();
            }, 5); // Retry up to 5 times if deadlocked

            return response()->json([
                'status' => 'success',
                'deleted_count' => count($deletedIds),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete users: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function addSocialMedia(Request $request)
    {
        return $this->updateSocialMediaExtension($request);
    }

    public function addSocialMediaToUser(Request $request)
    {
        return $this->updateSocialMediaExtension($request);
    }


    private function updateSocialMediaExtension(Request $request)
    {
        $email = $request->query('email'); 
        $unlimited = $request->has('unlimited') && $request->query('unlimited') === '1';

        if (!$email) {
            return response()->json([
                'message' => 'Email is required.',
            ], 422);
        }

        $user = User::where('email', $email)->first();

        if (!$user) {
            return response()->json([
                'message' => 'The selected email is invalid.',
            ], 422);
        }

        $planAiTools = is_array($user->plan_ai_tools)
            ? $user->plan_ai_tools
            : json_decode($user->plan_ai_tools, true);

        // Ensure it's an array
        $planAiTools = $planAiTools ?? [];

        // Add or update social_media_extension to true
        if (!isset($planAiTools['social_media_extension']) || $planAiTools['social_media_extension'] === false) {
            $planAiTools['social_media_extension'] = true;
        }

        $planAiTools['late_unlimited'] = $unlimited;

        $user->update([
            'plan_ai_tools' => $planAiTools,
        ]);
        
        return response()->json([
            'message' => 'Social Media Extension added successfully!',
        ]);
    }
    public function ensureProfile(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        // Find existing user
        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found for given email.',
            ], 404);
        }

        // Create Late profile if missing
        $profileId = $this->late->ensureProfile($user);

        if (! $profileId) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create Late profile.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'email' => $user->email,
            'late_profile_id' => $profileId,
        ]);
    }
}
