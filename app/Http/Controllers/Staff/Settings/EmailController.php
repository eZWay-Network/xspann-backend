<?php

namespace App\Http\Controllers\Staff\Settings;

use App\Http\Requests\Staff\{EmailCampaignRequest, EmailTemplateRequest, EmailTransportRequest, TestMailRequest};
use App\Services\AuditTrail;
use App\Services\Email\{Campaigns, Templates, Transport};
use App\Services\Staff\{Context, Sessions, StaffException, Team};
use Inertia\Facades\Inertia;
use Spark\Http\{Request, Response};

final class EmailController
{
    public function index(): Response
    {
        return Inertia::render('settings/email', [
            'page' => ['title' => 'Email studio', 'breadcrumbs' => []],
            'templates' => query('email_templates')->orderBy('name')->all(),
            'delivery' => Transport::settings(), 'audience' => Campaigns::audienceCounts(), 'segments' => Campaigns::segments(),
            'campaigns' => Campaigns::recent(), 'request_key' => bin2hex(random_bytes(20)),
            'app_name' => config('app.name'),
        ]);
    }

    private function write(Request $request, callable $action, string $message): Response
    {
        Team::locked(function () use ($request, $action): void {
            $context = Sessions::requireCurrent(Context::from($request));
            $context->authorize('email.manage');
            $action($context->user->id);
        });
        Inertia::flash('success', $message);
        return Inertia::redirect((string) route('staff.settings.email'), 303);
    }

    public function template(EmailTemplateRequest $request, string $slug): Response
    {
        $data = $request->validated()->toArray();
        return $this->write($request, function (int $actor) use ($slug, $data): void {
            $create = in_array($slug, ['new', 'new-notice'], true);
            $campaign = $create || Templates::campaignKind($slug) !== null;
            Templates::validate($data, $campaign);
            $data['enabled'] = !$campaign || filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN);
            $version = (int) $data['version'];
            $data['version'] = $version + 1;
            if ($create) {
                $slug = ($slug === 'new-notice' ? 'notice_' : 'promo_') . bin2hex(random_bytes(8));
                query('email_templates')->insert([...$data, 'slug' => $slug, 'version' => 1]);
            } elseif (query('email_templates')->where('slug', $slug)->where('version', $version)->update($data) !== 1) {
                throw new StaffException('The template changed. Reload before saving.', 409);
            }
            AuditTrail::record('email.template.updated', ['template' => $slug], $actor, 'staff');
        }, 'Email template saved.');
    }

    public function transport(EmailTransportRequest $request): Response
    {
        return $this->write($request, function (int $actor) use ($request): void {
            $data = $request->validated()->toArray();
            if ($data['transport'] === 'smtp' && empty($data['host'])) {
                throw new StaffException('Enter your SMTP host.', 422, 'host');
            }
            Transport::save($data);
            AuditTrail::record('email.transport.updated', [], $actor, 'staff');
        }, 'Delivery settings saved.');
    }

    public function testMail(TestMailRequest $request): Response
    {
        $recipient = $request->validated('recipient');
        $actor = Context::from($request)->user->id;
        AuditTrail::record('email.test.requested', [], $actor, 'staff');
        $transport = Transport::sendTest($recipient);
        $message = $transport === 'log'
            ? "Log mode recorded the test for $recipient. Choose a delivery transport to test an inbox."
            : "The $transport transport accepted the test for $recipient. Check the inbox or spam folder to confirm receipt.";
        Inertia::flash('test_mail', $message);
        return Inertia::redirect((string) route('staff.settings.email'), 303);
    }

    public function campaign(EmailCampaignRequest $request): Response
    {
        $data = $request->validated()->toArray();
        return $this->write($request, fn(int $actor) => Campaigns::queue(
            $data['request_key'], (int) $data['version'], $actor, $data['slug'], $data['segment'] ?? 'all'
        ), 'Email campaign queued.');
    }
}
