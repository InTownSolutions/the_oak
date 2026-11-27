# WhatsApp notifications for The Oak

## Current behaviour

No Node packages, third-party WhatsApp SDK, or payment changes are required.
Laravel's HTTP client sends approved templates through Meta Cloud API.

- `WHATSAPP_DRIVER=log` (default): records messages and simulates processing, without contacting Meta.
- `WHATSAPP_DRIVER=disabled`: does not create new notifications or process pending ones.
- `WHATSAPP_DRIVER=meta`: contacts Meta. With `WHATSAPP_LIVE=false`, only explicitly allowlisted test recipients can receive messages.
- Enquiry receipts and confirmed-booking messages go to customers who checked the optional WhatsApp consent box. Existing records without consent are not opted in automatically.
- Manual bookings have an unchecked consent box for staff to record actual customer permission. Enquiry-linked bookings inherit the enquiry's consent.
- Owner alerts require both `WHATSAPP_OWNER_NUMBERS` and `WHATSAPP_OWNERS_OPTED_IN=true`. Obtain each owner's permission first. These must be recipient numbers, not the sending SIM.
- Confirmation emails and WhatsApp notifications are created when a booking transitions to `Confirmed`. Saving edits to an already-confirmed booking does not resend confirmations. Call follow-up cannot mark an enquiry as booked independently.
- The authenticated `/admin/whatsapp` page shows notification history, template parameters, and delivery outcomes.

## Booking workflow

- Open an enquiry row, select services, enter the agreed total and record payment details. `Save Pending Booking` saves a draft; `Confirm Booking` explicitly confirms it after availability validation.
- Reopen the same row to update an existing booking, including manual bookings. Updates use `PATCH /admin/bookings/{booking}`; a repeated create request for an enquiry is rejected rather than making a duplicate or overwriting a newer booking.
- Original enquiry details remain available. Validation failures reopen the relevant form with entered values preserved.
- Confirmed banquet bookings reserve their hall/date. Confirmed room bookings consume category capacity for check-in-inclusive/check-out-exclusive dates. Pending and cancelled bookings do not reserve capacity. Admin writes are serialized with a database row lock; room confirmation and public availability share the same occupancy calculation.
- Payment verification remains a staff responsibility. No gateway or automatic verification is introduced by these changes.
- Deploy the new migration with `php artisan migrate --force` before using the updated admin code. It preserves booking records and replaces the old unconditional hall/date uniqueness constraint, which incorrectly blocked draft and cancelled bookings. Do not use a fresh migration or truncate existing data.
- WhatsApp delivery still requires the sender command/scheduler described below. Saving a confirmed booking queues its notification; it does not prove delivery.

## Local simulation

1. Run `php artisan migrate`. Do not use `migrate:fresh` on existing data.
2. Leave the driver as `log`; no Meta credentials or phone number are needed.
3. Submit an enquiry with WhatsApp consent and a valid phone number, or save a confirmed manual booking with recorded consent.
4. Run `php artisan whatsapp:send-pending`.
5. Open `/admin/whatsapp`. `Simulated` means no message was sent.

Indian mobile numbers may be 10 digits or include +91. International numbers must include + and the country code. A syntactically valid number is not proof it has WhatsApp; Meta reports actual delivery separately.

## Meta configuration (later)

The client should own the portfolio and sending number. Grant authorised technical access instead of sharing Facebook passwords. Leave the unused SIM unregistered in the WhatsApp app until selecting the onboarding route.

Create/configure the WhatsApp-enabled Meta app and supply these values privately in the server `.env`. Never commit credentials or place them in Blade/JavaScript:

