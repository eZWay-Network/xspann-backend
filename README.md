# XPN Social — Staff workspace and API

The staff browser application lives at `/`, built with React, Inertia and Spark. The separately hosted customer frontend and native apps connect to `/api/v1` using REST and bearer authentication. Uses the installed TinyCore 4.2.13.

Requires PHP 8.2+. Enable PDO and your selected database driver, `pdo_sqlite` for the isolated regression suite, `fileinfo`, `mbstring`, `openssl`, and `curl`. Database cache/queue/locks use the configured database connection. Install FFmpeg with libx264/AAC encoding and FFprobe for video compression, audio extraction, and cover generation. GD is used by the avatar upload test fixture.

```sh
composer install
npm ci
npm run build
php -d upload_max_filesize=512M -d post_max_size=520M -S 127.0.0.1:8080 -t public
```

For a new installation, copy `.env.example` to `.env` and run `php spark key:generate`. For an existing installation, keep `APP_KEY` stable and configure the existing database. The tables are already supplied; `composer setup` is the skeleton's fresh-install command and runs migrations/seeders. Tests use disposable databases.

Open `/` for the staff dashboard; guests are sent to `/login`. Browser routes live directly in `routes/web.php`, and `resources/app/app.tsx` imports the single `app.css` stylesheet. See [staff setup and review](docs/ADMIN_STEP_1_REVIEW.md) for first-admin enrollment and verification.

The shared theme uses `public/assets/xpn-logo.webp` and primary purple `#7545e8`. PHP code is formatted manually; there is no PHP formatter dependency or Composer formatter command.

The standalone API reference remains at `/api/docs` and the health response at `/up`. Documentation assets are independent of the React app.

Run a queue worker under your process supervisor:

```sh
php spark queue:work --sleep=1
```

The frontend's `NEXT_PUBLIC_API_URL` must point to `APP_URL/api/v1`. Its service files handle the returned bearer token, `data`, `meta`, and validation errors. Its image configuration allows `/uploads/**` on that API origin; add the S3 storage origin to `images.remotePatterns` for signed media, or the CDN origin for public media. Registration now requires email verification before login; the frontend must show the verification message instead of treating registration as an authenticated session.

## Email studio

Super admins can open **Email Template** in the main sidebar or **Settings → Email studio** (`/settings/email`) to edit account email templates, create promotional templates, preview messages, and configure the sender and SMTP connection. Delivery uses the environment settings until an admin saves an override. Apply the forward migration with `php spark migrate` and build the staff assets with `npm run build`.

In **Email studio → Campaigns**, select a message type and audience segment. Promotions reach opted-in members. Service notices reach active, verified, onboarded members in the selected segment, including members who have not subscribed to promotions. Create notice templates using **Templates → New service notice**. Choose all active members, Free, or a configured paid plan such as Artist Starter or Artist Pro. The count uses current paid access in the configured billing environment. Membership is snapshotted when queued and eligibility is checked again before sending.

The default worker sends account emails. Supervise an additional worker for email campaigns:

```sh
php spark queue:work --queue=email --sleep=1
```

A customer can use the authenticated `PATCH /api/v1/me/communication-preferences` endpoint with `{"promotional_email_enabled":true}` to subscribe, or `false` to withdraw. The default is off. Promotions snapshot the saved template and include a confirmation link for unsubscribing. Set `APP_URL` to the public backend origin for these links. The campaign history shows delivery counts. An interrupted delivery with an uncertain result is marked unconfirmed to prevent an automatic duplicate.

## Staff implementation — Step 3

Community, content, moderation, promotions and privacy now use root-level browser routes in `routes/web.php`, with cookie authentication, fresh MFA, CSRF and per-action permissions. Reports support independent staff intake, triage, encrypted notes, explicit audited evidence and appeal review. Promotion tools reuse the existing credit, consent and proof rules. Privacy retries create durable, actor-authorized operations on the `staff` queue.

The 15 legacy `/api/v1/admin/*` operations are removed. The customer API retains exactly **157 method/path pairs**; `purpose=staff` reauthentication is retired. See [Step 2 review and deployment](docs/ADMIN_STEP_2_REVIEW.md) and [browser request examples](docs/ADMIN_STEP_2_REVIEW.http). Apply `migration_2026_11_01_150000_staff_community_workflows.php` with `php spark migrate` during the coordinated code cutover, then restart existing workers and supervise `php spark queue:work --queue=staff --sleep=1`. This migration invalidates old JWT staff grants. Use the browser login/challenge flow for staff access.

Step 3 adds environment-scoped finance records/reports, reviewed adjustment allocation, typed recovery jobs, worker observations, controlled settings/taxonomy, and private expiring report exports. Password recovery, membership re-enablement and preferences use the established browser perimeter. All 112 named staff routes remain in `routes/web.php`; the existing Inertia/React/Base UI stack and pinned dependencies are unchanged.

Apply `migration_2026_11_01_160000_staff_finance_operations.php` with the coordinated backend/assets deployment and restart all named workers. It adds staff settings/exports, heartbeat duration and taxonomy archive/order/version metadata. See [Step 3 delivery and operating runbook](docs/ADMIN_STEP_3_REVIEW.md) and the [complete route/permission matrix](docs/ADMIN_STEP_3_ROUTES.md). The handoff package includes ignored documentation, screenshots, test evidence and pinned manifests/locks. The implementation does not enable bookings, live sales or pilot capacity.

## Step 6 integration and web handoff

Backend integration and handoff are ready for review; production acceptance and public sales remain on hold. Latest in-depth audit: **406 tests / 6,396 assertions**, no failures or skips, including seven opt-in MySQL checks. The full HTTP journey covers fan/artist/operator actions, real FFmpeg, database workers, restart recovery, reporting, blocking, downgrade and deletion. Populated forward upgrades, concurrent spending and cross-module rights pass on SQLite and disposable MySQL 9.7.1. The latest audit completes sponsored-boost reporting and prevents unchanged audio updates from failing or interrupting approved promotions; see [DEPTH_BACKEND_AUDIT.md](docs/DEPTH_BACKEND_AUDIT.md). The earlier privacy-proof, future-scheduling and notification fixes remain documented in [FINAL_BACKEND_AUDIT.md](docs/FINAL_BACKEND_AUDIT.md). The initial Step 6 S3 probe is historical transport evidence, not part of this audit's local fixture run.

Promotion changes emit committed owner-only `boost.updated` and `placement.updated` hints, with current ownership/environment/session checks before delivery. The latest forward migration, `migration_2026_11_01_130000_boost_reports.php`, adds nullable campaign references to reports while preserving evidence. Apply it before the updated report API serves traffic. Keep the existing database and deploy with `php spark migrate` during a maintenance window, then restart workers. The working database has not been migrated/reset. Do not use historical baseline rollback as a recovery procedure; the tested forward upgrade and recorded MySQL rollback limitation are explained in [Step 6 review](docs/STEP_6_REVIEW.md).

Real Stripe test-account configuration/rehearsal, deployed web flows, production WSS/proxy/supervision, monitoring/backup restore and operator ownership still require evidence. Live sales, boost bookings and unconfirmed pilot capacity remain closed. Your working database, native app and vendor files were unchanged. Handoff documents under `docs/` remain subject to this repository's existing ignore rule and must be included explicitly in a delivery package.

## Step 5 promotions and placements

