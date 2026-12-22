<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\{AccountDeletionRequest, CancelDeletionRequest};
use App\Jobs\SendDeletionConfirmation;
use App\Services\{AuditTrail, DeletionSchedule, PrivacyRequests};
use App\Services\Staff\Context;
use Spark\Facades\Hash;
use Spark\Foundation\Exceptions\ValidationException;
use Spark\Http\{Request, Response};

class PrivacyController extends Controller
{
    public function deleteAccount(Request $request): Response
    {
        $input = $request->validate(['timing' => ['sometimes', 'required', 'string', 'in:scheduled,immediate']], $request->post()->all());
        $record = PrivacyRequests::request($request->user(), 'deletion', $this->proof($request), ($input['timing'] ?? '') === 'immediate');

        return $this->accepted($record);
    }

    public function requestDeletionEmail(Request $request): Response
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:255']]);
        SendDeletionConfirmation::dispatch(Hash::encrypt($input->email()))->onQueue('privacy')->send();

        return json(['data' => ['message' => 'If the account is eligible, a confirmation email will be sent.']], 202);
    }

    public function confirmDeletion(Request $request): Response
    {
        $input = $request->validate(['token' => ['required', 'string', 'max:128']]);
        $record = PrivacyRequests::confirmDeletion($input->token);

        return $this->accepted($record);
    }

    private function accepted(object $record, bool $staff = false): Response
    {
        $data = ['reference' => $record->reference, 'status' => $record->status];
        if ($record->delete_at) {
            $data['delete_at'] = DeletionSchedule::deadline($record);
        }
        if ($staff) {
            $data['request_url'] = (string) route('staff.privacy.show', ['privacyRequest' => $record->id]);
        }

        return json(['data' => $data], Response::STATUS_ACCEPTED)->setHeader('Cache-Control', 'no-store');
    }

    public function deletionStatus(Request $request): Response
    {
        $input = $request->validate(['reference' => ['required', 'string', 'size:40']], $request->post()->all());
        $record = query('privacy_requests')->where('kind', 'deletion')->where('reference', $input->reference)->first();
        abort_unless($record !== null, 404, 'Deletion request not found.');

        $data = ['status' => $record->status];
        if ($record->status === 'scheduled') {
            $data['delete_at'] = DeletionSchedule::deadline($record);
        }

        return json(['data' => $data])->setHeader('Cache-Control', 'no-store');
    }

    public function cancelDeletion(Request $request): Response
    {
        $input = $request->validate(['cancellation_token' => ['required', 'string', 'size:64']], $request->post()->all());
        DeletionSchedule::cancel($input->cancellation_token);

        return json(['data' => ['status' => 'cancelled']])->setHeader('Cache-Control', 'no-store');
    }

    public function staffCancelDeletion(CancelDeletionRequest $request, string $privacyRequest): Response
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,14}$/D', $privacyRequest), 404);
        abort_if($request->getQueryParams()->count() > 0, 422, 'Send confirmation fields in the request body.');
        DeletionSchedule::staffCancel(Context::from($request), (int) $privacyRequest, $request->validated()->toArray());

        return json(['data' => ['status' => 'cancelled']])->setHeader('Cache-Control', 'no-store');
    }

    public function staffDeletion(AccountDeletionRequest $request, string $user): Response
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,14}$/D', $user), 404, 'Account not found.');
        abort_if($request->getQueryParams()->count() > 0, 422, 'Send confirmation fields in the request body.');
        $record = PrivacyRequests::staffDeletion(Context::from($request), (int) $user, $request->validated()->toArray());

        return $this->accepted($record, staff: true);
    }

    public function export(Request $request): Response
    {
        $record = PrivacyRequests::request($request->user(), 'export', $this->proof($request));

        return json(['data' => ['id' => $record->id, 'reference' => $record->reference, 'status' => $record->status]], 202);
    }

    private function proof(Request $request): string
    {
        $input = $request->all();
        $header = $request->header('X-Reauth-Proof');
        if ($header !== null) {
            if (array_key_exists('proof', $input) && $input['proof'] !== $header) {
                throw ValidationException::withMessages(['proof' => ['The header and body proofs must match when both are supplied.']]);
            }
            $input['proof'] = $header;
        }

        return $request->validate(['proof' => ['required', 'string', 'max:128']], $input)->proof;
    }

    private function owned(Request $request, int $export): object
    {
        $record = query('privacy_requests')->where('id', $export)->where('kind', 'export')->where('user_id', $request->user('id'))->first();
        abort_unless($record !== null, 404, 'Export not found.');
        if ($record->status === 'ready' && strtotime($record->expires_at) <= time()) {
            PrivacyRequests::removeExport($export);
            $record->status = 'expired';
        }

        return $record;
    }

    public function status(Request $request, int $export): Response
    {
        $record = $this->owned($request, $export);
        $expires = min(time() + 300, $record->expires_at ? strtotime($record->expires_at) : 0);
        $url = $record->status === 'ready' ? home_url("/api/v1/me/export-requests/$export/download?") . http_build_query([
            'expires' => $expires,
            'signature' => PrivacyRequests::signature($export, $request->user('id'), $expires),
        ]) : null;

        return json(['data' => ['id' => $export, 'reference' => $record->reference, 'status' => $record->status, 'download_url' => $url, 'expires_at' => $record->expires_at ? \Spark\Carbon::parse($record->expires_at) : null]])
            ->setHeader('Cache-Control', 'no-store');
    }

    public function download(Request $request, int $export): Response
    {
        $input = $request->validate(['expires' => ['required', 'integer'], 'signature' => ['required', 'string', 'max:64']]);
        $record = $this->owned($request, $export);

        abort_unless(
            $record->status === 'ready' && (int) $input->expires >= time() && (int) $input->expires <= time() + 300
            && hash_equals(PrivacyRequests::signature($export, $request->user('id'), (int) $input->expires), $input->signature),
            403,
            'This download link is invalid or expired.'
        );

        $contents = Hash::decrypt(
            storage('local')->get(PrivacyRequests::exportPath($export))
        );

        AuditTrail::record('privacy.export.downloaded', ['request_id' => $export], $request->user('id'));

        return response($contents, 200, ['Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="xpn-social-data.json"', 'Cache-Control' => 'no-store']);
    }
}