```dotenv
WHATSAPP_DRIVER=meta
WHATSAPP_LIVE=false
WHATSAPP_TEST_RECIPIENTS="+91YOUR_TEST_RECIPIENT"
WHATSAPP_ACCESS_TOKEN="TOKEN_FROM_META"
WHATSAPP_PHONE_NUMBER_ID="NUMERIC_ID_FROM_META_NOT_THE_PHONE_NUMBER"
WHATSAPP_API_VERSION="SUPPORTED_VERSION_FROM_META_APP"
WHATSAPP_APP_SECRET="APP_SECRET_FROM_META"
WHATSAPP_VERIFY_TOKEN="YOUR_LONG_RANDOM_WEBHOOK_VERIFICATION_SECRET"
WHATSAPP_TEMPLATE_LANGUAGE=en
WHATSAPP_OWNER_NUMBERS="+91OWNER_ONE,+91OWNER_TWO"
WHATSAPP_OWNERS_OPTED_IN=true
```

The API version must be in `vNN.0` format and supported by the app. Use the exact approved template language (for example `en` or `en_US`), not an assumed translation. Meta generates the access token and app secret; the webhook verification token is a random secret you generate and enter in both systems. Use an appropriately scoped production token for release and manage expiry/rotation; temporary onboarding tokens are for testing only.

The app-level allowlist does not replace Meta's test-number recipient registration. Add authorised recipients in Meta too when using a Meta test sender. The new SIM's number alone is insufficient to send messages: the WhatsApp API account, credentials, and approved templates must be connected.

Publish an accurate privacy policy and approved customer support contact details before live rollout. The website's name and legal business details should match the client's genuine branding and verification information.

## Message templates

Submit these body-only templates in WhatsApp Manager, using positional text parameters in this exact order. Configure the environment names in `.env.example` if approved template names differ. Supply realistic sample values to Meta. Proposed classification is utility; Meta determines approval/classification, including for internal owner alerts. Do not assume the default test `hello_world` template accepts these parameters.

### oak_enquiry_received

```text
Hi {{1}}, The Oak has received your enquiry {{2}} for {{3}}. Preferred date: {{4}}. Our team will contact you to discuss the details. This is not a confirmed booking. Reply STOP to stop WhatsApp updates.
```

Parameters: customer name, enquiry reference, service, preferred date (or "To be discussed").

### oak_owner_enquiry

```text
New enquiry at The Oak from {{1}}. Reference: {{2}}. Service: {{3}}. Preferred date: {{4}}. Customer phone: {{5}}. Please review the enquiry in the admin dashboard. Reply STOP to stop WhatsApp alerts.
```

Parameters: customer name, enquiry reference, service, preferred date, customer phone.

### oak_booking_confirmed

```text
Hi {{1}}, your booking {{2}} at The Oak is confirmed. Services: {{3}}. Dates: {{4}}. Total: {{5}}. Advance recorded by our team: {{6}}. Thank you for choosing The Oak. Reply STOP to stop WhatsApp updates.
```

Parameters: customer name, booking reference, services, date summary, total amount in INR, recorded advance in INR. Messages do not verify a payment independently; values come from the admin booking record.

### oak_owner_booking_confirmed

```text
Booking confirmed at The Oak for {{1}}. Reference: {{2}}. Services: {{3}}. Dates: {{4}}. Total: {{5}}. Advance recorded: {{6}}. Customer phone: {{7}}. Reply STOP to stop WhatsApp alerts.
```

Parameters: customer name, booking reference, services, date summary, total, advance, customer phone.

## Webhook

### Local TLS certificates

If local PHP reports cURL error 60, configure a trusted CA certificate bundle using `WHATSAPP_CA_BUNDLE` (an absolute readable PEM path). On this Windows checkout a copy of the bundled certifi CA store is kept in ignored `storage/app/private/whatsapp-ca.pem`. Keep it updated through a trusted source. This local path must not be copied into Cloudways configuration; normally the server's system CA store works with this setting empty. TLS verification is always enabled. cURL certificate errors 60/77 are recorded as failures before HTTP submission, not uncertain delivery; correct the CA configuration before retrying them.