Step 5 adds invoice-linked Pro boost credit, atomic five-slot booking, staff review, Sponsored placement delivery, independent availability/incident accounting, unused-time credit remedies, and separate complimentary monthly feature/network-post obligations. The generated reference now covers **157 versioned operations**. See [Step 5 review](docs/STEP_5_REVIEW.md), [follow-up audit](docs/STEP_5_AUDIT.md) and [manual HTTP collection](docs/STEP_5_REVIEW.http) for contracts, fixtures and operating details.

Run `php spark migrate` and the existing worker with `php spark queue:work --queue=promotions`. Web, Android and iOS are enabled by default. The first successful placements check opens the Discover offer. Set `PROMOTION_DISCOVER_BOOKINGS_ENABLED=false` to pause bookings, or use `promotions:platform --platform=web --enabled=0` to disable a client.

## Step 4 messaging and artist updates

Step 4 adds free one-to-one text conversations for eligible mutual followers, independent in-app artist consent, Pro announcements, message/announcement reporting, privacy cleanup, and Relay update hints with durable REST recovery. The generated reference at `/api/docs` covers **157 versioned operations**. Native application code is unchanged; live sales stay disabled pending web integration and the sales-readiness review.

Apply the new communications migration with `php spark migrate`, keeping the current database and APP_KEY. **The working database was not migrated or reset.** Conversation/message uniqueness, monotonic read cursors and per-user limits are enforced in the database. Announcements atomically reserve four accepted broadcasts per verified Pro paid period and reject audiences above 1,000 before quota use. Recipient snapshots record consent revisions; opting back in never revives old campaigns. Retries cannot duplicate messages, quota reservations, or announcement deliveries.

Alongside existing workers, supervise:

```sh
php spark queue:work --queue=notifications --sleep=1
php spark queue:work --queue=realtime --sleep=1
php spark relay:start
```

Configure the Relay variables in `.env.example`. Backend publishing stays private; production clients use HTTPS/WSS. `POST /realtime/session` registers an opaque channel for the current JWT. `/broadcasting/auth` authorizes only that exact login/channel and returns raw Pusher authorization JSON. Logout/refresh retires the channel. Events contain IDs/types/times/versions only; clients reload REST inbox/unread state and fetch messages using `after_id` after reconnect. The outbox retries Relay failures independently of accepted sends. `communications:deliver`, `realtime:publish` and `relay:restart` provide operator recovery.

Messages and announcement bodies are encrypted in the database, not end-to-end encrypted. Shared conversation content is removed when either participant is deleted; encrypted report evidence retains the existing restricted/audited lifecycle. Default communication retention is 365 days, outbox hints seven days. Current consent remains separate from follows. No fan email/contact export, email broadcasts, push, attachments, group chat or typing/presence was added. New private response endpoints send `Cache-Control: no-store`.

See [Step 4 review](docs/STEP_4_REVIEW.md) for exact contracts, retention and worker/deployment details, and [manual HTTP collection](docs/STEP_4_REVIEW.http) for the three-user chat and independent consent walkthrough. Final regression run: **331 tests passed, 5,275 assertions, no failures or skips**. Tests include concurrent HTTP contenders, the actual 1,000/1,001 audience boundary, partial fan-out recovery and a real local Relay subscription/restart/REST catch-up. Production TLS/proxy, chosen database/shared-lock topology and traffic capacity still require deployment verification.

## Step 3 billing and releases

Step 3 adds Stripe Checkout, invoice-based entitlements, subscription cancellation/resume, a restricted billing portal, invoice history, signed webhook processing, and recovery commands. Starter is $4.99/month and Pro is $19.99/month in USD. Test mode is available after configuration; live sales remain disabled until the later paid benefits and sales review are complete. Native application code is unchanged. The Step 3 checkpoint documented 125 versioned operations.

Draft uploads use `publication_intent=draft` on both upload and post creation. Source video, render, cover and extracted sound stay on `RELEASE_FILESYSTEM_DISK` (private `local` by default), with authenticated owner previews. Artist release endpoints provide versioned edits, immediate publication and Pro scheduling with explicit offsets/IANA timezones. A minute worker catches up after downtime, rechecks current eligibility and pauses schedules when paid access ends.

Keep the current database and `APP_KEY`. Deploy the forward migration with `php spark migrate`, then restart HTTP and queue workers together. **The working database has not been migrated or reset by this implementation.** Alongside default/privacy workers, supervise:

```sh
php spark queue:work --queue=billing --sleep=1
php spark queue:work --queue=releases --sleep=1
```

Configure the Stripe test account, matching monthly prices, fixed return URLs, own-account Snapshot webhook endpoint on your current Stripe version and restricted portal configuration using `.env.example`. See [Step 3 review](docs/STEP_3_REVIEW.md) for configuration, migration, retention, recovery and deployment limits, and [manual HTTP collection](docs/STEP_3_REVIEW.http) for the practical checkout/preview/scheduling flow. Local tests use disposable databases and fake provider responses; a credentialed Stripe test-account rehearsal and production storage-policy checks remain deployment work. Follow-up Step 3 audit: **287 tests passed, 4,667 assertions, no failures or skips**, including 21 new regression tests. See the local [audit report](docs/STEP_3_AUDIT.md) for refund/settlement, deletion recovery, audio privacy and release-version corrections.

## Step 2 artists and playlists

Step 2 implements the artist directory/profile, genres/HTTPS links, managed artist images, owned versioned playlists, account-follow aliases, and current statistics. It also extends playlist reporting, private exports and account/image deletion. All 22 Step 2 operations are documented at `/api/docs` (106 versioned operations at the Step 2 checkpoint).

Apply the new migration with `php spark migrate` after establishing the frozen Step 1 baseline. **Do not reset the database for Step 2.** No working database migration or reset was performed during implementation. Restart existing workers after deployment; hourly statistics collection runs on the default queue. `php spark artists:statistics` collects current UTC snapshots manually.

Capabilities now resolve from Step 3 provider-verified paid periods, with free access when no current unrevoked period exists. The single resolver and catalog enforce 1/10/50 playlists and 1/5/5 links. Paid daily statistics are collected snapshots, not historical daily event estimates. See [Step 2 review](docs/STEP_2_REVIEW.md) and [manual HTTP collection](docs/STEP_2_REVIEW.http) for the full contract, downgrade/visibility rules, migration checks and practical review.

The final Step 1–2 backend audit passed on 2026-10-31: **234 tests, 4,013 assertions, no skips**. It corrected stale-state reads, empty genre validation and API export field requirements, and added a combined processing/moderation/privacy/deletion workflow test. This historical audit preceded Step 3; details are in the local [audit report](docs/STEP_2_AUDIT.md). The repository's existing ignore rules exclude `docs/` from ordinary staging.

## Step 1 reset and account operations

Historical Step 1 setup only: its review called for `php spark migrate:fresh` **once** to replace the old prelaunch schema. Do not repeat that reset once the baseline is established; it deletes database data. The baseline is frozen: from Step 2 onward, use new forward migrations and `php spark migrate` only. The seeder creates no accounts or known passwords.

`GET /api/v1/policies` supplies policy versions/URLs and the content-rights declaration. New Google signups receive `onboarding_required=true`, an opaque ten-minute `onboarding_token`, and no access token. POST that token with adult birth date and policy versions to `/auth/onboarding`. Birth dates are encrypted and appear only in the owner's private data export.

