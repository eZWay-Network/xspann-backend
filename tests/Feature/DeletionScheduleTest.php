<?php

namespace Tests\Feature;

use App\Jobs\{FoundationMaintenance, ProcessPrivacyRequest, SendDeletionNotice};
use App\Models\User;
use App\Services\AccountSecurity;
use Spark\Facades\{Hash, Queue};
use Tests\TestCase;

class DeletionScheduleTest extends TestCase
{
    private function schedule(User $user): object
    {
        $this->asUser($user);
        $proof = $this->postJson('/api/v1/auth/reauthenticate', ['purpose' => 'delete_account', 'password' => 'password123'])->assertOk()->assertJsonPath('data.deletion_grace_days', 30)->json('data.proof');
        $this->postJson('/api/v1/me/deletion-requests', ['proof' => $proof, 'timing' => 'mistake'])->assertStatus(422);
        $receipt = $this->postJson('/api/v1/me/deletion-requests', ['proof' => $proof])->assertAccepted()
            ->assertJsonPath('data.status', 'scheduled')->json('data');
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->flushHeaders();
        $this->assertTrue(abs(strtotime($receipt['delete_at']) - time() - 30 * 86400) < 5);
        $this->postJson('/api/v1/account/deletion-status', ['reference' => $receipt['reference']])->assertOk()
            ->assertJsonPath('data.delete_at', $receipt['delete_at']);
        return query('privacy_requests')->where('reference', $receipt['reference'])->first();
    }

    private function challenge(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store')->assertJsonPath('data.token', null)
            ->assertJsonPath('data.deletion_pending', true)->json('data.cancellation_token');
    }

    public function testOnlyExplicitCancellationRestoresContentAndOldProofsCannotCancelAgain(): void
    {
        $user = $this->makeUser();
        $video = $this->makeVideo($user);
        $request = $this->schedule($user);
        (new ProcessPrivacyRequest($request->id))->handle();
        (new FoundationMaintenance())->handle();
        $this->getJson("/api/v1/videos/$video->id")->assertNotFound();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bad'])->assertStatus(422);
        $token = $this->challenge($user);
        $this->assertSame('deleting', $user->refresh()->status);
        $this->assertDatabaseCount('jwt_access_tokens', 0);
        $url = '/api/v1/account/deletion-cancellations';
        $this->postJson($url, ['reference' => $request->reference])->assertStatus(422);
        $this->postJson($url, ['cancellation_token' => $token])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('active', $user->refresh()->status);
        $this->assertDatabaseCount('jwt_access_tokens', 0);
        (new ProcessPrivacyRequest($request->id))->handle();
        $this->getJson("/api/v1/videos/$video->id")->assertOk();
        $this->postJson('/api/v1/account/deletion-status', ['reference' => $request->reference])->assertJsonPath('data.status', 'cancelled');
        $this->schedule($user);
        $this->postJson($url, ['cancellation_token' => $token])->assertStatus(422);
        $this->assertSame('deleting', $user->refresh()->status);
    }

    public function testDeadlineRejectsProofAndMaintenanceQueuesCleanupExactlyOnce(): void
    {
        $user = $this->makeUser();
        $request = $this->schedule($user);
        $token = $this->challenge($user);
        query('privacy_requests')->where('id', $request->id)->update(['delete_at' => now()->addDays(3)->toDateTimeString()]);
        $maintenance = new FoundationMaintenance();
        $maintenance->handle();
        $this->assertTrue((bool) query('privacy_requests')->value('reminder_queued_at'));
        $this->assertSame('scheduled', query('privacy_requests')->value('status'));
        query('privacy_requests')->where('id', $request->id)->update(['delete_at' => now()->toDateTimeString()]);
        $this->postJson('/api/v1/account/deletion-cancellations', ['cancellation_token' => $token])->assertStatus(409);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password123'])->assertForbidden();
        $maintenance->handle();
        $maintenance->handle();
        $this->assertSame('pending', query('privacy_requests')->value('status'));
        (new ProcessPrivacyRequest($request->id))->handle();
        $this->assertSame(null, User::find($user->id));
        $this->assertSame('completed', query('privacy_requests')->value('status'));
    }

