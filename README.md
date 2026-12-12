# Jack Gym SaaS

Gym management app built with Laravel 11, Blade, Alpine.js, Tailwind CSS 4 and Vite.
It runs in two modes: **handover** (one gym owns the full app) and **saas** (gym owners pay a subscription).

## Modes

`PROJECT_MODE` in `.env` picks the mode.

| Mode | What it does |
| --- | --- |
| `handover` | The owner has the full app. No subscription pages. |
| `saas` | Gym owners renew a subscription. A saas admin manages gyms, plans and settings. |

In saas mode, an expired gym is sent to the renewal page. The check lives in
`app/Http/Middleware/SetGymContext.php`.

## Requirements

- PHP 8.2 or newer with the `pdo_mysql` extension
- Composer
- Node.js 20 or newer
- MySQL 8 (SQLite works for tests)

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Set the database values in `.env`, then run:

```bash
php artisan migrate --seed
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`.

## Demo logins

Passwords come from `.env` (`DEMO_OWNER_PASSWORD`, `SAAS_ADMIN_PASSWORD`).

- Gym owner: `owner@jackgym.test` / `password`
- SaaS admin: `saas@jackgym.test` / `password`

## Common commands

```bash
php artisan serve                     # start the app
npm run dev                           # Vite dev server
npm run build                         # build front-end assets
php artisan migrate --seed            # migrate and seed
php artisan route:list                # list routes for the current mode
```

Routes that only exist in saas mode are behind `is_saas()`. Add
`PROJECT_MODE=saas` when you list or test them.

## Scheduled jobs

Run the scheduler every minute on the server:

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

| Command | When | What it does |
| --- | --- | --- |
| `memberships:process-expired` | daily | Marks overdue memberships and trials as expired. |
| `attendance:auto-checkout` | every 15 min | Closes forgotten member and staff check-ins. |

### Auto check-out

A member or staff member who forgets to check out is closed by the system at
the gym closing time. Set the time in **Settings > Gym Information > Closing
time** (default `22:00`).

The closed row keeps `auto_checked_out = true` and `check_out_source = auto`.
Attendance tables show an amber **Auto-checkout** badge for these rows.
A member who checked in after closing time is closed at `23:59`.

Run it by hand with:

```bash
php artisan attendance:auto-checkout
```

## Notifications

Every role gets in-app notifications through `App\Services\NotificationService`:

- Gym staff get new clients, payments, leave requests, support tickets, auto
  check-out summaries and subscription changes.
- A staff member gets their own payslip, leave decision, assigned lead,
  appointment and PT session.
- A client gets check-in and check-out receipts, membership updates, payment
  receipts, appointment reminders, support replies and announcements.
- A SaaS admin gets new gym signups and new support tickets.

The bell polls `/notifications/unread` every 3 seconds. The count, the list and
a toast update without a page reload. Notifications are stored in the database
and sent inline, so no queue worker is needed. For large announcement sends,
set `QUEUE_CONNECTION=database` and run `php artisan queue:work`.

## Tests

```bash
PROJECT_MODE=saas php artisan test
```

The suite uses in-memory SQLite. `TenantIsolationTest` covers gym isolation and
the payment webhook.

## Code style

```bash
vendor/bin/pint          # fix style
vendor/bin/pint --test   # check style only
```

## Front end

- `resources/js/spa.js` swaps the page area on internal links.
- `resources/js/app.js` holds the AJAX helpers. Add `data-ajax` to table actions
  and filters with `data-ajax-filter`, or `data-ajax-form` to a page form to
  submit it without a full reload.

## Payments

Razorpay is used for gym payments and for saas subscriptions.
Webhook URLs:

- Gym: `POST /api/payments/webhook`
- SaaS: `POST /api/payments/saas-webhook` (saas mode only)

Both routes skip CSRF because Razorpay sends no token. Each request must carry a
valid `X-Razorpay-Signature` header. Set the webhook secret in Gym Settings (gym)
or SaaS Settings (platform). Without a secret the signature check fails, so all
webhooks are rejected with 400 and payments are only confirmed on the return page.
