import { Link, router, useForm } from "@inertiajs/react";
import { ArrowLeft, RefreshCw } from "lucide-react";
import {
  DetailFields,
  DetailScreen,
  RelatedLinks,
  type DetailProps,
} from "@/components/staff/detail";
import { FormPanel } from "@/components/staff/form-panel";
import { ReasonField } from "@/components/staff/review-forms";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useApp } from "@/contexts/app";

const progress = {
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
    idempotency_key: string;
    list_url: string;
    deletion_status: keyof typeof progress | null;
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
        {status !== "completed" && (
          <Button variant="secondary" onClick={() => router.reload()}>
            <RefreshCw /> Refresh status
          </Button>
        )}
      </div>
      <Alert variant={progress[status].variant}>
        {progress[status].message}
      </Alert>
      <RelatedLinks links={props.links ?? []} />
      <DetailFields fields={props.fields} title="Request details" />
      {retry}
    </div>
  );
}