    public function testNoticesRespectCancellationAndCanConfirmAfterAccountRemoval(): void
    {
        $mail = new class extends \Spark\Utils\Mail {
            public int $calls = 0;
            public function send(): bool
            {
                $this->calls++;
                return $this->preSend();
            }
        };
        $this->app->instance(\Spark\Utils\Mail::class, $mail);
        $user = $this->makeUser();
        $request = $this->schedule($user);
        (new SendDeletionNotice($request->id, 'scheduled'))->handle();
        $this->assertTrue(str_contains($mail->Body, 'Cancel deletion'));
        query('privacy_requests')->where('id', $request->id)->update(['delete_at' => now()->addDays(2)->toDateTimeString()]);
        (new FoundationMaintenance())->handle();
        (new FoundationMaintenance())->handle();
        $jobs = Queue::getJobs(queue: 'privacy');
        $this->assertCount(2, $jobs);
        (new SendDeletionNotice($request->id, 'reminder'))->handle();
        $this->assertTrue(str_contains($mail->Subject, 'Reminder'));
        $this->postJson('/api/v1/account/deletion-cancellations', ['cancellation_token' => $this->challenge($user)])->assertOk();
        (new SendDeletionNotice($request->id, 'reminder'))->handle();
        (new SendDeletionNotice($request->id, 'cancelled'))->handle();
        $this->assertSame(3, $mail->calls);
        $this->assertTrue(str_contains($mail->Subject, 'cancelled'));

        $second = $this->schedule($user);
        query('privacy_requests')->where('id', $second->id)->update(['delete_at' => now()->subSeconds(1)->toDateTimeString()]);
        (new FoundationMaintenance())->handle();
        (new ProcessPrivacyRequest($second->id))->handle();
        $this->assertSame(null, User::find($user->id));
        $jobs = Queue::getJobs(queue: 'privacy');
        $completed = array_values(array_filter($jobs, fn($job) => $job->getCallback() === SendDeletionNotice::class
            && $job->getParameters()[1] === 'completed'));
        $this->assertCount(1, $completed);
        $args = $completed[0]->getParameters();
        $this->assertSame($user->email, Hash::decrypt($args[2]));
        (new SendDeletionNotice(...$args))->handle();
        $this->assertTrue(str_contains($mail->Subject, 'has been deleted'));
    }

    public function testForgottenPasswordCanBeResetWithoutRestoringAccess(): void
    {
        $user = $this->makeUser();
        $this->schedule($user);
        $old = $this->challenge($user);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        $token = bin2hex(random_bytes(32));
        query('password_reset_tokens')->where('email', $user->email)->update(['token' => Hash::password($token)]);
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'token' => $token,
            'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'])->assertOk();
        $this->postJson('/api/v1/account/deletion-cancellations', ['cancellation_token' => $old])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'NewPassword123!'])
            ->assertOk()->assertJsonPath('data.deletion_pending', true);
        $this->assertSame('deleting', $user->refresh()->status);
    }

    public function testEmailSchedulingPreservesBanAndRejectsExpiredProof(): void
    {
        $user = $this->makeUser();
        $user->update(['status' => 'banned']);
        $link = AccountSecurity::issue($user->id, 'email_deletion', 3600);
        $this->postJson('/api/v1/account/deletion-confirmations', ['token' => $link, 'timing' => 'immediate'])
            ->assertAccepted()->assertJsonPath('data.status', 'scheduled');
        $token = $this->challenge($user);
        query('account_action_tokens')->where('purpose', 'cancel_deletion')->update(['expires_at' => now()->subSeconds(1)->toDateTimeString()]);
        $this->postJson('/api/v1/account/deletion-cancellations', ['cancellation_token' => $token])->assertStatus(422);
        $this->postJson('/api/v1/account/deletion-cancellations', ['cancellation_token' => $this->challenge($user)])->assertOk();
        $this->assertSame('banned', $user->refresh()->status);
    }
}
