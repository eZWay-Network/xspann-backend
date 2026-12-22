import { Link } from "@inertiajs/react";
import {
  CalendarClock,
  Undo2,
  CircleCheck,
  CircleAlert,
  Clock3,
  RefreshCw,
} from "lucide-react";
import {
  RecordsScreen,
  type RecordsProps,
} from "@/components/staff/records-screen";
import { cn } from "@/lib/utils";

const stages = [
  ["scheduled", "Scheduled", CalendarClock, "text-primary"],
  ["pending", "Queued", Clock3, "text-warning"],
  ["processing", "Processing", RefreshCw, "text-primary"],
  ["failed", "Failed", CircleAlert, "text-destructive"],
  ["completed", "Completed", CircleCheck, "text-success"],
  ["cancelled", "Cancelled", Undo2, "text-muted-foreground"],
] as const;

export default function PrivacyRequests(
  props: RecordsProps & {
    deletion_counts: Record<(typeof stages)[number][0], number>;
  },
) {
  return (
    <RecordsScreen
      {...props}
      emptyState={{
        noun: "requests",
        description: "Deletion and export requests will appear here.",
      }}
    >
      <section className="space-y-2">
        <h2 className="text-sm font-semibold">Account deletions</h2>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
          {stages.map(([status, label, Icon, color]) => {
            const active =
              props.filters.kind === "deletion" &&
              props.filters.status === status;
            return (
              <Link
                key={status}
                href={props.list_url}
                data={{ kind: "deletion", status }}
                aria-current={active ? "page" : undefined}
                className={cn(
                  "surface focus-ring flex items-center justify-between gap-1 p-3 hover:border-primary/50",
                  active && "border-primary bg-accent",
                )}
              >
                <div>
                  <span className="text-xs font-medium text-muted-foreground">
                    {label}
                  </span>
                  <strong className="block text-2xl tabular-nums">
                    {props.deletion_counts[status].toLocaleString()}
                  </strong>
                </div>
                <Icon className={cn("size-5", color)} />
              </Link>
            );
          })}
        </div>
      </section>
    </RecordsScreen>
  );
}