Staff is separate from account ownership and artist billing. After registering and verifying an adult account, enroll it on a trusted terminal with `php spark staff:enroll --user=<id> --role=moderator` (or `admin`). Configure the authenticator and confirm its code; the command also handles trusted-operator MFA recovery. `php spark staff:revoke --user=<id>` revokes access. No public API grants staff roles. Staff sign in at `/login` with their account email and password and complete `/challenge` with a fresh TOTP. Google sign-in is available to customer web and native apps through the API. Root browser routes require the resulting cookie session, recent MFA and CSRF for writes. Legacy staff JWT grants and `/api/v1/admin/*` routes are retired. Keep at least two reviewers for independent appeals.

Sensitive privacy actions consume a five-minute single-use proof from `/auth/reauthenticate` (`purpose=export_data` or `delete_account`). Exports stay encrypted on the private `local` disk for 24 hours; their five-minute download links also require owner authentication. Account deletion immediately disables activity/revokes sessions, then removes personal records and managed media through a retryable job. `/account/deletion-requests` and `/account/deletion-confirmations` provide email recovery when ordinary access is unavailable. Public requests return generic responses and never delete from an email address alone.

Run a separate `php spark queue:work --queue=privacy` consumer alongside the existing default worker. Minute-level `FoundationMaintenance` recovers interrupted privacy work, expires tokens/exports and retries tombstoned media deletion; `php spark accounts:maintenance` runs it manually. After correcting a failed request's underlying problem, `php spark accounts:retry --request=<id>` resets its bounded attempt count. Routine errors expose only safe error codes; investigate with the private request reference. Configure shared cache locks and private export storage when deploying multiple workers/hosts.

Closed report evidence without active restrictions/open appeals and audit events have a configurable 365-day retention; completed privacy references retain 30 days. Active cases retain necessary evidence while active. Deletion removes account identifiers via nullable foreign keys; reported content snapshots may remain under this retention. Pending-upload cleanup entries deliberately survive owner deletion for up to the normal 48-hour pruning window, so previously signed PUT URLs cannot create permanent orphan objects. Keep `APP_KEY` stable for encrypted data. Policy text/URLs and support ownership must be in place before public enrollment.

## Discover API

- `GET /api/v1/discover`: public, published videos with optional caption/hashtag/creator search (`q`) and `sort=popular|latest` (default `popular`). Popular orders by total likes, comments, saves and shares, then views; both sorts break ties by creation time and ID. This is all-time popularity, not a time-window trending or personalized ranking.
- `GET /api/v1/discover/people`: suggested accounts when `q` is blank, or partial username/display-name search when present. A leading `@` is optional. Exact username matches rank first, then follower count, creation time and ID. Searching includes matching followed accounts and self; default suggestions exclude them for signed-in viewers.
- Both support guests and optional JWT viewer state, exclude inactive accounts and blocks in both directions, and use the existing `Video`/`User` resources with `data`, `links`, and `meta`. Discover videos exclude private and followers-only posts even when the viewer owns or follows them. User results contain no email or credentials.
- Query parameters: `q` up to 100 characters, `page` from 1–100000 (default 1), and `limit` from 1–100 (default 18). Invalid values return 422 rather than being clamped. Whitespace-only queries browse normally. Search is a literal substring; `%`, `_`, and `!` are escaped, and hashtags match caption text. Case folding follows the database's `LOWER`/collation behavior; Unicode text can be searched without transliteration. Empty matches return a normal 200 response with an empty list.
- Search is applied before pagination. Clients must preserve `q`, `sort`, and `limit` when loading the next page. The ID tie-break stabilizes equal results; as with the existing page-based feeds, concurrent posts or engagement changes may shift pages, so clients should deduplicate by ID.

```sh
curl -G 'https://dash-xspann.webermelon.dev/api/v1/discover' \
  -H 'Accept: application/json' --data-urlencode 'q=#travel' \
  --data-urlencode 'sort=latest' --data-urlencode 'limit=18'
curl -G 'https://dash-xspann.webermelon.dev/api/v1/discover/people' \
  -H 'Accept: application/json' --data-urlencode 'q=alex'
```

The route-generated docs at `/api/docs` and their **Export JSON** action include both endpoints. No migration, dependency update, or email-verification change is required. Publish the controller, routes, and docs together before switching the mobile client from its current `/videos` and `/users/suggestions` implementation. The new endpoints use a 120-request throttle, matching the route's native middleware semantics.

Run `php test --filter=DiscoverApiTest` for isolated search, ranking, privacy, pagination, validation, docs-export and bounded-query checks. The pre-existing email-verification expectations are intentionally unchanged.

## Home and Following feeds

`GET /api/v1/feed` and authenticated `GET /api/v1/feed/following` prioritize unwatched videos. Send `POST /api/v1/videos/{video}/view` after playback starts; that persisted history drives the next refresh. Signed-in history is account-wide. Guests reuse the existing anonymous IP/user-agent hashes, which are approximate and can change or be shared; they are not a permanent device identity.

Use **cursor pagination** for infinite scrolling:

```http
GET /api/v1/feed?pagination=cursor&limit=10
GET /api/v1/feed?pagination=cursor&limit=10&cursor=<URL-encoded-next_cursor>
```

Responses retain the standard video resources in `data`, with `meta: {per_page, has_more, next_cursor}`. There are no totals or page links in cursor mode. Continue using the returned cursor until `has_more=false`; `next_cursor` is then null. An empty page can occur if videos disappear during a request: continue if `has_more=true`. Omit the cursor when refreshing or returning to the feed. Cursors expire after one hour (HTTP 410); malformed, tampered, wrong-account or wrong-feed cursors return 422. Clients should discard an expired cursor and start again. Changing accounts must also clear the cursor.

Each session mixes two recent unwatched uploads with one popular unwatched pick. Recent means descending upload ID. Up to 30 popular candidates are selected from videos created in the last seven days, ordered by likes + comments + saves + shares, then views and ID. The two lanes skip items already emitted by either lane, so a recent popular video appears only once. When one lane runs out, the other continues. Watched videos appear only after all eligible unwatched candidates are exhausted, newest upload first. This is a deterministic discovery mix, not an ML recommendation model or a score based on recent engagement events.

The cursor fixes the maximum upload/view IDs and popular shortlist for the session. Posting new videos, recording views or changing popularity does not shift its pagination. A fresh request incorporates those changes. Privacy, blocks, active accounts and current follows are rechecked on every request. Related resources are batch-loaded; cursor requests use bounded ID queries and do not count the full feed or use growing SQL offsets. No server-side feed-session cache or additional queue is required.

Existing clients can keep using `page` and receive the original `data/links/meta` envelope. Legacy pages rank unwatched first, then recent-week uploads, engagement, views and ID. Their ordering can shift as history or counters change; use cursor mode for stable scrolling. Feed `limit` is clamped to 1–100 (default 10), preserving the existing contract.

Feed indexes are folded into the Step 1 migration baseline. No separate historical fix migration is needed.

## Configuration

