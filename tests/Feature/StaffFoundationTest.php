<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\Staff\{Permissions, Sessions};
use Spark\Facades\{DB, Hash, Session};
use Tests\TestCase;

class StaffFoundationTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private const HEADERS = ['X-Inertia' => 'true', 'Accept' => 'text/html'];

    private static function headers(): array
    {
        $manifest = dirname(__DIR__, 2) . '/public/build/.vite/manifest.json';

        return [...self::HEADERS, 'X-Inertia-Version' => is_file($manifest) ? hash_file('xxh128', $manifest) : ''];
    }

    protected function createApplication(): \Spark\Foundation\Application
    {
        $app = parent::createApplication();
        $app->mergeConfig(['app' => ['url' => 'http://localhost']]);

        return $app;
    }

    private function staff(string $name = 'operator', string $role = 'super_admin'): User
    {
        $user = $this->makeUser($name);
        DB::table('staff_accounts')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'enabled' => true,
            'version' => 1,
            'mfa_secret' => Hash::encrypt(self::SECRET),
            'last_counter' => -1,
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        return $user;
    }

    private function page(string $path = '/')
    {
        return $this->get($path, self::headers());
    }

    private function submit(string $path, array $data = [], string $method = 'POST')
    {
        return $this->request($method, $path, $data, [...self::headers(), 'X-CSRF-TOKEN' => session('csrf_token', ''), 'Referer' => 'http://localhost' . (str_contains($path, '/settings/') ? '/settings/team' : $path)]);
    }

    private function signIn(User $user): void
    {
        $this->page('/login')->assertOk();
        $this->submit('/login', ['email' => $user->email, 'password' => 'password123'])->assertStatus(303);
    }

    public function testInitialHtmlAndInertiaLoginArePrivateAndContainNoIdentity(): void
    {
        $this->get('/login')->assertOk()->assertHeader('Cache-Control', 'no-store, private, max-age=0');
        $response = $this->page('/login')->assertOk()->assertJsonPath('component', 'auth/login')->assertJsonPath('props.auth', null);
        $this->assertTrue(strlen($response->json('props.csrf_token')) >= 32);
        $this->assertSame([], $response->json('props.navigation'));
    }

    public function testCsrfCoversLoginChallengeAndLogoutIncludingErrorResponses(): void
    {
        foreach (['login', 'challenge', 'logout'] as $path) {
            $this->post('/' . $path, [], self::headers())->assertStatus(419)
                ->assertHeader('Cache-Control', 'no-store, private, max-age=0')->assertJsonPath('component', 'error');
        }
    }

    public function testPasswordLoginCreatesStaffAccessButCustomerJwtDoesNot(): void
    {
        $user = $this->staff();
        $this->asUser($user)->page()->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/login');
        $this->flushHeaders();
        $this->page('/login');
        $this->submit('/login', ['email' => $user->email, 'password' => 'password123'])->assertStatus(303);
        $this->assertDatabaseCount('staff_sessions', 1);
        $this->page()->assertOk();
    }

    public function testPasswordLoginCreatesANonceBoundSessionAndModerationDashboard(): void
    {
        $user = $this->staff();
        $this->makeVideo($user);
        $this->signIn($user);
        $response = $this->page()->assertOk()->assertJsonPath('component', 'dashboard')
            ->assertJsonPath('props.auth.user.id', $user->id)->assertJsonPath('encryptHistory', true);
        $this->assertSame(4, count($response->json('props.queues')));
        $this->assertFalse(str_contains($response->content(), self::SECRET));
        $this->assertFalse(str_contains($response->content(), 'password123'));
        $record = DB::table('staff_sessions')->first();
        $this->assertSame(Sessions::hash(), $record->session_hash);
        $this->assertFalse($record->session_hash === hash('sha256', ''));
        $this->assertSame(1, (int) $record->membership_version);
    }

    public function testLegacyMfaExpiryDoesNotBlockAccessAndConfirmationRequiresPassword(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        DB::table('staff_sessions')->where('user_id', $user->id)->update(['mfa_expires_at' => Sessions::timestamp(-1), 'confirmed_at' => Sessions::timestamp(-600)]);
        $this->page()->assertOk();
        $this->submit('/challenge', ['password' => 'wrong'])->assertStatus(303);
        $this->page('/challenge')->assertJsonPath('props.errors.password', 'The credentials or staff access could not be verified.');
        $this->submit('/challenge', ['password' => 'password123'])->assertStatus(303);
        $this->assertTrue(DB::table('staff_sessions')->where('confirmed_at', '>', Sessions::timestamp(-5))->exists());
        $this->submit('/logout')->assertStatus(409);
        $this->assertSame(null, session('staff_user_id'));
    }

    public function testDisabledRoleChangedIdleAndAbsoluteExpiredSessionsFailClosed(): void
    {
        foreach (['revoked', 'version', 'idle', 'absolute', 'disabled'] as $index => $failure) {
            Session::flush();
            $user = $this->staff('operator' . $index);
            $this->signIn($user);
            match ($failure) {
                'revoked' => DB::table('staff_sessions')->where('user_id', $user->id)->update(['revoked_at' => Sessions::timestamp()]),
                'version' => DB::table('staff_accounts')->where('user_id', $user->id)->update(['version' => 2]),
                'idle' => DB::table('staff_sessions')->where('user_id', $user->id)->update(['expires_at' => Sessions::timestamp(-1)]),
                'absolute' => DB::table('staff_sessions')->where('user_id', $user->id)->update(['absolute_expires_at' => Sessions::timestamp(-1)]),
                'disabled' => DB::table('staff_accounts')->where('user_id', $user->id)->update(['enabled' => false]),
            };
            $this->page()->assertStatus(409);
        }
    }

    public function testRolesAreExactAndSequentialUsersDoNotSharePermissions(): void
    {
        $this->assertFalse(Permissions::allows('unknown', 'dashboard.view'));
        $this->assertFalse(Permissions::allows('super_admin', 'unknown.ability'));
        $this->assertFalse(Permissions::allows('moderator', 'billing.view'));

        foreach (Permissions::roles() as $index => $role) {
            Session::flush();
            $user = $this->staff('role' . $index, $role);
            $this->signIn($user);
            $response = $this->page()->assertOk()->assertJsonPath('props.auth.role', $role);
            $this->assertSame(Permissions::forRole($role), $response->json('props.auth.permissions'));
            $this->page('/settings')->assertStatus(302)->assertHeader('Location', (string) route('staff.profile'));
            $this->page('/settings/team')->assertStatus($role === 'super_admin' ? 200 : 403);

            $groups = $response->json('props.navigation');
            $sections = array_values(array_filter($groups, fn($group) => $group['placement'] === 'settings'));
            $this->assertSame($role === 'super_admin' ? ['account', 'workspace', 'team'] : ['account'], array_column($sections, 'key'));
            $settingsItems = array_merge(...array_column($sections, 'items'));
            $this->assertSame($role === 'super_admin' ? 11 : 3, count($settingsItems));
            $this->assertSame($role === 'super_admin', in_array('staff.settings.email', array_column($settingsItems, 'key'), true));
            $mainGroups = array_filter($groups, fn($group) => $group['placement'] === 'main');
            $sidebarItems = array_merge(...array_column($mainGroups, 'items'));
            $this->assertSame($role === 'super_admin', in_array('Email Template', array_column($sidebarItems, 'title'), true));
            foreach ($sections as $section) {
                foreach ($section['items'] as $destination) {
                    $this->page(parse_url($destination['path'], PHP_URL_PATH))->assertOk();
                }
            }

            if ($role !== 'super_admin') {
                $this->assertFalse(str_contains(json_encode($response->json('props.navigation')), 'Team & access'));
                $this->submit('/settings/team/invitations')->assertStatus(403)->assertJsonPath('props.auth', null);
                $this->submit('/settings/team/1', [], 'PATCH')->assertStatus(403);
                $this->submit('/settings/team/invitations/1/cancel')->assertStatus(403);
            }
        }
    }

    public function testValidationNeverFlashesCredentialsAndRejectsUnknownFields(): void
    {
        $this->page('/login');
        $this->submit('/login', ['email' => 'bad', 'password' => 'private-password', 'google_token' => 'private-google', 'role' => 'super_admin'])->assertStatus(303);
        $this->assertFalse(str_contains(json_encode($_SESSION), 'private-password'));
        $this->assertFalse(str_contains(json_encode($_SESSION), 'private-google'));
        $this->page('/login')->assertJsonPath('props.auth', null);
    }

    public function testTeamInvitationIsOneUseAndLastAdminCannotBeDisabled(): void
    {
        $admin = $this->staff();
        $invitee = $this->makeUser('invitee');
        $this->signIn($admin);
        $this->submit('/settings/team/invitations', ['email' => $invitee->email, 'role' => 'moderator', 'reason' => 'Community moderation team'])->assertStatus(303);
        $response = $this->page('/settings/team')->assertOk();
        $link = $response->json('flash.invitation_url');
        $this->assertTrue(str_contains($link, '/enroll/'));
        $this->assertSame(null, $this->page('/settings/team')->json('flash.invitation_url'));
        $this->assertSame(0, DB::table('staff_accounts')->where('user_id', $invitee->id)->count());
        $id = DB::table('staff_accounts')->where('user_id', $admin->id)->value('id');
        $this->submit('/settings/team/' . $id, ['action' => 'disable', 'role' => 'super_admin', 'version' => 1, 'reason' => 'Try to remove final admin'], 'PATCH')->assertStatus(303);
        $this->assertDatabaseHas('staff_accounts', ['user_id' => $admin->id, 'enabled' => true, 'version' => 1]);
    }

    public function testPartialRequestsKeepCsrfAndPermissionStateFreshAndRejectOldAssets(): void
    {
        $this->signIn($this->staff());
        $this->get('/', [...self::headers(), 'X-Inertia-Partial-Component' => 'dashboard', 'X-Inertia-Partial-Data' => 'filters'])->assertOk()
            ->assertJsonPath('props.auth.role', 'super_admin')->assertJsonPath('props.csrf_token', session('csrf_token'));
        $this->get('/', [...self::headers(), 'X-Inertia-Version' => 'stale-version'])->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/');
    }

    public function testLegacyGrantsAreNeverBrowserIdentityAndForwardMigrationPreservesMembership(): void
    {
        $user = $this->staff();
        $before = DB::table('staff_accounts')->where('user_id', $user->id)->first();
        DB::table('staff_sessions')->insert(['user_id' => $user->id, 'session_hash' => hash('sha256', ''), 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);
        Session::put('staff_user_id', $user->id);
        $this->page()->assertStatus(409);
        $migration = require dirname(__DIR__, 2) . '/database/migrations/migration_2026_11_01_140000_staff_browser_foundation.php';
        $migration->up();
        $after = DB::table('staff_accounts')->where('user_id', $user->id)->first();
        $this->assertSame($before->mfa_secret, $after->mfa_secret);
        $this->assertSame($before->last_counter, $after->last_counter);
        $this->assertSame($before->role, $after->role);
    }
    public function testOldPasswordCannotConfirmAfterACredentialChange(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        $user->update(['password' => 'ChangedPassword123!']);
        $this->submit('/challenge', ['password' => 'password123'])->assertStatus(303);
        $this->page('/challenge')->assertJsonPath('props.errors.password', 'The credentials or staff access could not be verified.');
    }

    public function testPasswordChangesRevokeSessionsAndAuthenticatorRoutesAreRemoved(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        $this->submit('/settings/security/password', ['password' => 'password123', 'new_password' => 'ChangedPassword123!'])->assertStatus(409);
        $this->assertTrue(Hash::verify('ChangedPassword123!', User::find($user->id)->password));
        $this->assertDatabaseCount('staff_sessions', 0);
        $this->assertSame(null, session('staff_user_id'));
        $this->submit('/settings/security/factor')->assertNotFound();
        $this->submit('/settings/security/factor/complete')->assertNotFound();
    }

    public function testTeamPaginationUsesOwnPreferencesAndRejectsInvalidPages(): void
    {
        $admin = $this->staff();
        for ($index = 0; $index < 12; $index++) {
            $this->staff('member' . $index, 'support');
        }
        DB::table('staff_preferences')->insert(['user_id' => $admin->id, 'page_size' => 10, 'created_at' => Sessions::timestamp(), 'updated_at' => Sessions::timestamp()]);
        $this->signIn($admin);
        $first = $this->page('/settings/team')->assertOk();
        $this->assertCount(10, $first->json('props.members'));
        $first->assertJsonPath('props.pagination.members.total', 13);
        $second = $this->page('/settings/team?page=2')->assertOk();
        $this->assertCount(3, $second->json('props.members'));
        $second->assertJsonPath('props.pagination.members.current_page', 2);
        $this->page('/settings/team?page=-1')->assertStatus(422);
    }

    public function testPopulatedUpgradePreservesLegacyHistoryAndNeverDowngradesBrowserCredentials(): void
    {
        $admin = $this->staff();
        $video = $this->makeVideo($admin);
        $this->signIn($admin);
        $member = DB::table('staff_accounts')->where('user_id', $admin->id)->first();
        DB::table('staff_sessions')->insert([
            'user_id' => $admin->id,
            'session_hash' => str_repeat('a', 64),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);
        $migration = require dirname(__DIR__, 2) . '/database/migrations/migration_2026_11_01_140000_staff_browser_foundation.php';
        $migration->down();
        $this->assertDatabaseCount('staff_sessions', 1);
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('videos', ['id' => $video->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('staff_accounts', ['user_id' => $admin->id, 'role' => $member->role, 'mfa_secret' => $member->mfa_secret, 'last_counter' => $member->last_counter]);
        $this->assertDatabaseHas('staff_sessions', ['session_hash' => str_repeat('a', 64), 'membership_version' => null]);
    }

    public function testCustomerDeletionProtectsTheLastAdministratorAndPreservesTheProof(): void
    {
        $admin = $this->staff();
        $token = AccountSecurity::issue($admin->id, 'email_deletion', 300);
        $this->postJson('/api/v1/account/deletion-confirmations', ['token' => $token])->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'active']);
        $this->assertDatabaseCount('privacy_requests', 0);
        $this->assertDatabaseHas('account_action_tokens', ['token_hash' => hash('sha256', $token)]);

        $this->staff('remaining');
        $this->postJson('/api/v1/account/deletion-confirmations', ['token' => $token])->assertStatus(202);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'deleting']);
        $this->assertDatabaseHas('staff_accounts', ['user_id' => $admin->id, 'enabled' => false, 'version' => 2]);
    }

    public function testRootBrowserRoutesPreserveApiAndPublicUtilityResponses(): void
    {
        $this->page('/')->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/login');
        $this->page('/login')->assertOk()->assertJsonPath('component', 'auth/login');
        $this->page('/xpn-admin')->assertStatus(404)->assertJsonPath('component', 'error');
        $this->page('/missing-page')->assertStatus(404)->assertHeader('Cache-Control', 'no-store, private, max-age=0');
        $health = $this->get('/up')->assertOk()->assertJsonPath('status', 'ok');
        $this->assertFalse(str_contains($health->content(), '"component"'));
        $this->page('/api/docs')->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/login');
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
        $this->getJson('/api/v1/does-not-exist')->assertStatus(404);
    }

    public function testRootLoginDestinationsOnlyAcceptProtectedBrowserGets(): void
    {
        foreach (['/', '/users/12', '/moderation/reports/42', '/promotions/placements/7', '/?period=30', '/attention', '/settings/profile', '/settings/security?source=menu'] as $path) {
            $this->assertSame($path, Sessions::destination($path));
        }

        foreach ([
            null,
            '',
            'https://example.com/settings/profile',
            '//example.com/settings/profile',
            '/%2fexample.com',
            '/%5cexample.com',
            '/settings/../login',
            '/settings/profile%0a',
            '/login',
            '/challenge',
            '/enroll/secret',
            '/logout',
            '/api/v1/auth/me',
            '/up',
            '/moderation/reports/42/evidence',
            '/promotions/boosts/7/preview',
            '/users/invalid',
            '/settings/security/password',
            '/xpn-admin',
            '/unknown'
        ] as $path) {
            $this->assertSame('/', Sessions::destination($path));
        }
    }

    public function testCsrfProtectsEveryStaffMutationFamily(): void
    {
        $this->signIn($this->staff());

        foreach ([
            ['PATCH', '/settings/profile'],
            ['PATCH', '/settings/preferences'],
            ['POST', '/settings/security/password'],
            ['POST', '/settings/security/factor'],
            ['POST', '/settings/security/factor/complete'],
            ['POST', '/settings/team/invitations'],
            ['POST', '/settings/team/invitations/1/cancel'],
            ['PATCH', '/settings/team/1'],
            ['POST', '/settings/sessions/1/revoke'],
            ['POST', '/settings/sessions/revoke-all'],
        ] as [$method, $path]) {
            $this->request($method, $path, [], self::headers())
                ->assertStatus(419)
                ->assertJsonPath('component', 'error')
                ->assertJsonPath('props.auth', null);
        }

        $this->assertDatabaseCount('staff_sessions', 1);
        $this->assertDatabaseCount('staff_invitations', 0);
    }

    public function testOwnSessionControlsCannotReadOrRevokeAnotherStaffSession(): void
    {
        $other = $this->staff('other');
        $this->signIn($other);
        $otherSession = DB::table('staff_sessions')->where('user_id', $other->id)->value('id');
        Session::flush();
        $this->signIn($this->staff());

        $response = $this->page('/settings/security')->assertOk();
        $this->assertCount(1, $response->json('props.sessions'));
        $this->assertTrue($response->json('props.sessions.0.current'));
        $this->submit('/settings/sessions/' . $otherSession . '/revoke')->assertStatus(404);
        $this->assertDatabaseHas('staff_sessions', ['id' => $otherSession, 'revoked_at' => null]);

        Session::put('staff_session_binding', hash('sha256', 'another-session'));
        $this->page()->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://localhost/login');
    }
}
