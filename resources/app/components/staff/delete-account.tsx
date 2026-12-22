import { useState, type FormEvent } from "react";
import { router } from "@inertiajs/react";
import { Trash2 } from "lucide-react";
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

export function DeleteAccount({ target }: { target: DeletionTarget }) {
  const { csrf_token } = useApp();
  const [open, setOpen] = useState(false);
  const [username, setUsername] = useState("");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  function close() {
    setOpen(false);
    setUsername("");
    setReason("");
    setError("");
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || username !== target.username) return;
    const password = event.currentTarget.elements.namedItem(
      "password",
    ) as HTMLInputElement;
    const body = JSON.stringify({
      username,
      target_version: target.target_version,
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
            className="text-destructive hover:bg-destructive-soft"
          />
        }
      >
        <Trash2 /> Delete account
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>Permanently delete @{target.username}?</DialogTitle>
        <DialogDescription className="mt-2">
          This immediately signs the user out on all devices and hides their
          profile. Background cleanup removes personal data and media and
          cancels subscriptions. Report evidence and audit records follow the
          retention policy.
        </DialogDescription>
        <form className="mt-5 space-y-4" onSubmit={submit}>
          <Alert>
            This cannot be undone. For a reversible restriction, use moderation.
          </Alert>
          <ReasonField
            label="Reason for deletion"
            value={reason}
            onChange={setReason}
            maxLength={500}
          />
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
              Cancel
            </Button>
            <Button
              type="submit"
              variant="danger"
              loading={busy}
              disabled={
                username !== target.username || reason.trim().length < 5
              }
            >
              Delete permanently
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}