| Setting | Purpose |
| --- | --- |
| `APP_URL` | Canonical origin of this backend and staff app, including scheme and port. Staff pages live at its root; REST lives at `/api/v1`. Also used for media URLs and verification links. |
| `APP_KEY` | Stable application signing key; changing it invalidates issued tokens and verification links. |
| `APP_DEBUG` | Keep `false` in production. |
| `APP_TIMEZONE` | Use `UTC`; response timestamps use ISO 8601 UTC. |
| `FRONTEND_URL` | Separately hosted customer frontend origin, used for API CORS, password reset links and share URLs. |
| `DB_CONNECTION` | `sqlite`, `mysql`, or the driver supported by the installed Spark version. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Connection values for a server database. SQLite uses `database/sqlite.db`; its path is in `config/database.php`. |
| `GOOGLE_CLIENT_ID` | Google OAuth Web/server client ID; required token audience for web and native sign-in. No client secret is needed. |
| `GOOGLE_ALLOWED_PRESENTER_IDS` | Comma-separated trusted Android/iOS OAuth client IDs allowed as token presenters (`azp`). The Web client is always allowed. |
| `API_TOKEN_EXPIRATION` | Token lifetime in minutes; default `43200` (30 days). |
| `FILESYSTEM_DISK` | `public` for locally served media; `s3` for AWS or compatible object storage. The `local` disk is private and is not a public-media destination. |
| `VIDEO_UPLOAD_MODE` | `signed` allows direct browser uploads on S3 disks. Default `local` sends uploads through the backend to `FILESYSTEM_DISK`. |
| `FFMPEG_BINARY`, `FFPROBE_BINARY` | Executable names or absolute paths. |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `database` by default, using the application database; `file` and `redis` are also configured. Redis uses the `REDIS_*` settings. |
| `MAIL_TRANSPORT`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` | Native mailer transport. Set `MAIL_TRANSPORT=smtp` for SMTP (the default). |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender identity. |

CORS origins and allowed headers are in `config/cors.php`. The existing frontend uses bearer headers, not cookie authentication. Add any additional deployed frontend origins there.

`CorsControl` uses Spark's native middleware without an override. Core includes CORS headers on validation/abort responses and rejects disallowed preflights with `403`; allowed preflights return `204`.

For AWS or Spaces, use `FILESYSTEM_DISK=s3` with the `AWS_*` settings in `config/storage.php`. AWS can omit `AWS_ENDPOINT`; Spark derives the regional origin. For Spaces, set it to the regional Spaces origin. Use `AWS_URL` for the public bucket/CDN URL. Signing always uses the storage origin. Keep objects private with the default `temporary_urls=true` disk setting. The API issues native signed GET URLs, valid for `storage.media_url_ttl` seconds (3600 by default), for video, thumbnail, avatar, audio, and cover fields. Stable disk:key references (for example, `s3:videos/1/clip.mp4`) are stored in the database; expiring signatures are never persisted. This avoids requiring anonymous reads to private objects. The storage key needs read, write, and delete access to managed media. Existing public objects remain public until their permissions are changed.

Bucket CORS must allow your frontend origins, `PUT`, `GET`, and `HEAD`, including the upload response headers and media range requests. API CORS cannot configure the bucket. See the official [Spaces CORS guide](https://docs.digitalocean.com/products/spaces/how-to/configure-cors/) and [presigned URL support](https://docs.digitalocean.com/products/spaces/reference/s3-compatibility/). The app uses native Spark `temporaryUploadUrl()`, `temporaryUrl()`, and streaming `downloadFile()`. Set `temporary_urls=false` only for a disk whose public bucket/CDN URLs are accessible. Signed playback uses the origin, not the configured CDN URL.

## API conventions

Send `Accept: application/json`. JSON writes use `Content-Type: application/json`; multipart writes let the browser supply the boundary. Protected endpoints require `Authorization: Bearer <token>`.

Successful single responses contain `data`. Native resource lists contain `data`, pagination `links`, and `meta`:

```json
{
  "data": [],
  "links": { "first": "...page=1", "last": "...page=1", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 10, "total": 0, "from": null, "to": null }
}
```

Lists accept `page` and `limit`. Defaults: 10 for feeds/video lists, 18 for suggestions, and 20 for comments, connections, and own posts. Limits are clamped to 1–100. The installed Spark paginator clamps a page beyond the last page to the final page; clients must stop when `links.next` is null. Discover validates its documented bounds rather than clamping invalid limits.

Spark validation returns HTTP 422 with a message and field errors:

```json
{
  "message": "The Email field is required.",
  "errors": { "email": ["The Email field is required."] }
}
```

Missing authentication returns 401. Ownership failures return 403. Unavailable/hidden videos return 404. Spark throttling returns 429. Routes use ordinary middleware such as `throttle:5,1`: five requests per minute, per HTTP method, path, and IP. Limits are auth 5, uploads 20, upload chunks 900, comments 30, shares 60, and views 120. Error wording comes from Spark; `abort()` responses also include `code`.

### Authentication and account payloads

- Register: `username`, `email`, `password`, `password_confirmation`, `date_of_birth` (18+), and `accepted_policies` (current terms/privacy/community versions); optional `name`, `avatar`, `bio`. Usernames use ASCII letters, numbers, dashes, and underscores (3–30 characters); passwords require at least 8 characters. `device_name` may be sent by the existing frontend.
- Registration returns 201 with `data.user`, null `data.token`/`data.token_expires_at`, and a verification message. It queues a signed confirmation link; no session is issued.
- Login: `email`, `password`, optional `device_name` (100 characters). Login (200) and refresh (200) return `data.user`, `data.token`, and `data.token_expires_at`. Normal protected endpoints require an active, verified, onboarded account. Suspended verified users can log in with `restricted_access=true` for their own privacy, policy and appeal flows; ordinary actions return 403. Deleting accounts cannot log in.
- Profile update: any of `username`, `name`, `avatar`, `bio`. `avatar` accepts a full media URL, `bio` is at most 120 characters. Upload an avatar first and then save its returned URL through this endpoint.
- Password change: `current_password`, `password`, `password_confirmation`. The current token stays valid; other sessions are revoked.
- Forgot password: `email`. The response deliberately does not disclose whether an account exists. Reset email requests for one account are separated by 60 seconds.
- Reset password: `email`, `token`, `password`, `password_confirmation`. Tokens expire after 60 minutes, are single-use, and revoke all sessions when used.
- Verification resend is public and accepts `email`. It returns the same message for unknown, inactive, and already verified accounts. Confirmation links expire after 60 minutes; opening a valid link verifies the address, then the user can log in. Refresh replaces the current access token. Logout revokes the current token.

Profiles include: `id`, `name`, `username`, `email`, `email_verified_at`, `avatar`, `bio`, `followers_count`, `following_count`, `likes_count`, `videos_count`, and `following`. Public profiles omit email, email-verification dates, birth dates and social-provider identities. Owner-only account responses include email and verification state. Embedded user summaries retain cover URLs and counts.

### Social sign-in

The route is `POST /api/v1/auth/social/{provider}`. Only `google` is supported; other providers return 404. Provider services live in `app/Services/Social`, and identities are stored in `auth_identities` with unique `(provider, provider_id)` and `(user_id, provider)` pairs. Each user can link one identity per provider. The table stores only `id`, `user_id`, `provider`, `provider_id`, and `created_at`; deleting a user cascades to their identities.

Set `GOOGLE_CLIENT_ID` to the Google OAuth **Web/server** client ID, also used by the native app when requesting its ID token. For Android/iOS, add their OAuth client IDs to `GOOGLE_ALLOWED_PRESENTER_IDS` (comma-separated).

Google can issue a native token with the Web client as `aud` and the Android client as `azp`; the audience must still equal `GOOGLE_CLIENT_ID`, while a present `azp` must match the Web client or an explicitly allowed presenter. See [Google’s hybrid-app claim documentation](https://developers.google.com/identity/openid-connect/openid-connect#an-id-tokens-payload).

After changing these settings on a deployed server, run `php spark config:clear` so both environment and configuration caches are refreshed. Never log raw ID tokens or request bodies on the social sign-in endpoint.

Signature verification uses native `Spark\Utils\JWT` with RS256 explicitly allowed, plus application checks for Google claims. Deploy a TinyCore build with RSA JWT support and enable OpenSSL; no separate JWT package is required.

The one-time Step 1 baseline includes `auth_identities`, nullable passwords, private encrypted birth dates and enrollment timestamps. Tests rebuild only disposable databases.

Send the `credential` from Google Identity Services as an **ID token**, not an OAuth access token:

```http
POST /api/v1/auth/social/google
Content-Type: application/json
Accept: application/json

