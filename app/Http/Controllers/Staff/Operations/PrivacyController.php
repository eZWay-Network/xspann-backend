<?php

namespace App\Http\Controllers\Staff\Operations;

use App\Http\Requests\Staff\{ListFilters, PrivacyRetryRequest};
use App\Http\Resources\Staff\Records;
use App\Services\Staff\{Context, Operations};
use Inertia\Facades\Inertia;
use Spark\Facades\DB;
use Spark\Http\{Request, Response};

final class PrivacyController
{
    private const COLUMNS = ['id', 'reference', 'kind', 'status', 'attempts', 'error_code', 'delete_at', 'reminder_queued_at', 'cancelled_at', 'expires_at', 'completed_at', 'created_at', 'updated_at'];

    public function index(Request $request): Response
    {
        $choices = ['kind' => ['export', 'deletion'], 'status' => ['scheduled', 'cancelled', 'pending', 'processing', 'failed', 'ready', 'completed', 'expired']];
        $filters = ListFilters::read($request, $choices);
        $query = DB::table('privacy_requests')->select([...self::COLUMNS, 'user_id']);
        $canViewUsers = Context::from($request)->can('users.view');
        foreach (['kind', 'status'] as $key) {
            if (!empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($filters['q'] !== '') {
            $query->where(function ($query) use ($filters, $canViewUsers): void {
                $query->where('reference', $filters['q']);
                if (ctype_digit($filters['q'])) {
                    $query->orWhere('id', (int) $filters['q']);
                }
                if ($canViewUsers) {
                    $query->orWhereIn('user_id', DB::table('users')->select('id')->where('username', ltrim($filters['q'], '@')));
                }
            });
        }
        $counts = array_fill_keys(['scheduled', 'cancelled', 'pending', 'processing', 'failed', 'completed'], 0);
        foreach (DB::table('privacy_requests')->where('kind', 'deletion')->selectRaw('status, COUNT(*) AS total')->groupBy('status')->get() as $row) {
            $counts[$row->status] = (int) $row->total;
        }

        return Inertia::render('operations/privacy/index', Records::listing($query, $filters,
            fn ($row) => Records::row($row, ucfirst($row->kind) . ($canViewUsers && $row->user_id ? ' · User #' . $row->user_id : ''),
                (string) route('staff.privacy.show', ['privacyRequest' => $row->id]), $row->status,
                $row->status === 'scheduled' ? 'Delete on ' . carbon($row->delete_at)->utc()->format('M j, Y · H:i') . ' UTC' : $row->reference),
            'staff.privacy.index', $choices) + ['page' => ['title' => 'Privacy requests', 'breadcrumbs' => []],
                'deletion_counts' => $counts,
                'description' => 'Track account deletions and private exports. Search by request ID, reference or current username.']);
    }

    public function show(Request $request, int $privacyRequest): Response
    {
        $row = DB::table('privacy_requests')->select([...self::COLUMNS, 'user_id'])->where('id', $privacyRequest)->firstOrFail();
        $context = Context::from($request);
        $deletion = $row->kind === 'deletion';
        $links = [];
        $fields = Records::fields($row, array_diff(self::COLUMNS, ['delete_at', 'reminder_queued_at', 'cancelled_at']));
        if ($deletion) {
            $event = DB::table('audit_events')->where('target_type', 'privacy_request')->where('target_id', $privacyRequest)
                ->where('action', 'privacy.deletion.requested')->first();
            $row->requested_by = match ($event?->actor_type) {
                'staff' => 'Staff',
                'user' => 'Account owner',
                default => 'Unavailable',
            };
            $columns = ['requested_by', 'reference', 'created_at', 'updated_at', 'attempts'];
            if ($event?->actor_type === 'staff' && $context->can('users.delete')) {
                $row->requested_by .= $event->actor_id ? ' #' . $event->actor_id : '';
                $row->reason = json_decode($event->context, true)['reason'] ?? null;
                $columns[] = 'reason';
            }
            if ($row->user_id && $context->can('users.view')) {
                $links[] = ['label' => 'User #' . $row->user_id, 'url' => (string) route('staff.users.show', ['user' => $row->user_id])];
            }
            if ($row->delete_at && $row->status !== 'scheduled') {
                $row->original_deadline_at = $row->delete_at;
                $columns[] = 'original_deadline_at';
            }
            if ($row->reminder_queued_at) {
                $columns[] = 'reminder_queued_at';
            }
            if ($row->cancelled_at) {
                $columns[] = 'cancelled_at';
                $cancel = DB::table('audit_events')->where('target_type', 'privacy_request')->where('target_id', $privacyRequest)
                    ->where('action', 'privacy.deletion.cancelled')->first();
                $row->cancelled_by = $cancel?->actor_type === 'staff' ? 'Staff' : 'Account owner';
                $columns[] = 'cancelled_by';
                if ($cancel?->actor_type === 'staff' && $context->can('users.delete')) {
                    $row->cancelled_by .= ' #' . $cancel->actor_id;
                    $row->cancellation_reason = json_decode($cancel->context, true)['reason'] ?? null;
                    $columns[] = 'cancellation_reason';
                }
            }
            $columns[] = $row->status === 'completed' ? 'completed_at' : 'status';
            if ($row->error_code) {
                $columns[] = 'error_code';
            }
            $fields = Records::fields($row, $columns);
        }

        return Inertia::render('operations/privacy/show', [
            'page' => ['title' => ($deletion ? 'Account deletion #' : 'Privacy request #') . $privacyRequest, 'breadcrumbs' => []],
            'fields' => $fields,
            'links' => $links,
            'cancel_url' => $deletion && $row->status === 'scheduled' && $row->delete_at > now()->toDateTimeString()
                && $context->can('users.delete') ? (string) route('api.v1.staff.privacy.cancel', ['privacyRequest' => $privacyRequest]) : null,
            'deadline' => $row->status === 'scheduled' ? Records::date($row->delete_at) : null,
            'deletion_status' => $deletion ? $row->status : null,
            'list_url' => (string) route('staff.privacy.index'),
            'retry_url' => $row->status === 'failed' && $context->can('privacy.retry') ? (string) route('staff.privacy.retry', ['privacyRequest' => $privacyRequest]) : null,
            'idempotency_key' => bin2hex(random_bytes(16)),
        ]);
    }

    public function retry(PrivacyRetryRequest $request, int $privacyRequest): Response
    {
        $id = Operations::privacyRetry(Context::from($request), $privacyRequest, $request->validated()->toArray());
        Inertia::flash('success', 'Privacy retry queued. Follow its recorded outcome here.');

        return Inertia::redirect((string) route('staff.operations.show', ['operation' => $id]), 303);
    }
}
