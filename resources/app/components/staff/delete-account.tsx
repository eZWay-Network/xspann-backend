import { useState, type FormEvent } from "react";
import { router } from "@inertiajs/react";
import { Trash2, Undo2 } from "lucide-react";
import { ReasonField } from "@/components/staff/review-forms";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { toast } from "@/components/ui/toast";
import { useApp } from "@/contexts/app";

export type DeletionTarget = {
  url: string;
  username: string;
  target_version: number;
};

export function DeleteAccount({
  target,
}: {
  target: DeletionTarget | { url: string; request: string };
}) {
  const cancelling = "request" in target;
  const [immediate, setImmediate] = useState(false);
  const { csrf_token } = useApp();
  const [open, setOpen] = useState(false);
  const [username, setUsername] = useState("");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  function close() {
    setOpen(false);
    setImmediate(false);
    setUsername("");
    setReason("");
    setError("");
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || (!cancelling && username !== target.username)) return;
    const password = event.currentTarget.elements.namedItem(
      "password",
    ) as HTMLInputElement;
    const body = JSON.stringify({
      ...(!cancelling && {
        username,
        target_version: target.target_version,
        timing: immediate ? "immediate" : "scheduled",
      }),
      reason: reason.trim(),
      password: password.value,
    });
    password.value = "";
    setBusy(true);
    setError("");
    try {
      const response = await fetch(target.url, {
        method: "POST",
        credentials: "same-origin",
        redirect: "error",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-CSRF-TOKEN": csrf_token,
        },
        body,
      });
      const result = await response.json();
      if (cancelling && response.ok && result.data?.status === "cancelled") {
        close();
        toast.success("Deletion cancelled", "The owner can sign in again.");
        router.reload();
        return;
      }
      const url = result.data?.request_url;
      if (response.status === 202 && url) {
        close();
        toast.success("Deletion requested", "Account access has been revoked.");
        router.visit(url, { replace: true });
        return;
      }
      setError(
        Object.values<string[]>(result.errors ?? {}).flat()[0] ??
          result.message ??
          "Refresh the account before trying again.",
      );
    } catch {
      setError(
        "Could not confirm the result. Check Privacy requests before trying again.",
      );
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (busy) return;
        if (next) setOpen(true);
        else close();
      }}
    >
      <DialogTrigger
        render={
          <Button
            variant="secondary"
            className={
              cancelling ? "" : "text-destructive hover:bg-destructive-soft"
            }
          />
        }
      >
        {cancelling ? (
          <>
            <Undo2 /> Cancel deletion
          </>
        ) : (
          <>
            <Trash2 /> Delete account
          </>
        )}
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>
          {cancelling
            ? "Cancel scheduled deletion?"
            : `Delete @${target.username}?`}
        </DialogTitle>
        <DialogDescription className="mt-2">
          {cancelling
            ? `${target.request}. Confirm the owner’s request before restoring access. Existing restrictions remain in place.`
            : "The user will be signed out everywhere. Their profile will be hidden and subscription renewal will stop."}
        </DialogDescription>
        <form className="mt-5 space-y-4" onSubmit={submit}>
          {cancelling ? (
            <Alert variant="info">
              Renewal and staff access will stay off. This action is recorded in
              the audit log.
            </Alert>
          ) : (
            <fieldset className="space-y-2">
              <legend className="mb-2 text-sm font-medium">
                When should we delete the account?
              </legend>
              {[false, true].map((now) => (
                <label
                  key={String(now)}
                  className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-checked:border-primary has-checked:bg-accent"
                >
                  <input
                    className="mt-1 accent-primary"
                    type="radio"
                    name="timing"
                    checked={immediate === now}
                    onChange={() => setImmediate(now)}
                  />
                  <span className="text-sm">
                    <strong className="block font-medium">
                      {now ? "Immediately" : "In 30 days"}
                    </strong>
                    <span className="text-description">
                      {now
                        ? "Permanent cleanup starts now. This cannot be undone."
                        : "The owner or an authorized admin can cancel before the deadline."}
                    </span>
                  </span>
                </label>
              ))}
            </fieldset>
          )}
          <ReasonField
            label={
              cancelling ? "Reason for cancellation" : "Reason for deletion"
            }
            value={reason}
            onChange={setReason}
            maxLength={500}
          />
          {!cancelling && (
            <Field label={`Type ${target.username} to confirm`}>
              <Input
                value={username}
                onChange={(event) => setUsername(event.target.value)}
                required
                autoComplete="off"
                autoCapitalize="none"
                spellCheck={false}
              />
            </Field>
          )}
          <Field label="Your staff password" name="password">
            <Input
              name="password"
              type="password"
              required
              autoComplete="current-password"
              maxLength={1024}
            />
          </Field>
          {error && <Alert>{error}</Alert>}
          <div className="flex flex-wrap justify-end gap-2 pt-1">
            <Button
              variant="secondary"
              type="button"
              disabled={busy}
              onClick={close}
            >
              Go back
            </Button>
            <Button
              type="submit"
              variant={cancelling ? "primary" : "danger"}
              loading={busy}
              disabled={
                (!cancelling && username !== target.username) ||
                reason.trim().length < 5
              }
            >
              {cancelling
                ? "Confirm cancellation"
                : immediate
                  ? "Delete permanently"
                  : "Schedule deletion"}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}
