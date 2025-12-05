<?php

namespace App\Extensions\SocialMedia\System\Helpers;

use App\Extensions\SocialMedia\System\Services\FileSplitService;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Psr\Http\Message\RequestInterface;
class Linkedin
{
    protected $config = [];

    public function __construct(?array $config = null, protected ?string $accessToken = null)
    {
        $this->config = $config ?? config('social-media.linkedin');

        $this->config = array_merge($this->config, [
            'app_id'     => setting('LINKEDIN_APP_ID'),
            'app_secret' => setting('LINKEDIN_APP_SECRET'),
        ]);

        $this->config['redirect_uri'] = url($this->config['redirect_uri']);

    }

    private function apiUrl(string $endpoint, array $params = [], bool $isBaseUrl = false)
    {
        $apiUrl = $isBaseUrl ? $this->config['base_url'] : $this->config['api_url'];

        if (str_starts_with($endpoint, '/')) {
            $endpoint = substr($endpoint, 1);
        }

        $v = $this->config['api_version'] ?? null;
        $versionedUrlWithEndpoint = $apiUrl . '/' . (! $isBaseUrl && $v ? ($v . '/') : '') . $endpoint;

        if (count($params)) {
            $versionedUrlWithEndpoint .= '?' . http_build_query($params);
        }

        return $versionedUrlWithEndpoint;
    }

    public function setToken(string $bearerToken)
    {
        $this->accessToken = $bearerToken;

        return $this;
    }

    public static function authRedirect(array $scopes = []): RedirectResponse
    {
        $linkedin = new static;
        $linkedin->config['scopes'] = $scopes ?? config('platform.linkedin.scopes', []);
        $scopes = collect($linkedin->config['scopes'])->join(' ');

        $apiUrl = $linkedin->apiUrl('oauth/v2/authorization', [
            'response_type' => 'code',
            'client_id'     => $linkedin->config['app_id'],
            'redirect_uri'  => $linkedin->config['redirect_uri'],
            // 'state' => '',
            'scope' => $scopes,
        ], true);

        return redirect($apiUrl);
    }

    public function getAccessToken(string $code): \Illuminate\Http\Client\Response
    {
        $apiUrl = $this->apiUrl('oauth/v2/accessToken', [
            'code'          => $code,
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->config['app_id'],
            'client_secret' => $this->config['app_secret'],
            'redirect_uri'  => $this->config['redirect_uri'],
        ], true);

        return Http::post($apiUrl);
    }

    public function refreshAccessToken($refreshToken = null): \Illuminate\Http\Client\Response
    {
        $apiUrl = $this->apiUrl('oauth/v2/accessToken', [
            'refresh_token' => $refreshToken,
            'grant_type'    => 'refresh_token',
            'client_id'     => $this->config['app_id'],
            'client_secret' => $this->config['app_secret'],
        ], true);

        return Http::post($apiUrl);
    }

    public function getAccountInfo()
    {
        $apiUrl = $this->apiUrl('v2/userinfo');

        return Http::withToken($this->accessToken)->get($apiUrl);
    }

