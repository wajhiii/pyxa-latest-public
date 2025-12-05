<?php

namespace App\Extensions\SocialMedia\System\Helpers;

use Abraham\TwitterOAuth\TwitterOAuth;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Exception;
use Illuminate\Support\Facades\Log;

class X
{
    protected array $config = [];

    public function __construct(?array $config = null, protected ?string $accessToken = null)
    {
        $this->config = $config ?? config('social-media.x');

        $this->config = array_merge($this->config, [
            'app_id'              => setting('X_CLIENT_ID'),
            'client_secret'       => setting('X_CLIENT_SECRET'),
            'consumer_api_key'    => setting('X_API_KEY'),
            'consumer_api_secret' => setting('X_API_SECRET'),
            'access_token'        => setting('X_ACCESS_TOKEN'),
            'access_token_secret' => setting('X_ACCESS_TOKEN_SECRET'),
        ]);

        $this->config['redirect_uri'] = url(config('social-media.x.redirect_uri'));
    }

    private function apiUrl(string $endpoint, array $params = [], bool $isBaseUrl = false): string
    {
        $baseOrApiUrl = $isBaseUrl ? $this->config['base_url'] : $this->config['api_url'];

        if (str_starts_with($endpoint, '/')) {
            $endpoint = substr($endpoint, 1);
        }

        $v = $this->config['api_version'];
        $versionedUrlWithEndpoint = $baseOrApiUrl . '/' . ($v ? ($v . '/') : '') . $endpoint;

        if (count($params)) {
            $versionedUrlWithEndpoint .= '?' . http_build_query($params);
        }

        return $versionedUrlWithEndpoint;
    }

    public function setToken(string $bearerToken): self
    {
        $this->accessToken = $bearerToken;

        return $this;
    }

    public function authRedirect(): Application|Redirector|\Illuminate\Contracts\Foundation\Application|RedirectResponse
    {
        $client_id = $this->config['app_id'];
        $redirect_uri = $this->config['redirect_uri'];
        $scope = 'tweet.read tweet.write users.read media.write offline.access';
        $codeChallenge = 'challenge';
        $state = 'state';
        $authorizationUri = "https://twitter.com/i/oauth2/authorize?response_type=code&client_id=$client_id&redirect_uri=$redirect_uri&scope=$scope&state=$state&code_challenge=$codeChallenge&code_challenge_method=plain";

        return redirect($authorizationUri);
    }

    public function getAccessToken($code): Response
    {
        $apiUrl = $this->apiUrl('oauth2/token', [
            'code'          => $code,
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->config['app_id'],
            'redirect_uri'  => $this->config['redirect_uri'],
            'code_verifier' => 'challenge',
        ]);

        $basicAuthCredential = base64_encode($this->config['app_id'] . ':' . $this->config['client_secret']);

        return Http::withHeaders([
            'Authorization' => "Basic $basicAuthCredential",
            'Content-Type'  => 'application/x-www-form-urlencoded;charset=UTF-8',
        ])->post($apiUrl);
    }

    public function refreshAccessToken($refresh_token = null): Response
    {
        $apiUrl = $this->apiUrl('oauth2/token', [
            'refresh_token'          => $refresh_token,
            'grant_type'             => 'refresh_token',
            'client_id'              => $this->config['app_id'],
            'redirect_uri'           => $this->config['redirect_uri'],
        ]);

        $basicAuthCredential = base64_encode($this->config['app_id'] . ':' . $this->config['client_secret']);

        return Http::withHeaders([
            'Authorization' => "Basic $basicAuthCredential",
            'Content-Type'  => 'application/x-www-form-urlencoded;charset=UTF-8',
        ])->post($apiUrl);
    }

    public function getUserInfo(): Response
    {
        $apiUrl = $this->apiUrl('users/me', [
            'user.fields' => 'name,profile_image_url,username',
        ]);

        return Http::withToken($this->accessToken)->get($apiUrl);
    }

    public function publishTweet(string $text): Response
    {

        $apiUrl = $this->apiUrl('tweets');

        return Http::withToken($this->accessToken)
            ->post($apiUrl, [
                'text' => $text,
            ]);
    }

    public function publishMediaPost(array $files, ?string $message = null, $mediaType = 'image'): array|object|string
    {
        try{
            if (empty($files)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'media' => 'No media files provided.',
                ]);
            }

            // X allows max 4 images OR 1 video per Tweet.
            $isVideo = strtolower($mediaType) === 'video';
            if ($isVideo) {
                $files = [reset($files)]; // only first video
            } else {
                $files = array_slice($files, 0, 4);
            }

