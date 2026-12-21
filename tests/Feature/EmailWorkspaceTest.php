<?php

namespace Tests\Feature;

use App\Jobs\DeliverPromotionalEmail;
use App\Services\Communications;
use App\Services\Email\Transport;
use Spark\Utils\Mail;
use Tests\Support\StaffBrowser;
use Tests\TestCase;

class EmailWorkspaceTest extends TestCase
{
    use StaffBrowser;

    public function testCampaignSnapshotsSavedTemplateAndHonorsConsentAtDelivery(): void
    {
        $admin = $this->makeUser('admin');
        $subscriber = $this->makeUser('listener');
        $withdrawn = $this->makeUser('former');
        $this->browserAs($admin);
        $path = '/settings/email';
        $this->browserPage($path)->assertOk();
        foreach ([$subscriber, $withdrawn] as $user) {
            Communications::updatePreferences($user->id, ['promotional_email_enabled' => true]);
        }
        $content = ['name' => 'Listener news', 'subject' => 'Hello {{member.name}}', 'html_body' => '<p>News</p>',
            'text_body' => 'News', 'enabled' => true, 'version' => 1];
        $this->browserWrite("$path/templates/new", $content)->assertStatus(303);
        $slug = query('email_templates')->where('name', 'Listener news')->value('slug');
        $this->assertTrue(is_string($slug));
        $send = ['version' => 1, 'slug' => $slug, 'request_key' => str_repeat('a', 40)];
        $this->browserWrite("$path/campaigns", $send)->assertStatus(303);
        $this->browserWrite("$path/campaigns", $send)->assertStatus(303);
        $this->assertDatabaseCount('email_campaigns', 1);
        $this->assertDatabaseCount('email_deliveries', 2);
        $this->browserWrite("$path/templates/$slug", [...$content, 'subject' => 'New draft'])->assertStatus(303);
        Communications::updatePreferences($withdrawn->id, ['promotional_email_enabled' => false]);
        Communications::updatePreferences($withdrawn->id, ['promotional_email_enabled' => true]);
        $mail = new class extends Mail {
            public function send(): bool { return $this->preSend(); }
        };
        $this->app->instance(Mail::class, $mail);
        (new DeliverPromotionalEmail())->handle();
        (new DeliverPromotionalEmail())->handle();
        $this->assertSame('Hello Listener', $mail->Subject);
        $this->assertSame($subscriber->email, $mail->getToAddresses()[0][0]);
        $this->assertSame('skipped', query('email_deliveries')->where('user_id', $withdrawn->id)->value('status'));
        $this->browserPage($path)->assertOk();
        $token = query('email_subscriptions')->where('user_id', $subscriber->id)->value('token');
        $this->assertTrue(str_contains($mail->AltBody, "/email/unsubscribe/$token"));
        $this->get("/email/unsubscribe/$token")->assertOk();
        $this->browserWrite("/email/unsubscribe/$token")->assertOk();
        $this->assertFalse(Communications::preferences($subscriber->id)['promotional_email_enabled']);
    }

    public function testLogOnlyCampaignIsRecordedAsLogged(): void
    {
        $subscriber = $this->makeUser();
        $this->browserAs($subscriber);
        $this->browserWrite('/settings/email/delivery', [...Transport::settings(), 'transport' => 'log']);
        Communications::updatePreferences($subscriber->id, ['promotional_email_enabled' => true]);
        $this->browserWrite('/settings/email/campaigns', [
            'version' => 1, 'slug' => 'promotion', 'request_key' => str_repeat('b', 40),
        ]);
        (new DeliverPromotionalEmail())->handle();
        $this->assertSame('logged', query('email_deliveries')->where('user_id', $subscriber->id)->value('status'));
    }

    public function testTestMailSendsOnlyToOneValidatedRecipientAndReportsFailure(): void
    {
        $this->browserAs($this->makeUser());
        $mail = new class extends Mail {
            public int $calls = 0;
            public function send(): bool
            {
                return ++$this->calls === 1 && $this->preSend();
            }
        };
        $mail->addCC('previous@example.test');
        $this->app->instance(Mail::class, $mail);
        $path = '/settings/email/test';
        $this->assertBrowserRejected($this->browserWrite($path, ['recipient' => 'a@example.test,b@example.test']));
        $this->assertSame(0, $mail->calls);
        $this->browserWrite($path, ['recipient' => 'test@example.test'])->assertStatus(303);
        $this->assertSame(1, $mail->calls);
        $this->assertSame('test@example.test', $mail->getToAddresses()[0][0]);
        $this->assertSame([], $mail->getCcAddresses());
        $this->assertBrowserRejected($this->browserWrite($path, ['recipient' => 'another@example.test']));
        $this->assertSame(2, $mail->calls);
        $this->browserLogin($this->makeUser('reviewer'), 'moderator');
        $this->browserWrite($path, ['recipient' => 'staff@example.test'])->assertStatus(403);
        $this->assertSame(2, $mail->calls);
    }