{"token":"<Google ID token>"}
```

The endpoint returns HTTP 200. Enrolled accounts receive `data.user`, `data.token`, and `data.token_expires_at`, as with password login. New or incomplete accounts receive `onboarding_required=true` and an opaque `onboarding_token`; complete `/auth/onboarding` before receiving an app bearer token. Requests are limited to five per minute. Use HTTPS in production.

Signatures are checked against cached Google public keys, along with issuer, audience, expiry, and verified email. Accounts retain Google's stable subject ID. Existing accounts can link automatically when Google establishes ownership through Gmail or Google Workspace; other matching email addresses return 409 and require password login. This follows Google's [ID-token verification guidance](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token).

New accounts are active and email-verified, with a generated username, Google name/avatar when available, and no password. Users can edit their profile and use password reset to establish a password. Existing profiles and verified-account passwords stay intact. Linking an unverified registration clears its password, claimed age/policy acceptance and old tokens/reset requests, then requires fresh onboarding. Suspended verified accounts receive recovery-only access; deleting accounts cannot sign in. Returning Google users are matched by subject ID; a changed Google email does not silently replace the app email.

Errors: 404 for unsupported providers, 422 for invalid request fields, 401 for invalid Google credentials, 403 for inactive accounts, 409 for account-link conflicts, 429 for throttling, and 503 for missing configuration or unavailable Google keys. Google sign-in requires no confirmation email. The API never stores the submitted Google token or exposes provider identities in public user resources.

### Video payloads and visibility

Create a video with the `storage_path` returned by an upload. Optional fields are:

| Fields | Accepted values |
| --- | --- |
| `thumbnail_url` | Public URLs, up to 2048 characters. `video_url` is an output field derived from `storage_path`. |
| `caption` | Up to 2200 characters. Hashtags are returned as `tags`. |
| `audio_id`, `audio_mode` | Optional reusable library sound ID; mode `replace` (default) or `mix`. Create only. |
| `reuse_content` | Required boolean; no implicit grant. Set `false` to disable original-sound extraction and reuse. |
| `location_name` | Up to 180 characters. |
| `visibility` | `public`, `followers`, or `private`. |
| `high_quality_upload`, `original_audio_muted` | JSON booleans. |
| `trim_start`, `cover_time` | Nonnegative numbers. |
| `trim_end` | Number greater than `trim_start`; send the start alongside it. |
| `cut_points` | Up to 20 nonnegative numbers. Returned as a JSON list. |
| `crop_mode` | `fit` or `fill`. |
| `text_overlay` | Up to 120 characters. |
| `filter_settings` | `brightness` 0–200, `contrast`/`saturation` 0–250, `warmth` -100–100, `preset` up to 60 characters. |
| `effect_settings` | `arFace`, `background`, `sticker`, `visual`, each up to 60 characters. Create only. |

PATCH accepts `caption`, `thumbnail_url`, `location_name`, `visibility`, `high_quality_upload`, `reuse_content` and `pinned`. Audio selection and all edit settings are creation-only; sending them through PATCH, even as `null`, returns 422. Non-nullable visibility/boolean/crop fields reject explicit `null` instead of reaching database constraints. Responses contain nested `edit`, `stats`, and `viewer` objects, author summary, canonical nested audio, dates, moderation status, and processing status. Creation returns 201 with `status=processing`; the worker publishes it. Deletion sets `status=deleted` immediately and queues physical media and database cleanup.

Only published, visible videos enter feeds. Owners can see their unpublished/private videos through the single-video and own-posts endpoints. Followers-only videos require following the author. Likes and saves are idempotent: their first POST returns 201 with `created=true`; repeats return 200 with `created=false`. Following returns 201 even if already followed. Self-following returns 422.

Comments accept `body` (up to 1000 characters) and optional `parent_id` belonging to the same video. Lists contain root comments. Read replies through `/comments/{comment}/replies`. Deleting a parent cascades replies/reactions and recalculates the video comment count. Shares accept `channel`: `copy_link`, `native_share`, `message`, `facebook`, `whatsapp`, `telegram`, `embed`, `x`, `linkedin`, or `pinterest`. Views are deduplicated for six hours by account or guest IP/user-agent hashes.

### Blocks, reactions, reports, and notifications

- Block/unblock a numeric user ID with POST/DELETE `/users/{user}/block`; GET `/me/blocks` lists your blocks. Blocking removes follows in both directions and hides the blocked account’s profile, videos, comments, and interactions from the other account. Guests can still see public content.
- POST `/comments/{comment}/reaction` accepts `reaction_type`: `like` (default when omitted), `love`, `haha`, `wow`, `sad`, or `angry`. Each account has one reaction per comment; another POST replaces it. DELETE removes it. Comment resources include `replies_count`, counts under `reactions`, and `viewer_reaction` (null when absent).
- POST `/reports` accepts exactly one of `video_id`, `reported_user_id`, `audio_id`, `comment_id`, `playlist_id`, `message_id`, `announcement_id` or `boost_id`, a required `reason` (255 characters), and optional `details` (2000 characters). Reports always start with `status=open`. Boost reports require a currently eligible sponsored placement visible to the reporter; self-reporting is rejected. A boost restriction stops placement serving/events immediately and settles unused credit through promotion maintenance, without restricting the organic video. Evidence remains encrypted and available only to authorized staff; restoration does not restart settled advertising.
- GET `/notifications` lists only your notifications. PATCH `/notifications/{notification}/read` marks one read; PATCH `/notifications/read-all` marks yours read. DELETE `/notifications/clear-all` permanently removes only your read notifications, preserving unread items and other users’ notifications. It requires no body and returns 200 with `data.message`: `Read notifications cleared.`, including when nothing remains to clear. Social actions generate in-app notifications; self-actions and blocked activity are excluded.

### Abandoned uploads

The Step 1 baseline includes the pending-upload cleanup ledger. Multipart avatar/video/audio uploads, completed chunk uploads, and signed S3 targets are recorded in `pending_uploads`. Stable paths stay in their final storage location; “pending” is a database state, so attaching a large S3 object does not need a second copy. S3 URLs remain stable in the database and API resources resolve playback URLs as before.

`PruneUploads` removes pending files older than `storage.pending_upload_hours` (48 hours by default, minimum 24) only if no user avatar, video source/thumbnail, or audio source references them. Processing and failed records count as references, preserving queued work and retry sources. The pending record is retired once the file is referenced or successfully deleted. Missing objects are safe to retry; storage errors keep their tracking records and fail the job for retry. Expired chunk sessions are removed under the same session lock used by chunk upload/completion, using last activity. Attachment and pruning share an account lock; attaching a file that was already removed returns 422.

Schedule this command twice daily on **one scheduler host**, while the normal queue worker remains running:

```cron
0 0,12 * * * cd /absolute/path/to/xspann && php spark uploads:prune
```

The command queues one deduplicated cleanup job; it does not delete files in the request process. Cron times use the scheduler host timezone. Run `php spark uploads:prune` manually to enqueue an immediate pass. In a multi-server deployment use shared database/Redis locks, shared chunk storage (or sticky upload sessions plus per-host chunk cleanup), and a shared durable queue. Monitor failed jobs. No live scheduler is installed by this code change.

This cleanup covers uploads tracked after this migration. It deliberately does not scan/delete arbitrary legacy bucket objects or unrelated temporary files. Previously attached avatars replaced later are outside pending-upload cleanup, as are media still referenced by failed posts; deleting those needs its own retention policy. Keep configured disk names/bucket URLs stable while pending records exist. Do not apply a bucket-wide age lifecycle rule to permanent media. If native S3 multipart uploads are added later, configure the bucket to abort incomplete multipart sessions separately; current direct uploads use a single signed PUT.

### Audio library and “Use this Sound”

The Step 1 baseline includes `audios`, `audio_saves` and canonical `videos.audio_id`/`audio_mode`/`audio_settings`. Video/audio foreign keys are created and rolled back in dependency order. No application database is migrated by tests.

1. Upload a custom sound through `POST /api/v1/uploads/sounds/local` using multipart `file`. This only stores the file and returns `upload_method`, `storage_path`, and `audio_url`. Then send `POST /api/v1/audios` with that `storage_path` and a required `title` (1–120 characters), `rights_confirmed=true`, current `rights_version`, and explicit `reuse_allowed`. The returned `data.id` identifies the new library entry. Audio conversion runs asynchronously through `ProcessAudio` on the default queue.
2. Poll `GET /api/v1/audios/{audio}` until `status=ready`. Only the owner can view processing/failed uploads; failed uploads can be uploaded again. Library audio is limited to 50 MiB and 600 seconds.
3. Browse `GET /api/v1/audios?q=title&page=1&limit=20`, then show the sound profile from `GET /api/v1/audios/{audio}`. Resources include `id`, `title`, `audio_url`, `duration`, `origin`, `status`, `source_video_id`, `videos_count`, `creator`, and `created_at`.
4. The frontend's **Use this Sound** button submits that `audio_id` with the uploaded video's `storage_path`, rights declaration and reuse choice to `POST /api/v1/videos`. Optionally send `audio_mode=mix`; default is `replace`. These fields cannot be changed through PATCH after creation. An unavailable sound returns 422.
5. `GET /api/v1/audios/{audio}/videos` lists visible published shorts using the sound. Video resources add `audio_id`, `audio_mode`, and nested `audio` with the original creator. Feeds eager-load these relations.

Original sounds remain reusable only while their source video is public, published, and has `reuse_content=true`. Private/followers-only/deleted sources, inactive creators, and blocked relationships hide them from library discovery and other viewers' video resources. An owner may still inspect their own sound profile. Deleting the source also deletes its extracted library file/record and clears referencing video IDs; already rendered shorts retain their embedded soundtrack. Independently uploaded library sounds survive deletion of shorts that use them. Use only `audio_id` and the nested `audio` resource; legacy sound fields are removed.

Authenticated clients save with `POST /api/v1/audios/{audio}/save` (201 initially, 200 on repeat), unsave with `DELETE /api/v1/audios/{audio}/save`, and list with `GET /api/v1/me/saved-audios?page=1&limit=20` (maximum limit 100). Audio resources include `viewer.saved` for the signed-in viewer; guests receive false. The saved list returns ordinary audio resources, newest saves first, ready for the studio's `audio_id` selection. Unavailable/private/blocked sounds are hidden without discarding the save; they reappear if available again. Users can unsave hidden sounds by ID. Saves are private to the account and cascade when the audio or account is deleted.

### Rights and reuse permission

Every video creation requires `rights_confirmed=true`, the current `rights_version` from `GET /api/v1/policies`, and an explicit `reuse_content` boolean. Audio creation requires the same declaration plus `reuse_allowed`. Default the UI choice to off; permission must be deliberate. Rights declarations do not establish copyright clearance.

Only original and user-uploaded audio remain. Select it using `audio_id`; read creator attribution from nested `audio`. Legacy `sound_*` and `music` response fields are removed. Sending legacy sound fields, including null, returns 422. The legacy `scheduled_at` field returns 422; use the versioned Step 3 release actions for scheduling.

Owners can PATCH `/audios/{audio}` to change title or reuse permission, and DELETE it to stop new selection and queue cleanup. Original audio permission is synchronized with its source video. Ordinary permission withdrawal/deletion preserves the soundtrack already embedded in published videos; moderation restrictions propagate to affected derivatives. If audio is deleted before a dependent video publishes, that video becomes `source_unavailable` and is excluded from retries. The creator must delete that unfinished post and submit a new selection. This also applies when the original source video or its account is deleted. Media resources never include URLs for restricted content. Previously issued media URLs remain valid until expiry; production private media must use private storage and signed playback.

### Upload flow

The disk selects the final destination; the mode selects the upload transport. `FILESYSTEM_DISK=s3` with mode `local` stores files in S3 through the backend. Mode `signed` lets the browser upload directly to S3. A `public` disk always uses backend uploads. The `/uploads/videos/local` endpoint name does not select the disk.

1. POST `filename` and `content_type` to `/uploads/videos/signed-url`.
2. For `upload_method=signed_url`, PUT the file to `upload_url` with the returned `headers`. The URL expires after 15 minutes.
3. For `upload_method=multipart`, POST a multipart `file` to the returned `upload_url`. The existing frontend sends videos larger than 1 MiB through the chunk endpoints instead.
4. POST the resulting `storage_path` and video metadata to `/videos`. Poll `/me/videos` or `/videos/{video}` for publication.

Chunk requests contain `upload_id` (UUID), zero-based `chunk_index`, `total_chunks`, `filename`, `content_type`, `total_size` in bytes, and multipart `chunk`. Completion sends the same metadata without `chunk_index` or `chunk`. Keep one upload ID and unchanged metadata throughout an upload. Completion returns `upload_method=chunked`, `storage_path`, and `video_url`.

| Upload | Limit | MIME types |
| --- | --- | --- |
| Video | 512000 KiB (500 MiB) | MP4, QuickTime, WebM |
| Chunk | 2048 KiB (2 MiB), up to 10000 chunks | Raw part of the video |
| Audio | 51200 KiB (50 MiB) | See `LocalAudioUploadRequest` for the accepted audio MIME types |
| Avatar | 5120 KiB (5 MiB) | JPEG, PNG, WebP |

Audio uploads return `audio_url`; create the library entry separately through `POST /audios`. Avatar uploads return `avatar_url`. Keep PHP, reverse-proxy, and web-server body limits above the allowed upload size plus multipart overhead.
### Media storage

- Managed media fields store `disk:key` references, such as `public:videos/1/clip.mp4`, `s3:avatars/1/avatar.png`, or `local:sounds/1/source.wav`. The disk name is its configured name, including custom disks such as `spaces`.
- Upload responses return this reference in `storage_path`; pass it back unchanged when creating videos or audio. Immediate upload URL fields remain public or signed URLs. Draft uploads return `video_url=null`; their media is available through owner preview after creating the draft.
- Resources resolve the referenced disk, independently of the current default disk. S3 uses signed GET URLs when `temporary_urls` is enabled, otherwise the configured public/CDN URL. Public local disks use their configured URL. Private local media uses short-lived application delivery URLs, which recheck published visibility; unpublished drafts require authenticated owner preview.
- Existing unprefixed paths are still read from `public`, and existing configured media URLs remain supported. New bare-key writes use the current upload disk; new managed URL writes normalize to `disk:key`. External profile URLs, including Google avatars, remain unchanged.
- Cleanup recognizes equivalent legacy and prefixed references, preserving shared files. `videos.storage_path` remains the only stored video source; `video_url` is a resource output, not a duplicate database column.

Point `public/uploads` (or the server alias) only at the configured public disk root, `storage/app/public` by default. Keep `storage/app/private` outside that mapping. Static public files are directly accessible to anyone who knows their URL. Private local files use the PHP media controller with authorization and bounded Range streaming; private S3 previews use 60-second signed URLs. Signed S3 URLs remain usable by their holder until expiry, including after a later visibility or block change. Configure bucket policies and CORS accordingly. Changing `APP_URL` updates local API/media URLs without rewriting stored references.

## Endpoints

The table below lists the original social/media routes. The generated reference at `/api/docs` and its JSON export are the complete inventory of all 157 versioned operations, including account lifecycle, moderation, artists, playlists, billing, releases, messaging, announcements realtime, promotions and monthly placements. Versioned paths use `/api/v1`; signed email verification remains unversioned. Public reads, shares, and views accept an optional bearer token for viewer/visibility state. Register, login, onboarding, forgot/reset, verification resend, signed email verification and email-based account deletion recovery are public. Other writes, `/auth/me`, `/feed/following`, `/me/*`, and uploads require authentication. `{user}` means a numeric user ID for follows and blocks; `{username}` means a username for profile routes.

| Method | Path |
| --- | --- |
| POST | `/api/v1/auth/register` |
| POST | `/api/v1/auth/login` |
| POST | `/api/v1/auth/social/{provider}` |
| POST | `/api/v1/auth/forgot-password` |
| POST | `/api/v1/auth/reset-password` |
| GET | `/auth/email/verify/{user}/{hash}` |
| GET | `/api/v1/feed` |
| GET | `/api/v1/videos` |
| GET | `/api/v1/videos/{video}` |
| GET | `/api/v1/users/suggestions` |
| GET | `/api/v1/users/{username}` |
| GET | `/api/v1/users/{username}/videos` |
| GET | `/api/v1/users/{username}/followers` |
| GET | `/api/v1/users/{username}/following` |
| GET | `/api/v1/videos/{video}/comments` |
| POST | `/api/v1/videos/{video}/share` |
| POST | `/api/v1/videos/{video}/view` |
| POST | `/api/v1/auth/logout` |
| GET | `/api/v1/auth/me` |
| PUT | `/api/v1/auth/profile` |
| PUT | `/api/v1/auth/password` |
| POST | `/api/v1/auth/email/verification-notification` |
| POST | `/api/v1/auth/token/refresh` |
| GET | `/api/v1/feed/following` |
| POST | `/api/v1/uploads/avatar` |
| POST | `/api/v1/uploads/videos/signed-url` |
| POST | `/api/v1/uploads/videos/local` |
| POST | `/api/v1/uploads/videos/chunk` |
| POST | `/api/v1/uploads/videos/complete` |
| POST | `/api/v1/uploads/sounds/local` |
| GET | `/api/v1/me/videos` |
| POST | `/api/v1/videos` |
| PATCH | `/api/v1/videos/{video}` |
| DELETE | `/api/v1/videos/{video}` |
| GET | `/api/v1/me/liked-videos` |
| POST | `/api/v1/videos/{video}/like` |
| DELETE | `/api/v1/videos/{video}/like` |
| POST | `/api/v1/videos/{video}/comments` |
| DELETE | `/api/v1/comments/{comment}` |
| GET | `/api/v1/me/saved-videos` |
| POST | `/api/v1/videos/{video}/save` |
| DELETE | `/api/v1/videos/{video}/save` |
| POST | `/api/v1/users/{user}/follow` |
| DELETE | `/api/v1/users/{user}/follow` |
| GET | `/api/v1/comments/{comment}/replies` |
| POST | `/api/v1/comments/{comment}/reaction` |
| DELETE | `/api/v1/comments/{comment}/reaction` |
| GET | `/api/v1/me/blocks` |
| POST | `/api/v1/users/{user}/block` |
| DELETE | `/api/v1/users/{user}/block` |
| POST | `/api/v1/reports` |
| GET | `/api/v1/me/saved-audios` |
| POST | `/api/v1/audios/{audio}/save` |
| DELETE | `/api/v1/audios/{audio}/save` |
| POST | `/api/v1/audios` |
| GET | `/api/v1/audios` |
| GET | `/api/v1/audios/{audio}` |
| GET | `/api/v1/audios/{audio}/videos` |
| GET | `/api/v1/notifications` |
| PATCH | `/api/v1/notifications/read-all` |
| DELETE | `/api/v1/notifications/clear-all` |
| PATCH | `/api/v1/notifications/{notification}/read` |


Outside the API prefix: `/uploads/*` is static media, `GET /up` checks health, and `GET /` renders the Blade reference.

## Queues and deployment

`ProcessVideo` uses Spark's durable `default` queue and native process runner. It stages managed sources locally, compresses them to H.264 High/yuv420p MP4 at 30 fps, CRF 23 with a 4 Mbps video ceiling, and AAC stereo at 128 kbps/48 kHz. Frames fit within 720×1280 portrait or 1280×720 landscape without upscaling. MP4 fast-start moves playback metadata ahead of media data ([FFmpeg documentation](https://ffmpeg.org/ffmpeg-formats.html#mov_002c-mp4_002c-ismv)). File size depends on duration and content; already efficient uploads may not become smaller. A valid, positive duration of at most 600 seconds is required. Decoding/transcoding errors fail the job and prevent publication; thumbnail extraction remains optional. The worker replaces `storage_path` only after successful encoding, keeps supplied thumbnails, stores measured duration, and removes unreferenced source uploads. Cleanup storage failures queue a retry through `DeleteUnusedMedia`.

Selected library audio is looped or cut to the short's duration. `audio_mode=replace` is the default; `mix` combines original and library audio with equal normalized weights. `original_audio_muted=true` removes the original input from either mode. Without a selected library sound, and with `reuse_content=true`, audible original sound is extracted into a ready AAC/M4A library record in the same publication transaction. Silent or muted videos do not generate a track. Processing retries skip already published videos and cannot overwrite an owner deletion. Both local and S3 uploads follow this pipeline; the worker downloads S3 sources, uploads processed files to the configured disk, and removes temporary files. FFmpeg commands run with a 20-minute timeout; the processing lock lasts one hour.

Creation applies trim, crop, brightness/contrast/saturation and audio settings. Preset labels, warmth, cuts, text overlays and effects remain metadata; clients must render those pixels before upload. Legacy scheduled_at writes are rejected; use the versioned artist release scheduling endpoint after private encoding is ready. PATCH rejects creation-only media/edit settings; it does not re-encode existing videos.

Signed PUT URLs do not enforce the 500 MiB limit at the storage edge; the worker rejects oversized objects before downloading or publishing them. Configure retention for abandoned/rejected objects. A signed URL remains usable until expiry, so it is not a one-time upload token. Backend mode validates uploads before storing them in S3.

`DeleteVideo` removes owned source, thumbnail, and extracted original audio files, then deletes the video row; foreign keys cascade comments, reactions, likes, saves, shares, and views. Reports retain an encrypted metadata snapshot and nullable target references for review. Shared files still referenced by another video or library audio record, and external URLs, are preserved. Extracted original sound records/files are removed when their source video is deleted. It shares the processing lock with `ProcessVideo`. Storage failures preserve the deleted row for retry, with three attempts and 30/120-second backoff. Monitor failed jobs and retry failed deletions after fixing storage access. Files remain until the worker completes; object version history and CDN/browser caches follow the storage provider’s retention policies.

`SendAccountEmail` also uses the `default` queue and native PHPMailer integration, with three attempts and 30/120-second backoff. Run the queue worker under your process supervisor and restart it after deployment. The HTTP request should not run FFmpeg or send SMTP synchronously.

```sh
php spark queue:failed
php spark videos:retry --id=123
php spark audios:retry --id=456
```

The video retry command changes a failed/processing video to `processing` and dispatches it again. Use `--id=123` to retry only that video; omit `--id` to retry all failed or processing videos. Invalid IDs are rejected, and published/deleted/source_unavailable videos are skipped. Do not use a generic failed-job retry for a video still marked `failed`, since the job intentionally skips videos outside `processing`.

Deploy with `public/` as the web root. Keep `storage/`, cache/lock directories, and the application database writable by the appropriate workers. The default database queue uses the `jobs` and `failed_jobs` tables; database cache/locks use `caches` and `locks`. SQLite and file drivers require a shared local filesystem; use Redis or a shared server database for coordination across hosts. Local uploads and chunk staging also require shared storage or consistent routing. Completed chunk sessions and processing temporary files are cleaned up; configure retention for abandoned upload sessions in `storage/temp/upload-chunks`.

Backend S3 uploads need writable PHP/staging space and HTTP timeouts long enough for the final transfer. Align PHP `upload_max_filesize`/`post_max_size` and the web server body limit with the upload endpoints you expose. Chunk completion retains its parts after a storage error so it can be retried; a lost successful response requires a fresh upload session. Keep disk configuration consistent between HTTP and queue workers and restart workers after changing it.

## Code map

| Location | Responsibility |
| --- | --- |
| `routes/api.php` | The 157 versioned API operations and middleware assignments. |
| `app/Http/Controllers/Api/V1` | Account, video, profile, social, comment, and upload endpoints. |
| `app/Http/Requests` | Spark FormRequest rules and video editor field validation. |
| `app/Models` | Spark ORM fields, casts, relations, visibility and viewer scopes. |
| `app/Http/Resources` | Native Spark JsonResource classes for users, profiles, videos, comments, and notifications. |
| `app/Services/StorageService.php` | Native storage and media URL handling. |
| `app/Services/ChunkUploads.php` | Chunk manifests, locking, assembly, and cleanup. |
| `app/Jobs` | Durable video processing, deletion, and email delivery. |
| `app/Http/Controllers/DocsController.php`, `resources/views/docs.blade.php` | Registered-route metadata and the Blade API reference. |
| `.agents/skills/tinymvc-spark/SKILL.md` | Entry point for the installed TinyCore development guidance. |

List queries use native eager loading, `withCount`, `withExists`, `withSum`, and subqueries for author covers and viewer state. Resources do not query the database. Query-count tests compare one-item and twelve-item pages across feeds, comments, replies, followers, profiles, and saved/liked/own posts. Music catalog lookup remains in the frontend, as before.

The supplied schema includes `comments_reacts`, with a unique `(user_id, comment_id)` pair and cascading foreign keys, plus the existing `blocks`, `reports`, and `notifications` tables. Databases created before the edited initial migrations need the matching schema changes applied separately; rerunning migrations does not rerun an already recorded migration. No existing application database is modified by the test suite.

## Tests

```sh
php test
php test --filter=MediaApiTest
php test --filter=UploadApiTest
composer validate --strict
```

Tests cover the 157-operation route/reference contract, authentication and token expiry, Google signature/claim verification and account linking, ownership and visibility, native throttling/CORS, pagination, editor validation, social actions, multipart and chunk uploads, local/S3 media representation, static file delivery, signed upload construction, private signed playback, deletion retries/cascades, blocks, all six reactions, verification-gated login, bounded query counts, and queued processing/email. Artist coverage includes enrollment, capability limits, concurrent playlist edits, statistics, moderation and privacy integration. Billing/release coverage includes raw signatures, replay/reordering, lost-response recovery, refund/dispute allocation, renewal/account deletion, concurrent purchases/publication, private local/S3 draft transport, UTC/DST scheduling, downgrade, rights changes and queue failures. Communication coverage includes concurrent mutual-follow chat, consent revisions, atomic announcement quotas, retry-safe fan-out, token-bound Relay sessions, real reconnect recovery, named recurring workers and report/privacy lifecycle. Resource assertions check exact field sets so raw model data cannot replace the public API response.

Tests use isolated SQLite databases, queue/cache files, and media directories. One test base supplies model factories and native authentication; one HTTP helper starts and stops localhost fixtures for real multipart/chunk requests and S3 transfers. No test contacts a real bucket or sends email. Most process tests use controlled executable fixtures. The real decoder test runs automatically when FFmpeg and FFprobe are on PATH and otherwise reports a skip.

Google tests generate local RSA-signed tokens and replace only the HTTP key response; they exercise the real verifier, database, and login endpoint without contacting Google. A deployed Google OAuth client still needs a browser sign-in smoke test with its configured client ID.

The two PHP files in `tests/Fixtures` are server entry points: `http-router.php` boots the API against temporary storage, and `s3-router.php` receives local S3 requests. Both are needed by the upload tests; the endpoint contract lives directly in `ApiContractTest`.

Before deployment, verify real signed GET and PUT requests, bucket permissions/CORS, SMTP, FFmpeg/FFprobe, queue supervision, and the configured production database. The web server/CDN must serve media with byte-range support; Private local playback is streamed by PHP; public disk and S3 playback use their storage server. The local S3 fixture verifies application transfers, not AWS permissions or signature acceptance. The Laravel comparison is based on its routes, controllers, resources, requests, and test cases; its dependency directory is not present here.

### Step 1 audit follow-up

Audio uploads now have an hourly recovery task and `audios:retry` operator command, equivalent to video recovery. Only eligible processing/failed uploads are retried; ready, deleted and restricted audio is excluded. Restart existing workers to load the new recurring registration.

Notification lists, individual read responses and exports redact activity snapshots whose actor or content is now blocked, restricted, deleted or inaccessible. Visibility queries are batched per page. Password changes invalidate previously issued password-reset links. Guest-capable share/view endpoints reject activity attributed to suspended, unverified or incomplete accounts.

Foundation maintenance logs individual export/media cleanup failures, retains their rows for retry, and continues other cleanup and retention work. Monitor `Foundation cleanup failed` log entries and failed jobs; fix storage access before retrying. This audit changes no migration files and requires no additional database reset. See `docs/STEP_1_AUDIT.md` for verification and readiness.