            $mediaIds = [];
            foreach ($files as $idx => $path) {
                if (preg_match('/^https?:\/\//', $path)) {
                    $tmpFile = storage_path('app/tmp_' . uniqid() . '.' . pathinfo(parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION));
                    $res = \Illuminate\Support\Facades\Http::get($path);
                    if (!$res->successful()) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'media' => "Failed to download remote media: {$path}",
                        ]);
                    }
                    file_put_contents($tmpFile, $res->body());
                    $localPath = $tmpFile;
                } else {
                    // Local file path
                    $localPath = public_path(str_replace('/', DIRECTORY_SEPARATOR, parse_url($path, PHP_URL_PATH)));
                    if (!file_exists($localPath)) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'media' => "File not found: {$path}",
                        ]);
                    }
                }
                $mime = \Illuminate\Support\Facades\File::mimeType($localPath) ?: ($isVideo ? 'video/mp4' : 'image/jpeg');
                $size = filesize($localPath) ?: 0;

                // Upload via v2 using the OAuth2 BEARER you already have
                $mediaId = $this->uploadMediaV2($localPath, $mime, $size, $isVideo ? 'tweet_video' : 'tweet_image');
                $mediaIds[] = $mediaId;
            }

            // Create the tweet with those media IDs using the SAME OAuth2 bearer
            $apiUrl = $this->apiUrl('tweets'); // <- this is /2/tweets
            $payload = [
                'text'  => (string) ($message ?? ''),
                'media' => ['media_ids' => $mediaIds],
            ];

            $resp = \Illuminate\Support\Facades\Http::withToken($this->accessToken)->post($apiUrl, $payload);
            $resp->throw(); // surface any API error

            return $resp->json();
        } catch (Exception $e) {
           
            Log::info('publishMediaPost error',[
                'message' => $e->getMessage(),
                'status'  => 'error',
                'type'    => 'error',
            ]);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'media' => $e->getMessage(),
            ]);
        }
    }


    private function uploadMediaV2(string $filePath, string $mime, int $size, string $mediaCategory): string
    {
        // 1) INITIALIZE (JSON)
        $init = Http::withToken($this->accessToken)
            ->post('https://api.x.com/2/media/upload/initialize', [
                'media_type'     => $mime,
                'total_bytes'    => $size,
                'media_category' => $mediaCategory, // tweet_image | tweet_video | tweet_gif
            ])->throw()->json();

        $id = data_get($init, 'data.id') ?? data_get($init, 'id');
        if (!$id) {
            throw ValidationException::withMessages(['media' => 'INIT failed: no media id returned']);
        }

        // 2) APPEND (multipart) — send actual bytes as "media"
        $fh = fopen($filePath, 'rb');
        if ($fh === false) throw ValidationException::withMessages(['media' => 'Cannot open file']);

        $segment = 0;
        $chunk   = 5 * 1024 * 1024; // 5MB
        while (!feof($fh)) {
            $tmp = tmpfile();
            $data = fread($fh, $chunk);
            if ($data === false) break;
            fwrite($tmp, $data);
            $meta = stream_get_meta_data($tmp);

            Http::withToken($this->accessToken)
                ->asMultipart()
                ->post("https://api.x.com/2/media/upload/{$id}/append", [
                    ['name' => 'segment_index', 'contents' => (string)$segment],
                    ['name' => 'media',         'contents' => fopen($meta['uri'], 'r'), 'filename' => basename($filePath)],
                ])->throw();

            fclose($tmp);
            $segment++;
        }
        fclose($fh);

        // 3) FINALIZE (no body)
        $final = Http::withToken($this->accessToken)
            ->post("https://api.x.com/2/media/upload/{$id}/finalize")
            ->throw()
            ->json();

        // 4) Poll processing (video/gif) until "succeeded"
        $processing = data_get($final, 'data.processing_info');
        if ($processing) {
            $this->pollMediaProcessingV2($id, $processing);
        }

        return (string)$id;
    }

    private function pollMediaProcessingV2(string $id, array $processing): void
    {
        $state = $processing['state'] ?? 'pending';
        $wait  = (int)($processing['check_after_secs'] ?? 2);
        $tries = 0; $max = 20;

        while (in_array($state, ['pending','in_progress'], true) && $tries < $max) {
            sleep($wait);

            $status = Http::withToken($this->accessToken)
                ->get("https://api.x.com/2/media/upload/{$id}")
                ->throw()
                ->json();

            $processing = data_get($status, 'data.processing_info');
            if (!$processing) break;

            $state = $processing['state'] ?? 'succeeded';
            $wait  = (int)($processing['check_after_secs'] ?? 2);
            $tries++;
        }

        if ($state !== 'succeeded') {
            throw ValidationException::withMessages(['media' => 'Media processing failed or timed out']);
        }
    }

    // analytics
    public function getPostAnalytics(string $tweetId): Response
    {
        $apiUrl = $this->apiUrl("tweets/{$tweetId}", [
            'tweet.fields' => 'public_metrics,organic_metrics,non_public_metrics',
        ]);

        return Http::withToken($this->accessToken)->post($apiUrl);
    }
}