- Callback: `https://YOUR_LIVE_DOMAIN/webhooks/whatsapp`.
- Verification token: same value as `WHATSAPP_VERIFY_TOKEN`.
- Subscribe the app to the WhatsApp account's `messages` events.
- GET answers Meta's verification challenge. POST verifies the raw-body HMAC signature with the app secret and restricts events to the configured phone-number ID.
- Status callbacks update accepted/sent/delivered/read/failed states without downgrading delivered/read messages when older events arrive.
- Exact inbound `STOP` and `UNSUBSCRIBE` texts suppress future notifications to that number, including owner alerts. Pending/blocked messages are cancelled. Messages already in flight may still complete. This is not an inbox or automated support bot; other incoming messages are not retained or answered.
- Opt-out is persistent. Do not clear suppression records without renewed, documented consent. There is deliberately no automatic re-enrolment from an old booking or a retry.

## Scheduler / Cloudways deployment

After pulling changes:

```sh
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
```

Configure ONE application cron entry to run Laravel's scheduler every minute. Replace both paths with the actual PHP 8.2+ executable and application root on Cloudways:

```cron
* * * * * cd /ABSOLUTE/APP/ROOT && /PATH/TO/php artisan schedule:run >> /ABSOLUTE/APP/ROOT/storage/logs/scheduler.log 2>&1
```

If Cloudways supplies frequency fields, put only the command (without the five asterisks) in its command field. This implementation uses a persisted message outbox and scheduled command, so it does NOT require a separate queue worker for WhatsApp. Do not configure a second duplicate scheduler. Start in log mode and verify the cron processes messages before switching to Meta test mode.

## Reliability and operations

- Outgoing events are deduplicated per event, record, and recipient. Repeated processing of the same notification does not send it again. Separate booking records remain separate events; this is not HTTP booking-submission idempotency.
- No API call occurs in the customer/admin request. If recording a notification fails, the booking/enquiry stays saved and an application error is logged; investigate and recover the missed notification manually. There is no automatic historical backfill.
- Each batch claims rows atomically. HTTP 429 rejections retry automatically up to three attempts; explicit rejections can be retried from the admin screen after correction, provided no provider message ID was recorded.
- Timeouts, 5xx responses, malformed successes, and interrupted sends are marked `unknown`. Do not blindly retry: Meta may already have accepted them. Signed callbacks can reconcile them using the opaque callback key. There is no promise of exactly-once network delivery.
- `Accepted` only means Meta accepted the request, not that the recipient received it. Check webhook delivery status.
- Messages older than 24 hours expire rather than surprising customers with stale updates. Cancelled/unconfirmed bookings are not sent when processed.
- Simulation rows stay simulated even after enabling production. They are never replayed to real customers.
- Logs omit message bodies, credentials, and recipient phone numbers. The database and authenticated delivery screen contain customer data: restrict account access, secure backups, and set a retention policy before release. Deleting an enquiry/booking deletes its associated notification rows; opt-outs remain to honour the recipient's preference.
- Before public rollout, audit who can access `/admin`, including the existing registration policy. Notification access follows the application's current admin authentication.

## Go-live checklist

Confirm templates, scoped credentials, HTTPS callback, signature verification, cron execution, client privacy notice, recorded opt-ins, owner recipients, and delivery/STOP tests. Only then set `WHATSAPP_LIVE=true` and refresh the config cache. Keep the sending SIM active and define who monitors customer replies separately.

## Automated checks

Run `php artisan test` with PDO SQLite enabled. Tests use an isolated in-memory database and fake HTTP/mail delivery, never the live database or Meta. On this Windows PHP installation the SQLite DLLs are present but disabled by default; enable them just for the test process with:

```sh
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit
```

References: [Meta template message API](https://www.postman.com/meta/whatsapp-business-platform/request/o65u5m5/send-message-template-text), [Meta webhook documentation](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/overview), [WhatsApp messaging policy](https://whatsappbusiness.com/policy/).