    public function testCopyListsRoundTripAndOnlyApplyToMessagesThatAllowCopies(): void
    {
        $this->browserAs($this->makeUser());
        $path = '/settings/email/delivery';
        $data = [...Transport::settings(), 'cc' => 'one@example.test, two@example.test', 'bcc' => 'blind@example.test'];
        $this->browserWrite($path, $data)->assertStatus(303);
        $saved = Transport::settings();
        $this->assertSame($data['cc'], $saved['cc']);
        $this->assertSame($data['bcc'], $saved['bcc']);
        [$message] = Transport::prepareMessage('one@example.test', null, copies: true);
        $this->assertSame(['two@example.test'], array_column($message->getCcAddresses(), 0));
        $this->assertSame(['blind@example.test'], array_column($message->getBccAddresses(), 0));
        [$private] = Transport::prepareMessage('owner@example.test', null, copies: false);
        $this->assertSame([], $private->getCcAddresses());
        $this->assertSame([], $private->getBccAddresses());
        foreach (['not-an-email', 'TWO@example.test'] as $invalid) {
            $this->assertBrowserRejected($this->browserWrite($path, [...$saved, 'bcc' => $invalid]));
        }
        $this->browserWrite($path, [...$saved, 'cc' => '', 'bcc' => ''])->assertStatus(303);
        $this->assertSame('', Transport::settings()['cc']);
        $this->assertSame('', Transport::settings()['bcc']);
    }

    public function testSubscriptionRequiresExplicitPreferenceAndAccountLinksArePreserved(): void
    {
        $member = $this->makeUser();
        $path = '/api/v1/me/communication-preferences';
        $this->asUser($member)->getJson($path)->assertOk()->assertJsonPath('data.promotional_email_enabled', false);
        $this->patchJson($path, ['promotional_email_enabled' => 'yes'])->assertStatus(422);
        $this->patchJson($path, ['promotional_email_enabled' => true])->assertOk()->assertJsonPath('data.promotional_email_enabled', true);
        $this->browserAs($this->makeUser('admin'));
        $template = ['name' => 'Verification', 'subject' => 'Confirm your email', 'html_body' => '<p>Welcome</p>',
            'text_body' => '{{message}}', 'enabled' => true, 'version' => 1];
        $this->assertBrowserRejected($this->browserWrite('/settings/email/templates/verify', $template));
        $this->assertSame(1, (int) query('email_templates')->where('slug', 'verify')->value('version'));
    }

    public function testDeliverySettingsArePrivateVersionedAndAppliedToNewMail(): void
    {
        $this->browserAs($this->makeUser());
        $data = [...Transport::settings(), 'transport' => 'smtp', 'host' => 'smtp.example.test',
            'username' => 'sender', 'password' => 'fixture-only-password', 'from_address' => 'news@example.test'];
        $path = '/settings/email/delivery';
        $this->browserWrite($path, $data)->assertStatus(303);
        $this->assertSame(1, Transport::settings()['version']);
        $this->assertSame('', Transport::settings()['password']);
        $this->assertFalse(str_contains(query('email_transport')->value('configuration'), $data['password']));
        $this->assertSame('news@example.test', Transport::mailer()->From);
        $this->browserWrite($path, [...Transport::settings(), 'from_name' => 'Studio'])->assertStatus(303);
        $this->assertSame($data['password'], Transport::mailer()->Password);
        $this->assertBrowserRejected($this->browserWrite($path, $data));
        $this->assertBrowserRejected($this->browserWrite($path, [...Transport::settings(), 'host' => 'different.example.test']));
        $this->browserLogin($this->makeUser('moderator'), 'moderator');
        $this->browserPage('/settings/email')->assertStatus(403);
        $this->browserWrite($path, $data)->assertStatus(403);
    }
}
