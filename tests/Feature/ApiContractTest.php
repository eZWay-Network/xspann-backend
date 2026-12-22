<?php

namespace Tests\Feature;

use Spark\Http\Routing\Router;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    use \Tests\Support\StaffBrowser;

    private const ROUTES = [
        'GET /api/v1/artists/featured',
        'GET /api/v1/promotion-offers',
        'GET /api/v1/promotions/placements',
        'POST /api/v1/promotions/events',
        'GET /api/v1/me/artist/boost-balance',
        'GET /api/v1/me/artist/boost-ledger',
        'GET /api/v1/me/artist/boosts',
        'POST /api/v1/me/artist/boosts',
        'GET /api/v1/me/artist/boosts/{boost}',
        'PATCH /api/v1/me/artist/boosts/{boost}',
        'POST /api/v1/me/artist/boosts/{boost}/submit',
        'POST /api/v1/me/artist/boosts/{boost}/cancel',
        'GET /api/v1/me/artist/placements',
        'POST /api/v1/me/artist/placements/{placement}/extension-consent',
        'GET /api/v1/me/communication-preferences',
        'GET /api/v1/me/communication-summary',
        'PATCH /api/v1/me/communication-preferences',
        'GET /api/v1/conversations',
        'POST /api/v1/conversations',
        'GET /api/v1/conversations/{conversation}',
        'GET /api/v1/conversations/{conversation}/messages',
        'POST /api/v1/conversations/{conversation}/messages',
        'PATCH /api/v1/conversations/{conversation}/messages/{message}',
        'DELETE /api/v1/conversations/{conversation}/messages/{message}',
        'PATCH /api/v1/conversations/{conversation}/read',
        'PATCH /api/v1/conversations/{conversation}/preferences',
        'GET /api/v1/artists/{artist}/update-subscription',
        'PUT /api/v1/artists/{artist}/update-subscription',
        'GET /api/v1/me/artist/announcements',
        'POST /api/v1/me/artist/announcements',
        'GET /api/v1/me/artist/announcements/{announcement}',
        'PATCH /api/v1/me/artist/announcements/{announcement}',
        'DELETE /api/v1/me/artist/announcements/{announcement}',
        'POST /api/v1/me/artist/announcements/{announcement}/send',
        'GET /api/v1/me/announcements',
        'GET /api/v1/me/announcements/{announcement}',
        'PATCH /api/v1/me/announcements/{announcement}/read',
        'GET /api/v1/notifications/unread-count',
        'POST /api/v1/realtime/session',
        'POST /api/v1/broadcasting/auth',
        'GET /api/v1/plans',
        'POST /api/v1/webhooks/stripe',
        'GET /api/v1/media/{token}',
        'GET /api/v1/me/entitlements',
        'GET /api/v1/me/subscription',
        'GET /api/v1/me/billing/invoices',
        'POST /api/v1/billing/checkout',
        'GET /api/v1/billing/checkouts/{reference}',
        'POST /api/v1/billing/portal',
        'POST /api/v1/billing/subscription/cancel',
        'POST /api/v1/billing/subscription/resume',
        'POST /api/v1/billing/subscription/change-plan',
        'POST /api/v1/billing/subscription/cancel-plan-change',
        'GET /api/v1/me/artist/releases',
        'GET /api/v1/me/artist/releases/{video}',
        'PATCH /api/v1/me/artist/releases/{video}',
        'POST /api/v1/me/artist/releases/{video}/schedule',
        'POST /api/v1/me/artist/releases/{video}/cancel-schedule',
        'POST /api/v1/me/artist/releases/{video}/publish',
        'POST /api/v1/me/videos/{video}/retry',
        'GET /api/v1/me/videos/{video}/preview/{asset}',
        'GET /api/v1/artist-taxonomy',
        'GET /api/v1/artist-highlights',
        'GET /api/v1/artists',
        'GET /api/v1/artists/by-slug/{slug}',
        'GET /api/v1/artists/{artist}',
        'GET /api/v1/artists/{artist}/videos',
        'GET /api/v1/artists/{artist}/playlists',
        'GET /api/v1/artists/{artist}/playlists/{playlist}',
        'GET /api/v1/artists/{artist}/followers',
        'POST /api/v1/artists/{artist}/follow',
        'DELETE /api/v1/artists/{artist}/follow',
        'POST /api/v1/uploads/artist-image',
        'GET /api/v1/me/artist',
        'POST /api/v1/me/artist',
        'PUT /api/v1/me/artist',
        'PUT /api/v1/me/artist/links',
        'GET /api/v1/me/artist/playlists',
        'POST /api/v1/me/artist/playlists',
        'GET /api/v1/me/artist/playlists/{playlist}',
        'PATCH /api/v1/me/artist/playlists/{playlist}',
        'DELETE /api/v1/me/artist/playlists/{playlist}',
        'PUT /api/v1/me/artist/playlists/{playlist}/items',
        'GET /api/v1/me/artist/analytics',
        'GET /api/v1/me/artist/fans/summary',
        'GET /api/v1/policies',
        'POST /api/v1/auth/onboarding',
        'POST /api/v1/auth/reauthenticate',
        'POST /api/v1/me/policy-acceptances',
        'POST /api/v1/account/deletion-requests',
        'POST /api/v1/account/deletion-confirmations',
        'POST /api/v1/account/deletion-status',
        'POST /api/v1/account/deletion-cancellations',
        'POST /api/v1/staff/privacy/{privacyRequest}/cancellations',
        'POST /api/v1/staff/users/{user}/deletion-requests',
        'POST /api/v1/me/deletion-requests',
        'POST /api/v1/me/export-requests',
        'GET /api/v1/me/export-requests/{export}',
        'GET /api/v1/me/export-requests/{export}/download',
        'GET /api/v1/me/reports/{report}',
        'GET /api/v1/me/moderation-decisions',
        'GET /api/v1/me/moderation-appeals',
        'POST /api/v1/me/moderation-appeals',
        'PATCH /api/v1/audios/{audio}',
        'DELETE /api/v1/audios/{audio}',
        'GET /api/v1/me/saved-audios',
        'POST /api/v1/audios/{audio}/save',
        'DELETE /api/v1/audios/{audio}/save',
        'POST /api/v1/audios',
        'GET /api/v1/audios',
        'GET /api/v1/audios/{audio}',
        'GET /api/v1/audios/{audio}/videos',
        'POST /api/v1/auth/register',
        'POST /api/v1/auth/login',
        'POST /api/v1/auth/social/{provider}',
        'POST /api/v1/auth/forgot-password',
        'POST /api/v1/auth/reset-password',
        'GET /api/v1/feed',
        'GET /api/v1/discover',
        'GET /api/v1/discover/people',
        'GET /api/v1/videos',
        'GET /api/v1/videos/{video}',
        'GET /api/v1/users/suggestions',
        'GET /api/v1/users/{user:username}',
        'GET /api/v1/users/{user:username}/videos',
        'GET /api/v1/users/{user:username}/followers',
        'GET /api/v1/users/{user:username}/following',
        'GET /api/v1/videos/{video}/comments',
        'POST /api/v1/videos/{video}/share',
        'POST /api/v1/videos/{video}/view',
        'POST /api/v1/auth/logout',
        'GET /api/v1/auth/me',
        'PUT /api/v1/auth/profile',
        'PUT /api/v1/auth/password',
        'POST /api/v1/auth/email/verification-notification',
        'POST /api/v1/auth/token/refresh',
        'GET /api/v1/feed/following',
        'POST /api/v1/me/uploads/resolve',
        'POST /api/v1/uploads/avatar',
        'POST /api/v1/uploads/videos/signed-url',
        'POST /api/v1/uploads/videos/local',
        'POST /api/v1/uploads/videos/chunk',
        'POST /api/v1/uploads/videos/complete',
        'POST /api/v1/uploads/sounds/local',
        'GET /api/v1/me/videos',
        'POST /api/v1/videos',
        'PATCH /api/v1/videos/{video}',
        'DELETE /api/v1/videos/{video}',
        'GET /api/v1/me/liked-videos',
        'POST /api/v1/videos/{video}/like',
        'DELETE /api/v1/videos/{video}/like',
        'POST /api/v1/videos/{video}/comments',
        'DELETE /api/v1/comments/{comment}',
        'GET /api/v1/me/saved-videos',
        'POST /api/v1/videos/{video}/save',
        'DELETE /api/v1/videos/{video}/save',
        'POST /api/v1/users/{user}/follow',
        'DELETE /api/v1/users/{user}/follow',
        'GET /api/v1/comments/{comment}/replies',
        'GET /api/v1/me/blocks',
        'POST /api/v1/users/{user}/block',
        'DELETE /api/v1/users/{user}/block',
        'POST /api/v1/comments/{comment}/reaction',
        'DELETE /api/v1/comments/{comment}/reaction',
        'POST /api/v1/reports',
        'GET /api/v1/notifications',
        'PATCH /api/v1/notifications/read-all',
        'DELETE /api/v1/notifications/clear-all',
        'PATCH /api/v1/notifications/{notification}/read',
    ];

    public function testEveryEndpointExistsAndDocsRender(): void
    {
        $this->browserLogin($this->makeUser('referenceviewer'));
        $expected = self::ROUTES;
        $actual = [];
        foreach (app(Router::class)->getRoutes() as $route) {
            if (str_starts_with($route['path'], '/api/v1/')) {
                $actual[] = $route['method'] . ' ' . $route['path'];
            }
        }
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
        $this->get('/api/docs')->assertOk()->assertSee('XPN Social API')->assertSee('/api/v1/uploads/videos/complete');
    }

    public function testBladeDocsContainEveryRouteAndEscapeConfiguration(): void
    {
        $this->browserLogin($this->makeUser('referenceviewer'));
        $this->app->mergeConfig(['app' => ['url' => 'https://example.com/<script>alert(1)</script>']]);
        $response = $this->get('/api/docs')->assertOk();
        $html = $response->content();
        foreach (self::ROUTES as $route) {
            $response->assertSee(explode(' ', $route, 2)[1]);
        }
        foreach (['Authentication', 'Feed', 'Videos', 'Uploads', 'Users', 'Social actions', 'Parameters', 'Responses', 'Bearer token required', 'password_confirmation', 'filter_settings.brightness'] as $text) {
            $response->assertSee($text);
        }
        $this->assertFalse(str_contains($html, '<script>alert(1)</script>'));
        $this->assertTrue(str_contains($html, '&lt;script&gt;'));
        $this->assertFalse(str_contains($html, '@foreach'));
        $this->assertSame(count(self::ROUTES), substr_count($html, '<details class="endpoint"'));
    }

    public function testDocumentationContractsCoverAllRegisteredOperations(): void
    {
        $this->browserLogin($this->makeUser('referenceviewer'));
        $html = $this->get('/api/docs')->assertOk()->content();
        preg_match('/<script id="reference-data" type="application\/json">(.*?)<\/script>/s', $html, $matches);
        $docs = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $operations = [];
        $entries = [];
        foreach ($docs['groups'] as $group) {
            foreach ($group as $entry) {
                $operations[] = $entry['method'] . ' ' . $entry['route'];
                $entries[$entry['id']] = $entry;
                $this->assertTrue(strlen($entry['description']) > 20);
                if ($entry['status'] === '204' || ($entry['responseType'] ?? null) === 'binary') {
                    $this->assertSame(null, $entry['response']);
                } else {
                    $this->assertTrue(array_key_exists(match ($entry['id']) { 'privacycontroller-download' => 'account', 'billingcontroller-webhook' => 'received', 'realtimecontroller-authorize' => 'auth', default => 'data'}, $entry['response']));
                }
                foreach ($entry['parameters'] as $parameter) {
                    $this->assertTrue(in_array($parameter['in'], ['path', 'query', 'body', 'header'], true));
                }
            }
        }
        $expected = self::ROUTES;
        sort($expected);
        sort($operations);
        $this->assertSame($expected, $operations);
        $this->assertSame(count(self::ROUTES), count($entries));
        $staffDeletion = $entries['privacycontroller-staffdeletion'];
        $this->assertSame('staff_session', $staffDeletion['access']);
        $this->assertTrue($staffDeletion['auth']);
        $this->assertSame(['X-CSRF-TOKEN'], array_keys($staffDeletion['headers']));
        $this->assertSame(['status'], array_keys($entries['privacycontroller-deletionstatus']['response']['data']));
        $this->assertSame('scheduled', $entries['privacycontroller-deleteaccount']['response']['data']['status']);
        $this->assertTrue(isset($entries['privacycontroller-deleteaccount']['response']['data']['delete_at']));
        $this->assertSame('cancelled', $entries['privacycontroller-canceldeletion']['response']['data']['status']);
        $this->assertSame('staff_session', $entries['privacycontroller-staffcanceldeletion']['access']);
        $this->assertSame(['X-CSRF-TOKEN'], array_keys($entries['privacycontroller-staffcanceldeletion']['headers']));
        $highlights = $entries['artistcontroller-highlights'];
        $this->assertFalse($highlights['auth']);
        $this->assertSame([], $highlights['parameters']);
        $this->assertSame(['artist_id', 'artist_name', 'video'], array_keys($highlights['response']['data']['releases'][0]));
        $this->assertSame(['artist_user_id', 'artist_name', 'playlist'], array_keys($highlights['response']['data']['playlists'][0]));
        $this->assertSame('<unique-purchase-key>', $entries['billingcontroller-checkout']['headers']['Idempotency-Key']);
        $this->assertSame('<unique-plan-change-key>', $entries['billingcontroller-changeplan']['headers']['Idempotency-Key']);
        $changeParameters = array_column($entries['billingcontroller-changeplan']['parameters'], null, 'name');
        $this->assertSame('header', $changeParameters['Idempotency-Key']['in']);
        $this->assertTrue($changeParameters['Idempotency-Key']['required']);
        $reportParameters = array_column($entries['reportcontroller-store']['parameters'], null, 'name');
        foreach (\App\Services\Moderation::TARGETS as $field => $type) {
            $this->assertSame('body', $reportParameters[$field]['in']);
            $this->assertFalse($reportParameters[$field]['required']);
        }
        foreach (['privacycontroller-export', 'privacycontroller-deleteaccount'] as $operation) {
            $parameters = array_column($entries[$operation]['parameters'], null, 'name');
            $this->assertSame('header', $parameters['X-Reauth-Proof']['in']);
            $this->assertFalse($parameters['X-Reauth-Proof']['required']);
            $this->assertFalse($parameters['proof']['required']);
            $this->assertTrue(str_contains($entries[$operation]['description'], 'At least one is required'));
        }
        $this->assertSame('binary', $entries['releasecontroller-preview']['responseType']);
        foreach ([
            ['artistcontroller-index', 'genre_id', false],
            ['artistplaylistcontroller-store', 'category', false],
            ['artistplaylistcontroller-update', 'title', false],
            ['artistcontroller-links', 'links', true],
            ['artistplaylistcontroller-items', 'video_ids', true],
        ] as [$operation, $field, $required]) {
            $parameters = array_column($entries[$operation]['parameters'], null, 'name');
            $this->assertSame($required, $parameters[$field]['required']);
        }
        $this->assertSame(null, $entries['artistcontroller-index']['contentType']);
        $this->assertTrue($entries['notificationcontroller-clearall']['auth']);
        $this->assertSame('DELETE', $entries['notificationcontroller-clearall']['method']);
        $this->assertSame(['data' => ['message' => 'Read notifications cleared.']], $entries['notificationcontroller-clearall']['response']);
        $this->assertTrue($entries['conversationcontroller-updatemessage']['auth']);
        $this->assertSame('PATCH', $entries['conversationcontroller-updatemessage']['method']);
        $parameters = array_column($entries['conversationcontroller-updatemessage']['parameters'], null, 'name');
        $this->assertTrue($parameters['body']['required']);
        $this->assertSame('body', $parameters['body']['in']);
        $this->assertTrue($entries['conversationcontroller-destroymessage']['auth']);
        $this->assertSame('204', $entries['conversationcontroller-destroymessage']['status']);
        $this->assertFalse($entries['discovercontroller-index']['auth']);
        $this->assertFalse($entries['discovercontroller-people']['auth']);
        $this->assertSame(120, $entries['discovercontroller-index']['rate']);
        $this->assertSame(null, $entries['discovercontroller-index']['contentType']);
        $this->assertSame(['q', 'page', 'limit', 'sort'], array_column($entries['discovercontroller-index']['parameters'], 'name'));
        $this->assertSame(['q', 'page', 'limit'], array_column($entries['discovercontroller-people']['parameters'], 'name'));
        $this->assertSame(['query'], array_values(array_unique(array_column($entries['discovercontroller-index']['parameters'], 'in'))));
        $this->assertSame(18, $entries['discovercontroller-index']['response']['meta']['per_page']);
        $this->assertFalse($entries['authcontroller-login']['auth']);
        $this->assertTrue($entries['authcontroller-me']['auth']);
        $this->assertSame(5, $entries['authcontroller-login']['rate']);
        $this->assertSame(900, $entries['uploadcontroller-videochunk']['rate']);
        $this->assertSame('multipart/form-data', $entries['uploadcontroller-videochunk']['contentType']);
        $this->assertSame('multipart', $entries['uploadcontroller-video']['alternate']['data']['upload_method']);
        $this->assertSame('s3:videos/1/example.mp4', $entries['uploadcontroller-video']['response']['data']['storage_path']);
        $this->assertSame('public:videos/1/example.mp4', $entries['uploadcontroller-local']['response']['data']['storage_path']);
        $this->assertSame(18, $entries['usercontroller-suggestions']['response']['meta']['per_page']);
        $this->assertSame(null, $entries['authcontroller-register']['response']['data']['token']);
        $this->assertSame('username', $entries['usercontroller-show']['parameters'][0]['name']);
        $this->assertFalse(str_contains($html, '@if'));
        $this->assertFalse(str_contains($html, '@endif'));
    }

    public function testValidationAndMissingRecordsAreJsonWithCors(): void
    {
        $headers = ['Origin' => 'http://localhost:3000'];
        $this->postJson('/api/v1/auth/register', [...$this->enrollment(),], $headers)->assertStatus(422)->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        foreach (['videos/98765', 'audios/98765', 'users/missing-user', 'comments/98765/replies'] as $path) {
            $this->getJson('/api/v1/' . $path, $headers)
                ->assertStatus(404)
                ->assertHeader('Content-Type', 'application/json; charset=utf-8')
                ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        }

        $this->getJson('/api/v1/videos/not-a-number')->assertStatus(404);
        $this->getJson('/api/v1/auth/me', $headers)->assertStatus(401)->assertHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function testPaginationAndPinnedPostsSortFirst(): void
    {
        $user = $this->makeUser();
        $pinned = $this->makeVideo($user, ['pinned_at' => now()]);
        $this->makeVideo($user);
        $this->asUser($user);
        $this->getJson('/api/v1/me/videos')->assertJsonPath('data.0.id', (int) $pinned->id);
        $this->getJson('/api/v1/feed?limit=0')->assertJsonPath('meta.per_page', 1);
        $this->getJson('/api/v1/feed?limit=99999')->assertJsonPath('meta.per_page', 100);
    }

    public function testRevokedExpiredAndTamperedTokensAreRejected(): void
    {
        $user = $this->makeUser();
        $token = $this->token($user);
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        query('jwt_access_tokens')->where('user_id', $user->id)->update(['expire_at' => '2000-01-01 00:00:00']);
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken(substr($token, 0, -8) . 'tampered')->getJson('/api/v1/auth/me')->assertStatus(401);
    }
    public function testVideoProfileAndCommentResourcesMatchLaravelFields(): void
    {
        $user = $this->makeUser();
        $video = $this->makeVideo($user);
        $data = $this->getJson('/api/v1/feed')->assertOk()->json('data.0');
        $this->assertFields([
            'id',
            'audio_id',
            'audio_mode',
            'audio_settings',
            'reuse_content',
            'moderation_status',
            'audio',
            'video_url',
            'thumbnail_url',
            'caption',
            'tags',
            'duration',
            'location_name',
            'visibility',
            'high_quality_upload',
            'pinned_at',
            'edit',
            'status',
            'processing_state',
            'publication_state',
            'publication_intent',
            'published_at',
            'user',
            'stats',
            'viewer',
            'created_at',
        ], $data);
        $this->assertFields(['id', 'name', 'username', 'avatar', 'bio', 'followers_count', 'following_count', 'following', 'cover_url', 'cover_video_url'], $data['user']);
        $this->assertFields(['views', 'likes', 'comments', 'saves', 'shares'], $data['stats']);
        $this->assertFields(['liked', 'saved', 'following'], $data['viewer']);
        $this->assertFields(['trim_start', 'trim_end', 'cut_points', 'cover_time', 'crop_mode', 'text_overlay', 'original_audio_muted', 'filter_settings', 'effect_settings'], $data['edit']);
        $this->assertSame($data, $this->getJson('/api/v1/videos')->assertOk()->json('data.0'));
        $this->assertSame($data, $this->getJson('/api/v1/videos/' . $video->id)->assertOk()->json('data'));
        $profile = $this->getJson('/api/v1/users/alice')->assertOk()->json('data');
        $this->assertFields(['id', 'name', 'username', 'avatar', 'bio', 'followers_count', 'following_count', 'likes_count', 'videos_count', 'following'], $profile);
        $comment = $this->asUser($user)->postJson('/api/v1/videos/' . $video->id . '/comments', ['body' => 'Hello'])->assertStatus(201)->json('data');
        $this->assertFields(['id', 'video_id', 'parent_id', 'body', 'user', 'created_at', 'replies_count', 'reactions', 'viewer_reaction'], $comment);
        $this->assertSame($comment, $this->getJson('/api/v1/videos/' . $video->id . '/comments')->assertOk()->json('data.0'));
    }

    private function assertFields(array $expected, array $data): void
    {
        $actual = array_keys($data);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

}