    public function publishText(string $userId, string $text): \Illuminate\Http\Client\Response
    {
        $post = [
            'author'       => "urn:li:person:{$userId}",
            'commentary'   => $text,
            'visibility'   => config('platform.linkedin.options.visibility', 'PUBLIC'),
            'distribution' => [
                'feedDistribution'               => config('platform.linkedin.options.feedDistribution', 'MAIN_FEED'),
                'targetEntities'                 => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState'            => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        $response = $this->apiClient()->post($this->apiUrl('rest/posts'), $post);

        return $response;
    }

    public function publishImage(string $userId, array $images, string $text): \Illuminate\Http\Client\Response
    {
        $uploadedMedia = collect();

        foreach ($images as $imagePath) {
            // 1) Initialize upload
            $initRes = $this->apiClient()
                ->post($this->apiUrl('rest/images', ['action' => 'initializeUpload']), [
                    'initializeUploadRequest' => [
                        'owner' => "urn:li:person:{$userId}",
                    ],
                ]);

            if (!$initRes->successful()) {
                throw new \RuntimeException('LinkedIn initializeUpload failed: ' . $initRes->status() . ' ' . $initRes->body());
            }

            $container = data_get($initRes->json(), 'value');
            $uploadUrl = data_get($container, 'uploadUrl');
            $imageUrn  = data_get($container, 'image');

            if (!$uploadUrl || !$imageUrn) {
                throw new \UnexpectedValueException('Invalid initializeUpload response: ' . json_encode($initRes->json()));
            }

            // ---- 2) Fetch image bytes (URL / data-uri / storage / local) ----
            // tiny closure for mime guess when server/FS doesn't provide it
            $guessMime = static function (string $name, string $default = 'application/octet-stream'): string {
                $path = parse_url($name, PHP_URL_PATH) ?? $name;
                $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                return match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png'         => 'image/png',
                    'gif'         => 'image/gif',
                    'webp'        => 'image/webp',
                    'bmp'         => 'image/bmp',
                    'svg'         => 'image/svg+xml',
                    default       => $default,
                };
            };

            $bytes = null;
            $mime  = 'application/octet-stream';

            // A) If there's an http(s) URL anywhere in the string, use it
            if (preg_match('#https?://[^\s]+#i', $imagePath, $m)) {
                $url  = $m[0];
                $resp = \Illuminate\Support\Facades\Http::timeout(20)->get($url);
                if (!$resp->successful()) {
                    throw new \RuntimeException("Cannot fetch remote image: {$url} (HTTP {$resp->status()})");
                }
                $bytes = $resp->body();
                $mime  = $resp->header('Content-Type') ?: $guessMime($url);
            }
            // B) data URI like data:image/png;base64,xxxx
            elseif (\Illuminate\Support\Str::startsWith($imagePath, 'data:')) {
                if (!preg_match('#^data:(.*?);base64,(.*)$#', $imagePath, $mm)) {
                    throw new \RuntimeException('Invalid data URI for image.');
                }
                $mime  = $mm[1] ?: 'application/octet-stream';
                $bytes = base64_decode($mm[2], true);
                if ($bytes === false) {
                    throw new \RuntimeException('Failed to decode data URI.');
                }
            }
            // C) Laravel storage path
            elseif (\Illuminate\Support\Facades\Storage::exists($imagePath)) {
                $bytes = \Illuminate\Support\Facades\Storage::get($imagePath);
                $mime  = \Illuminate\Support\Facades\Storage::mimeType($imagePath) ?: $guessMime($imagePath);
            }
            // D) Plain filesystem path
            elseif (is_file($imagePath) && is_readable($imagePath)) {
                $bytes = file_get_contents($imagePath);
                if ($bytes === false) {
                    throw new \RuntimeException("Cannot read local image: {$imagePath}");
                }
                $mime = @mime_content_type($imagePath) ?: $guessMime($imagePath);
            }
            // E) Nothing matched
            else {
                throw new \RuntimeException("Image not found or unreadable: {$imagePath}");
            }

            // ---- 3) Upload raw bytes to LinkedIn presigned URL ----
            $uploadRes = \Illuminate\Support\Facades\Http::withHeaders([
                    'Content-Type' => $mime,
                ])
                ->withBody($bytes, $mime)
                ->put($uploadUrl);

            if (!$uploadRes->successful()) {
                throw new \RuntimeException('Image upload failed: ' . $uploadRes->status() . ' ' . $uploadRes->body());
            }

            $uploadedMedia->push(['image' => $imageUrn]);
        }

        if ($uploadedMedia->isEmpty()) {
            throw new \RuntimeException('No images were uploaded successfully.');
        }

        // 4) Build media object
        $postImages = $uploadedMedia->map(fn ($i) => ['id' => $i['image']])->values()->all();

        $attachMediaObj = count($postImages) > 1
            ? ['content' => ['multiImage' => ['images' => $postImages]]]
            : ['content' => ['media' => $postImages[0]]];

        // 5) Final post payload
        $post = [
            'author'                   => "urn:li:person:{$userId}",
            'commentary'               => $text,
            'visibility'               => config('platform.linkedin.options.visibility', 'PUBLIC'),
            'distribution'             => [
                'feedDistribution'               => config('platform.linkedin.options.feedDistribution', 'MAIN_FEED'),
                'targetEntities'                 => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState'            => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
            ...$attachMediaObj,
        ];

        // 6) Create the post
        return $this->apiClient()->post($this->apiUrl('rest/posts'), $post);
    }

    /**
     * Publish a video on LinkedIn.
     *
     * @param  string  $userId  the id of the user who will publish the post
     * @param  string  $videoPath  the path to the video file that will be uploaded
     * @param  string  $text  the text that will be used as the caption for the post
     *
     * @throws Exception
     */
    public function publishVideo(string $userId, string $videoPath, string $text): \Illuminate\Http\Client\Response
    {
        // First, we need to check if the file exists.
        throw_unless(Storage::exists($videoPath), "File not found: $videoPath");

        // Get the size of the video.
        $mediaFileSize = Storage::size($videoPath);
        $mediaName = basename($videoPath);

        $mediaContainerData = [
            'mediaLibraryMetadata' => [
                'owner'     => "urn:li:person:{$userId}",
                'assetName' => $mediaName,
            ],
            'initializeUploadRequest' => [
                'owner'           => "urn:li:person:{$userId}",
                'fileSizeBytes'   => $mediaFileSize,
                'uploadCaptions'  => false,
                'uploadThumbnail' => false,
            ],
        ];

        // Initialize the video upload.
        $mediaContainerRes = $this->apiClient()
            ->asJson()
            ->post($this->apiUrl('rest/videos', ['action' => 'initializeUpload']), $mediaContainerData);

        // Check if the initialization was successful.
        if ($mediaContainerRes->failed()) {
            return $mediaContainerRes;
        }

        // Get the video container.
        $mediaContainer = $mediaContainerRes->json('value');

        $videoSplitService = new FileSplitService($videoPath, 4);

        // break the video into its max size 4mb then upload each chunks
        $videoChunks = $videoSplitService->splitAndUpload();

        $uploadedParts = [];
        foreach ($videoChunks as $key => $chunk) {

            // 1. Get the upload url.
            $uploadUrl = $mediaContainer['uploadInstructions'][$key]['uploadUrl'];

            // 2. option for uploading the video with the chunks
            $fileContent = file_get_contents($chunk);
            $uploadMediaRes = Http::withHeaders([
                'Content-Type' => 'application/octet-stream',
            ])
                ->withBody($fileContent, 'application/octet-stream')
                ->put($uploadUrl);

            // Get the video id and the ETag.
            $videoId = $mediaContainer['video'];
            $eTag = $uploadMediaRes->headers()['ETag'] ?? [];
            array_push($uploadedParts, ...$eTag);
        }

        $finalizeMediaData = [
            'finalizeUploadRequest' => [
                'video'           => $videoId,
                'uploadToken'     => '',
                'uploadedPartIds' => $uploadedParts,
            ],
        ];

        // Finalize the video upload.
        $this->apiClient()->asJson()
            ->post($this->apiUrl('rest/videos', ['action' => 'finalizeUpload']), $finalizeMediaData)
            ->throw();

        // Get the status of the video.
        $videoStatus = $this->apiClient()->get($this->apiUrl('rest/videos/' . urlencode($videoId)))->throw();

        // throw and exception if the video status is processing failed
        throw_if(
            $videoStatus->json('status') == 'PROCESSING_FAILED ',
            new Exception('Video processing failed. Reason: ' . $videoStatus->json('processingFailureReason' ?? 'unknown'))
        );

        // check if video status is processed for 10 times
        $isVideoAllowed = false;
        $maxAttempts = 10;
        $attempt = 0;
        $delay = 2;
        while (! $isVideoAllowed && $attempt < $maxAttempts) {
            $videoStatus = $this->apiClient()->get($this->apiUrl('rest/videos/' . urlencode($videoId)))->throw();

            if ($videoStatus->json('status') == 'AVAILABLE') {
                $isVideoAllowed = true;

                break;
            }

            $attempt++;
            sleep($delay);
        }

        // Create the post.
        $post = [
            'author'       => "urn:li:person:{$userId}",
            'commentary'   => $text,
            'visibility'   => config('platform.linkedin.options.visibility', 'PUBLIC'),
            'distribution' => [
                'feedDistribution'               => config('platform.linkedin.options.feedDistribution', 'MAIN_FEED'),
                'targetEntities'                 => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState'            => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
            'content'                   => [
                'media' => [
                    'id' => $videoId,
                ],
            ],
        ];

        $videoSplitService->cleanup();

        return $this->apiClient()->post($this->apiUrl('rest/posts'), $post)->throw();

    }

    // analytics
    public function getPostAnalytics(string $urn): \Illuminate\Http\Client\Response
    {
        $urn = urlencode($urn);
        $apiUrl = $this->apiUrl("rest/socialMetadata/{$urn}");

        return $this->apiClient()->get($apiUrl);
    }

    public function getVideo(string $urn): \Illuminate\Http\Client\Response
    {
        return $this->apiClient()->get($this->apiUrl("rest/videos/{$urn}"));
    }

    private function apiClient(): PendingRequest
    {
        $stack = HandlerStack::create();

        $stack->push(Middleware::mapRequest(function (RequestInterface $request) {
            // Clean headers first
            $request = $request->withoutHeader('LinkedIn-Version')
                            ->withoutHeader('X-Restli-Protocol-Version');

            // ✅ Use current active LinkedIn version (adjust if needed)
            return $request->withHeader('LinkedIn-Version', '202509')
                        ->withHeader('X-Restli-Protocol-Version', '2.0.0');
        }));

        return Http::withToken($this->accessToken)
            ->withOptions(['handler' => $stack])
            ->retry(1, 3000);
    }
}
