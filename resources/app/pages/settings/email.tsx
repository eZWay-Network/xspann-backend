import { useState } from "react";
import { useForm } from "@inertiajs/react";
import { Button } from "@/components/ui/button";
import { FormErrors } from "@/components/form-errors";

type Template = {
  slug: string;
  name: string;
  subject: string;
  html_body: string;
  text_body: string;
  enabled: number | boolean;
  version: number;
};
type Delivery = {
  transport: string;
  from_name: string;
  from_address: string;
  reply_name: string;
  reply_address: string;
  cc: string;
  bcc: string;
  host: string;
  port: string;
  username: string;
  password: string;
  encryption: string;
  version: number;
};
type CampaignKind = "promotion" | "notice";
const kindLabels = { promotion: "Promotional email", notice: "Service notice" };
function campaignKind(slug: string): CampaignKind | undefined {
  if (slug === "new" || slug.startsWith("promo")) return "promotion";
  if (slug === "new-notice" || slug.startsWith("notice_")) return "notice";
}

type Campaign = {
  kind: CampaignKind;
  segment: string;
  id: number;
  subject: string;
  created_at: string;
  counts: Record<string, number>;
};
type Props = {
  templates: Template[];
  delivery: Delivery;
  audience: Record<CampaignKind, Record<string, number>>;
  segments: Record<string, string>;
  campaigns: Campaign[];
  request_key: string;
  app_name: string;
};
const blank: Template = {
  slug: "new",
  name: "New promotional template",
  subject: "",
  html_body: "<p>Hello {{member.name}},</p>",
  text_body: "Hello {{member.name}},",
  enabled: true,
  version: 1,
};
const control = "field-control w-full";
const panel = "rounded-lg border bg-card p-5 space-y-4";
function Tabs<T extends string>({
  items,
  active,
  choose,
}: {
  items: readonly T[];
  active: T;
  choose: (value: T) => void;
}) {
  return (
    <div className="flex flex-wrap gap-1 border-b pb-2">
      {items.map((item) => (
        <Button
          key={item}
          type="button"
          size="sm"
          variant={active === item ? "secondary" : "ghost"}
          aria-pressed={active === item}
          onClick={() => choose(item)}
        >
          {item}
        </Button>
      ))}
    </div>
  );
}
function Editor({
  item,
  appName,
  onCreate,
}: {
  item: Template;
  appName: string;
  onCreate: (templates: Template[]) => void;
}) {
  const [tab, setTab] = useState<"Compose" | "Settings" | "Preview">("Compose");
  const kind = campaignKind(item.slug);
  const creating = item.slug === "new" || item.slug === "new-notice";
  const { slug, ...fields } = item;
  const f = useForm({ ...fields, enabled: Boolean(Number(fields.enabled)) });
  const vars = [
    "{{member.name}}",
    "{{app.name}}",
    ...(kind ? [] : ["{{message}}"]),
  ];
  const sample = (value: string) =>
    value
      .replaceAll("{{member.name}}", "Alex")
      .replaceAll("{{app.name}}", appName)
      .replaceAll(
        "{{message}}",
        "Your account instructions and personal link appear here.",
      );
  // Render only supported formatting in the isolated preview, including for unsaved input.
  const previewHtml = kind
    ? f.data.html_body
        .replace(
          /<a href="https:\/\/[a-z0-9.-]+(?::[0-9]+)?(?:[/?#][^"<>\s{}]*)?">/gi,
          "<u>",
        )
        .replaceAll("</a>", "</u>")
    : f.data.html_body;
  const escaped = sample(previewHtml)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replace(
      /&lt;(\/?(?:p|strong|em|h[1-3]|ul|ol|li|u)|br\s*\/?)&gt;/gi,
      "<$1>",
    );
  return (
    <form
      className={panel}
      onSubmit={(e) => {
        e.preventDefault();
        f.post("/settings/email/templates/" + slug, {
          preserveScroll: true,
          onSuccess: (page) => {
            if (creating) onCreate(page.props.templates as Template[]);
          },
        });
      }}
    >
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="text-xs text-muted-foreground">
            {kind ? kindLabels[kind] : "Account email"}
          </p>
          <h3 className="font-semibold">{item.name}</h3>
        </div>
        <Button size="sm" loading={f.processing} type="submit">
          {creating ? "Create template" : "Save template"}
        </Button>
      </div>
      <Tabs
        items={["Compose", "Settings", "Preview"] as const}
        active={tab}
        choose={setTab}
      />
      <FormErrors errors={f.errors} />
      {tab === "Compose" && (
        <>
          <label className="block text-sm">
            Subject
            <input
              required
              className={control}
              value={f.data.subject}
              onChange={(e) => f.setData("subject", e.target.value)}
            />
          </label>
          {(["html_body", "text_body"] as const).map((key, i) => (
            <label key={key} className="block text-sm">
              {i ? "Plain text" : "HTML body"}
              <textarea
                className={control + " min-h-32 py-3 font-mono text-sm"}
                value={f.data[key]}
                onChange={(e) => f.setData(key, e.target.value)}
              />
            </label>
          ))}
          <p className="text-xs text-muted-foreground">
            Available variables · {vars.join("  ")}
            {kind && " · HTTPS links are supported."}
            {!kind &&
              ". Include {{message}} in both bodies for the account link."}
          </p>
        </>
      )}
      {tab === "Settings" && (
        <>
          <label className="block text-sm">
            Template name
            <input
              className={control}
              value={f.data.name}
              onChange={(e) => f.setData("name", e.target.value)}
            />
          </label>
          {kind ? (
            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={f.data.enabled}
                onChange={(e) => f.setData("enabled", e.target.checked)}
              />
              Enabled for campaigns
            </label>
          ) : (
            <p className="text-sm">
              Required account email · Sent to the account owner.
            </p>
          )}
        </>
      )}
      {tab === "Preview" && (
        <>
          <h4 className="font-semibold">{sample(f.data.subject)}</h4>
          <iframe
            title="HTML email preview"
            sandbox=""
            className="min-h-40 w-full rounded border bg-white"
            srcDoc={
              '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'"><body>' +
              escaped +
              (kind === "promotion"
                ? "<p>Unsubscribe from promotional email</p>"
                : "") +
              "</body>"
            }
          />
          <p className="text-xs text-muted-foreground">Plain text</p>
          <pre className="whitespace-pre-wrap text-sm">
            {sample(f.data.text_body)}
            {kind === "promotion" && "\n\nUnsubscribe from promotional email"}
          </pre>
        </>
      )}
    </form>
  );
}
function DeliveryForm({ delivery }: { delivery: Delivery }) {
  const f = useForm(delivery);
  const input = (
    key: Exclude<keyof Delivery, "version">,
    label: string,
    type = "text",
  ) => (
    <label className="block text-sm">
      {label}
      <input
        type={type}
        multiple={key === "cc" || key === "bcc"}
        autoComplete={type === "password" ? "new-password" : "off"}
        className={control}
        value={f.data[key]}
        onChange={(e) => f.setData(key, e.target.value)}
      />
    </label>
  );
  return (
    <form
      className={panel}
      onSubmit={(e) => {
        e.preventDefault();
        f.post("/settings/email/delivery", {
          preserveScroll: true,
          onSuccess: () => f.setData("password", ""),
        });
      }}
    >
      <h3 className="font-semibold">Delivery settings</h3>
      <FormErrors errors={f.errors} />
      <div className="grid gap-4 sm:grid-cols-2">
        {input("from_name", "Sender name")}
        {input("from_address", "Sender email", "email")}
        {input("reply_name", "Reply-to name")}
        {input("reply_address", "Reply-to email", "email")}
        {input("cc", "CC", "email")}
        {input("bcc", "BCC", "email")}
        <p className="text-xs text-muted-foreground sm:col-span-2">
          Separate addresses with commas. Each test email and each subscriber’s
          promotional email includes these copies. CC addresses are visible to
          recipients. BCC addresses are hidden.
        </p>
        <label className="text-sm">
          Transport
          <select
            className={control}
            value={f.data.transport}
            onChange={(e) => f.setData("transport", e.target.value)}
          >
            {["smtp", "mail", "sendmail", "log"].map((k) => (
              <option key={k}>{k}</option>
            ))}
          </select>
        </label>
      </div>
      {f.data.transport === "smtp" && (
        <div className="grid gap-4 sm:grid-cols-2">
          {input("host", "SMTP host")}
          {input("port", "Port", "number")}
          <label className="text-sm">
            Encryption
            <select
              className={control}
              value={f.data.encryption}
              onChange={(e) => f.setData("encryption", e.target.value)}
            >
              {["tls", "ssl", "none"].map((k) => (
                <option key={k}>{k}</option>
              ))}
            </select>
          </label>
          {input("username", "SMTP username")}
          {input("password", "SMTP password", "password")}
          <p className="self-end text-xs text-muted-foreground">
            Leave the password blank to retain it for the same connection.
          </p>
        </div>
      )}
      <Button type="submit" size="sm" loading={f.processing}>
        Save delivery settings
      </Button>
    </form>
  );
}
function Campaigns({
  templates,
  segments,
  audience,
  campaigns,
  request_key,
}: Props) {
  const [kind, setKind] = useState<CampaignKind>("promotion");
  const [segment, setSegment] = useState("all");
  const enabled = templates.filter(
    (t) => campaignKind(t.slug) === kind && Number(t.enabled),
  );
  const [selected, select] = useState("");
  const template = enabled.find((t) => t.slug === selected) ?? enabled[0];
  const count = audience[kind][segment];
  const f = useForm({});
  return (
    <div className="space-y-5">
      <form
        className={panel}
        onSubmit={(e) => {
          e.preventDefault();
          if (template) {
            f.transform(() => ({
              slug: template.slug,
              segment,
              version: template.version,
              request_key,
            }));
            f.post("/settings/email/campaigns", { preserveScroll: true });
          }
        }}
      >
        <h3 className="font-semibold">Send an email campaign</h3>
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block text-sm">
            Message type
            <select
              className={control}
              value={kind}
              onChange={(e) => setKind(e.target.value as CampaignKind)}
            >
              {Object.entries(kindLabels).map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </select>
          </label>
          <label className="block text-sm">
            Audience segment
            <select
              className={control}
              value={segment}
              onChange={(e) => setSegment(e.target.value)}
            >
              {Object.entries(segments).map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </select>
          </label>
        </div>
        <FormErrors errors={f.errors} />
        <label className="block text-sm">
          Saved template
          <select
            className={control}
            disabled={!enabled.length}
            value={template?.slug ?? ""}
            onChange={(e) => select(e.target.value)}
          >
            {!enabled.length && (
              <option value="">
                Create and enable a template in Templates
              </option>
            )}
            {enabled.map((t) => (
              <option key={t.slug} value={t.slug}>
                {t.name}
              </option>
            ))}
          </select>
        </label>
        {template && <p className="text-sm">Subject · {template.subject}</p>}
        <p className="text-sm text-muted-foreground">
          {kind === "promotion"
            ? "Only active, verified members who completed setup and opted into promotional email are included. Each message includes an unsubscribe link."
            : "For operational updates. Includes active, verified members who completed setup in this segment, regardless of promotional opt-in."}
        </p>
        <Button
          loading={f.processing}
          type="submit"
          disabled={!template || !count}
        >
          Queue campaign for {count} {count === 1 ? "recipient" : "recipients"}
        </Button>
      </form>
      <section className={panel}>
        <h3 className="font-semibold">Recent campaigns</h3>
        {!campaigns.length && (
          <p className="text-sm text-muted-foreground">
            No campaigns queued yet.
          </p>
        )}
        {campaigns.map((c) => (
          <div className="border-t pt-3" key={c.id}>
            <strong className="text-sm">{c.subject}</strong>
            <p className="text-xs text-muted-foreground">
              {kindLabels[c.kind]} · {segments[c.segment] ?? c.segment} ·{" "}
              {c.created_at} ·{" "}
              {Object.entries(c.counts)
                .map(([k, n]) => n + " " + k)
                .join(" · ")}
            </p>
          </div>
        ))}
      </section>
    </div>
  );
}
function TestMail({ delivery }: { delivery: Delivery }) {
  const form = useForm({ recipient: "" });
  const [result, setResult] = useState("");
  return (
    <form
      className={panel}
      onSubmit={(event) => {
        event.preventDefault();
        setResult("");
        form.post("/settings/email/test", {
          preserveScroll: true,
          onFlash: (flash) => {
            if (typeof flash.test_mail === "string") setResult(flash.test_mail);
          },
        });
      }}
    >
      <h3 className="font-semibold">Send a test email</h3>
      <p className="text-sm text-muted-foreground">
        From {delivery.from_address} via {delivery.transport.toUpperCase()}.{" "}
        {delivery.transport === "log" &&
          "Log mode writes the test to the application log."}
      </p>
      {delivery.cc && <p className="text-sm">CC · {delivery.cc}</p>}
      {delivery.bcc && <p className="text-sm">BCC · {delivery.bcc}</p>}
      <label className="block text-sm">
        Recipient email
        <input
          type="email"
          required
          maxLength={254}
          className={control}
          value={form.data.recipient}
          onChange={(event) => {
            form.setData("recipient", event.target.value);
            setResult("");
            form.clearErrors();
          }}
        />
      </label>
      <FormErrors errors={form.errors} />
      <Button type="submit" size="sm" loading={form.processing}>
        Send test email
      </Button>
      {result && (
        <p role="status" className="rounded-md border bg-muted p-3 text-sm">
          {result}
        </p>
      )}
    </form>
  );
}
export default function Email(props: Props) {
  const [area, setArea] = useState<
    "Templates" | "Campaigns" | "Delivery" | "Test mail"
  >("Templates");
  const [selected, select] = useState(props.templates[0]?.slug ?? "new");
  const [search, filter] = useState("");
  const item =
    props.templates.find((t) => t.slug === selected) ??
    (selected === "new-notice"
      ? { ...blank, slug: selected, name: "New service notice" }
      : blank);
  return (
    <div className="space-y-5">
      <h2 className="text-xl font-semibold">Email studio</h2>
      <Tabs
        items={["Templates", "Campaigns", "Delivery", "Test mail"] as const}
        active={area}
        choose={setArea}
      />
      {area === "Templates" && (
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(13rem,1fr)_3fr]">
          <aside className="space-y-2">
            <input
              type="search"
              aria-label="Search templates"
              placeholder="Search templates"
              className={control}
              value={search}
              onChange={(e) => filter(e.target.value)}
            />
            {props.templates
              .filter((t) =>
                t.name.toLowerCase().includes(search.toLowerCase()),
              )
              .map((t) => (
                <button
                  className={
                    "block w-full rounded-md border p-3 text-left text-sm " +
                    (selected === t.slug
                      ? "border-primary bg-primary/5"
                      : "bg-card")
                  }
                  key={t.slug}
                  onClick={() => select(t.slug)}
                >
                  {t.name}
                  <small className="block text-muted-foreground">
                    {Number(t.enabled) ? "Enabled" : "Disabled"}
                  </small>
                </button>
              ))}
            <Button variant="secondary" size="sm" onClick={() => select("new")}>
              New promotional template
            </Button>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => select("new-notice")}
            >
              New service notice
            </Button>
          </aside>
          <Editor
            item={item}
            key={item.slug + item.version}
            appName={props.app_name}
            onCreate={(updated) => {
              filter("");
              select(
                updated.find(
                  (t) => !props.templates.some((old) => old.slug === t.slug),
                )?.slug ?? "promotion",
              );
            }}
          />
        </div>
      )}
      {area === "Delivery" && (
        <DeliveryForm delivery={props.delivery} key={props.delivery.version} />
      )}
      {area === "Campaigns" && <Campaigns {...props} />}
      {area === "Test mail" && <TestMail delivery={props.delivery} />}
    </div>
  );
}
