<?php

namespace App\Http;

/** Request and response examples for the Step 1 account and operator API. */
class FoundationApiReference
{
    public static function catalog(): array
    {
        $result = [];
        $add = function ($action, $group, $title, $description, $response, $status = '200', $rules = [], $example = [], $limit = null, $errors = []) use (&$result): void {
            $result[$action] = compact('group', 'title', 'description', 'response', 'status', 'rules', 'example', 'limit', 'errors');
        };
        $requiredPolicies = array_map(fn($document) => $document['version'], array_filter(config('policies.documents'), fn($document) => $document['required']));
        $proof = ['proof' => ['sometimes', 'required', 'string', 'max:128']];
        $proofTransport = ' Supply the proof in X-Reauth-Proof or the backward-compatible proof JSON field. At least one is required; if both are supplied they must match.';
        $version = ['version' => ['required', 'integer', 'min:1']];
        $reason = ['reason' => ['required', 'string', 'min:3', 'max:2000']];
        $conflict = ['409' => 'Already reviewed, duplicate appeal, or stale version. Reload before retrying.'];

        $add('AccountController@policies', 'Account safety', 'Read current policy versions', 'Public policy URLs and version identifiers; accept required versions during signup. Marketing is optional. The pilot minimum age is 18. Rights confirmation is a declaration, not copyright clearance.', [
            'minimum_age' => config('policies.minimum_age'),
            'policies' => config('policies.documents'),
            'rights_version' => config('policies.rights_version'),
            'rights_declaration' => 'I own or have permission for the video, audio, music and people shown, including any reuse I enable. I understand that selecting audio does not establish copyright clearance.',
        ]);
        $add(
            'AccountController@onboarding',
            'Account safety',
            'Complete social enrollment',
            'Use the opaque onboarding_token from social sign-in, not a bearer access token. It expires after ten minutes and is single-use. Requires an adult date_of_birth and all current required policies. Returns a normal session only after successful enrollment; invalid age/policies do not consume the token.',
            ['user' => '$AccountProfile', 'restricted_access' => false, 'token' => '<access-token>', 'token_expires_at' => '2026-11-28T12:00:00Z'],
            '200',
            ['onboarding_token' => ['required', 'string', 'max:128'], 'date_of_birth' => ['required', 'string'], 'accepted_policies' => ['required', 'array']],
            ['onboarding_token' => '<signup-token>', 'date_of_birth' => '1990-01-01', 'accepted_policies' => $requiredPolicies]
        );
        $add(
            'AccountController@acceptPolicies',
            'Account safety',
            'Record policy acceptance',
            'Available to verified restricted accounts too. Supply known policy names and their current versions. Acceptance is idempotent; the original timestamp is retained. This does not enroll users in artist messaging or authorize marketing delivery.',
            ['message' => 'Policy acceptance recorded.'],
            '200',
            ['accepted_policies' => ['required', 'array']],
            ['accepted_policies' => $requiredPolicies]
        );
        $add(
            'AccountController@reauthenticate',
            'Account safety',
            'Confirm a sensitive action',
            'Use exactly one credential: password or a Google ID token issued within five minutes for the already linked identity. Proof expires in five minutes, is bound to the current bearer session and purpose, and can be consumed once. Staff access uses browser password login; purpose=staff is rejected here. Suspended verified users may request privacy proofs.',
            ['proof' => '<single-use-proof>', 'purpose' => 'export_data', 'expires_at' => '2026-10-29T12:05:00Z', 'staff_access_expires_at' => null],
            '200',
            ['purpose' => ['required', ['in' => ['delete_account', 'export_data']]], 'password' => ['nullable', 'string', 'max:1024'], 'google_token' => ['nullable', 'string', 'max:8192'], 'mfa_code' => ['nullable', 'string', 'max:6']],
            ['purpose' => 'export_data', 'password' => '<password>']
        );
        $add(
            'PrivacyController@deleteAccount',
            'Privacy',
            'Request account deletion',
            'After explicit confirmation, call POST /auth/reauthenticate with purpose=delete_account and either the password or a fresh linked Google token. Use the same bearer session within five minutes.' . $proofTransport . ' A 202 response is irreversible. Save the private reference for POST /account/deletion-status, clear local credentials and stop authenticated requests. Access ends immediately. Background cleanup handles subscriptions, media and personal records. Report and audit evidence follow retention policy.',
            ['reference' => '<request-reference>', 'status' => 'pending'],
            '202',
            $proof,
            ['proof' => '<delete-account-proof>'],
            null,
            ['409' => 'Another active super admin is required.', '422' => 'Missing, expired, mismatched or consumed proof. Reauthenticate for deletion.']
        );
        $add(
            'PrivacyController@requestDeletionEmail',
            'Privacy',
            'Request deletion by email',
            'Public recovery path for users who cannot access their account. Always returns the same 202 response for valid email input. Sends an expiring confirmation only to the registered address. Requesting a link does not delete anything.',
            ['message' => 'If the account is eligible, a confirmation email will be sent.'],
            '202',
            ['email' => ['required', 'email', 'max:255']],
            ['email' => 'alex@example.com']
        );
        $add(
            'PrivacyController@confirmDeletion',
            'Privacy',
            'Confirm emailed deletion request',
            'POST the token from the emailed link after explicit confirmation. Opening the link never deletes an account. The token is valid for one hour and one use. On 202, access ends immediately and deletion is irreversible. Save the private reference for POST /account/deletion-status.',
            ['reference' => '<request-reference>', 'status' => 'pending'],
            '202',
            ['token' => ['required', 'string', 'max:128']],
            ['token' => '<email-token>'],
            null,
            ['409' => 'Another active super admin is required.', '422' => 'Invalid, expired or consumed email token.']
        );
        $add(
            'PrivacyController@deletionStatus',
            'Privacy',
            'Check account deletion status',
            'After sign-out, send the private reference from the accepted deletion in the JSON body. Keep it out of URLs and logs. Returns only pending, processing, failed (cleanup can retry) or completed. Access stays revoked throughout. Completed receipts expire after ' . config('policies.completed_privacy_retention_days', 30) . ' days.',
            ['status' => 'completed'],
            '200',
            ['reference' => ['required', 'string', 'size:40']],
            ['reference' => '<request-reference>'],
            null,
            ['404' => 'Unknown or expired deletion receipt.']
        );
        $add(
            'PrivacyController@staffDeletion',
            'Privacy',
            'Permanently delete a user as staff',
            'Staff workspace only. Requires a super admin browser session, CSRF header and the acting staff password. Confirm the exact username without @ and send target_version from the user detail page. The reason is audited. Access ends immediately and cleanup runs asynchronously. This cannot be restored through moderation. Follow request_url in the staff workspace to track progress.',
            ['reference' => '<request-reference>', 'status' => 'pending', 'request_url' => url('/operations/privacy/1')],
            '202',
            \App\Http\Requests\Staff\AccountDeletionRequest::class,
            ['username' => 'alex', 'target_version' => 1, 'reason' => 'Verified account closure request', 'password' => '<staff-password>'],
            null,
            [
                '401' => 'Missing or expired staff session.',
                '403' => 'Insufficient permission or attempted self-deletion.',
                '409' => 'Account changed, already deleting or protected as the last admin.',
                '419' => 'Invalid CSRF token. Refresh the staff page.',
                '422' => 'Invalid confirmation fields or staff password.',
            ]
        );
        $add(
            'PrivacyController@export',
            'Privacy',
            'Request your data export',
            'Consumes an export_data proof. At most one export is pending per account; another valid proof returns that pending request. Export includes own profile, content metadata, activity and policy/report records, excluding credentials, staff secrets and other users private evidence. Media files are not bundled.' . $proofTransport,
            ['id' => 1, 'reference' => '<request-reference>', 'status' => 'pending'],
            '202',
            $proof,
            ['proof' => '<export-proof>']
        );
        $add(
            'PrivacyController@status',
            'Privacy',
            'Read your export status',
            'Owner only, including suspended verified accounts. States: pending, processing, ready, failed, expired. A ready export is encrypted in private storage, retained for 24 hours, and has a five-minute signed download URL that still requires the same owner to authenticate.',
            ['id' => 1, 'reference' => '<request-reference>', 'status' => 'ready', 'download_url' => '/api/v1/me/export-requests/1/download?expires=<unix-time>&signature=<signature>', 'expires_at' => '2026-10-30T12:00:00Z']
        );
        $add(
            'PrivacyController@download',
            'Privacy',
            'Download your private data',
            'Use the exact download_url from the status response and send your bearer token. Returns an application/json attachment with Cache-Control: no-store. Another account, an altered signature or an expired link cannot download it. The response body is the export itself, without a data envelope.',
            ['generated_at' => '2026-10-29T12:00:00Z', 'account' => ['id' => 1, 'username' => 'alex'], 'date_of_birth' => '1990-01-01', 'policy_acceptances' => [], 'videos' => []],
            '200',
            ['expires' => ['required', 'integer'], 'signature' => ['required', 'string', 'max:64']]
        );
        $add(
            'AudioController@update',
            'Audio library',
            'Update your sound',
            'Owner may change title and explicit reuse_allowed only. Source, creator and file cannot be replaced. Original-sound permission is synchronized with its source video. Withdrawal stops new reuse; existing rendered clips retain their embedded soundtrack.',
            '$Audio',
            '200',
            ['title' => ['sometimes', 'required', 'string', 'max:120'], 'reuse_allowed' => ['sometimes', 'required', 'boolean']],
            ['reuse_allowed' => false]
        );
        $add('AudioController@destroy', 'Audio library', 'Remove your sound', 'Owner only. Stops new selection immediately and queues idempotent file cleanup. Existing rendered videos keep embedded audio; their audio_id is cleared when cleanup removes the audio row. Rights restrictions use moderation and propagate separately.', ['message' => 'Audio deleted'], '202');
        $report = ['id' => 1, 'target_type' => 'video', 'target_id' => 2, 'reason' => 'Copyright concern', 'status' => 'open', 'version' => 1, 'created_at' => '2026-10-29T12:00:00Z'];
        $add('ModerationController@ownReport', 'Moderation', 'Read your report status', 'Only the reporter can read this status. No other private evidence, reviewer identity or internal notes are returned. Available to verified restricted accounts.', ['id' => 1, 'status' => 'resolved', 'version' => 2]);
        $add(
            'ModerationController@ownDecisions',
            'Moderation',
            'Read decisions about your account',
            'Read your own decision identifiers, action, reason and active status, including while suspended. Use an active restriction decision ID to submit an appeal. No reporter identity or evidence is included.',
            ['id' => 1, 'action' => 'restrict', 'reason' => 'Rights could not be confirmed.', 'active' => true, 'created_at' => '2026-10-29T12:00:00Z'],
            '200',
            [],
            [],
            20
        );
        $add(
            'ModerationController@appeal',
            'Moderation',
            'Appeal your restriction',
            'Available to the subject of an active restriction, including suspended verified accounts. One appeal per decision. Supply a concise explanation; an independent staff reviewer decides it. Another user cannot appeal your decision.',
            ['id' => 1, 'status' => 'open', 'version' => 1],
            '201',
            ['decision_id' => ['required', 'integer', 'min:1'], 'explanation' => ['required', 'string', 'min:3', 'max:4000']],
            ['decision_id' => 1, 'explanation' => 'I can provide the license for this recording.'],
            null,
            $conflict
        );
        $appeal = ['id' => 1, 'decision_id' => 1, 'explanation' => 'Please review my license.', 'status' => 'open', 'resolution' => null, 'version' => 1, 'created_at' => '2026-10-29T12:00:00Z', 'updated_at' => '2026-10-29T12:00:00Z'];
        $add('ModerationController@ownAppeals', 'Moderation', 'Read your appeal outcomes', 'Only your own appeals, explanations and decisions. Available to restricted verified accounts. States are open, upheld and overturned; pagination is bounded.', $appeal, '200', [], [], 20);

        return $result;
    }
}
