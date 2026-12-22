import { Link, router, useForm } from "@inertiajs/react";
import { ArrowLeft, RefreshCw } from "lucide-react";
import {
  DetailFields,
  DetailScreen,
  RelatedLinks,
  type DetailProps,
} from "@/components/staff/detail";
import { DeleteAccount } from "@/components/staff/delete-account";
import { FormPanel } from "@/components/staff/form-panel";
import { ReasonField } from "@/components/staff/review-forms";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useApp } from "@/contexts/app";

const progress = {
  scheduled: {
    variant: "info",
    message:
      "The account is hidden. The owner can cancel by signing in before the deadline.",
  },
  cancelled: {
    variant: "success",
    message:
      "Deletion cancelled. Existing restrictions still apply. Subscription renewal and staff access remain off.",
  },
  pending: {
    variant: "info",
    message: "Access revoked. Account cleanup is queued.",
  },
  processing: {
    variant: "info",
    message: "Access revoked. Account cleanup is in progress.",
  },
  failed: {
    variant: "error",
    message:
      "Cleanup failed. Access remains revoked. Check the cause before retrying.",
  },
  completed: {
    variant: "success",
    message:
      "Account deleted. This receipt remains available during the retention period.",
  },
} as const;

export default function Privacy(
  props: DetailProps & {
    retry_url: string | null;
    cancel_url: string | null;
    deadline: string | null;
    idempotency_key: string;
    list_url: string;
    deletion_status: string | null;
  },
) {
  const form = useForm({ reason: "", idempotency_key: props.idempotency_key });
  const retry = props.retry_url && (
    <FormPanel
      title="Retry failed request"
      description="Confirm the underlying issue has been addressed. The worker rechecks permission and records the outcome."
      busy={form.processing}
      errors={form.errors}
      submit="Queue retry"
      onSubmit={(event) => {
        event.preventDefault();
        form.post(props.retry_url!);
      }}
    >
      <ReasonField
        value={form.data.reason}
        onChange={(value) => form.setData("reason", value)}
      />
    </FormPanel>
  );
  const { page } = useApp();
  const status = props.deletion_status;
  if (!status) return <DetailScreen {...props}>{retry}</DetailScreen>;

  // A newly deployed API can send a status an older admin tab hasn't seen.
  const current = Object.entries(progress).find(([key]) => key === status)?.[1];

  return (
    <div className="space-y-5">
      <Link
        href={props.list_url}
        data={{ kind: "deletion" }}
        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft className="size-4" /> Account deletions
      </Link>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold tracking-tight">{page.title}</h1>
        {status !== "completed" && status !== "cancelled" && (
          <Button variant="secondary" onClick={() => router.reload()}>
            <RefreshCw /> Refresh status
          </Button>
        )}
      </div>
      {status === "scheduled" && props.deadline ? (
        <section className="surface flex flex-wrap items-center justify-between gap-4 p-5">
          <div className="space-y-1">
            <h2 className="text-sm font-medium text-muted-foreground">
              Permanent deletion
            </h2>
            <time
              className="block text-lg font-semibold tracking-tight"
              dateTime={props.deadline}
            >
              {new Date(props.deadline).toLocaleString(undefined, {
                day: "numeric",
                month: "short",
                year: "numeric",
                hour: "numeric",
                minute: "2-digit",
                second: "2-digit",
                timeZoneName: "short",
              })}
            </time>
            <p className="text-description">
              {Date.parse(props.deadline) <= Date.now()
                ? "The cancellation window has closed. Cleanup is due."
                : progress.scheduled.message}
            </p>
          </div>
          {props.cancel_url && (
            <DeleteAccount
              target={{ url: props.cancel_url, request: page.title }}
            />
          )}
        </section>
      ) : (
        <Alert variant={current?.variant ?? "info"}>
          {current?.message ??
            "This deletion status is unfamiliar. Refresh the page to check for updates."}
        </Alert>
      )}
      <RelatedLinks links={props.links ?? []} />
      <DetailFields fields={props.fields} title="Request details" />
      {retry}
    </div>
  );
}
