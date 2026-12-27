<p align="center">
  <img src="public/assets/logo/cornertill-logo.svg" alt="CornerTill" width="320">
</p>

<p align="center">
  A simple point of sale (POS) web app for small shops: inventory, checkout with barcode, bills, and a sales dashboard. In English and Arabic (right to left).
</p>

<p align="center">
  <a href="https://cornertill.com"><b>Use it at cornertill.com</b></a> (free during the beta)
  &nbsp;·&nbsp;
  <a href="#try-it-with-docker"><b>Try it on your computer with Docker</b></a>
</p>

![CornerTill checkout page: product grid with stock, barcode field, and the cart with taxes and total](public/assets/screenshots/cornertill-checkout.png)

If CornerTill is useful to you, please give the repository a star. Stars help other shop owners and developers find it.

<div dir="rtl">

**بالعربية:** كورنر تِل نظام نقاط بيع (كاشير) على الويب للمتاجر الصغيرة: إدارة المخزون، والبيع بقارئ الباركود، وطباعة الفواتير، ولوحة للمبيعات. الواجهة بالعربية والإنجليزية مع دعم كامل للاتجاه من اليمين إلى اليسار. استخدمه مجانًا خلال الفترة التجريبية على https://cornertill.com

</div>

CornerTill (Arabic: كورنر تِل) is a KafLabs product. Its former name is Laptop POS.

# Features

- **Inventory:** products with name, price, stock, barcode, image, and description. Prices with or without tax. A list of the products that are out of stock.
- **Checkout:** add products with a click, a search, or a barcode scanner. Change the quantities, take cash (with the change calculation) or a digital payment, and print the receipt.
- **Sales on credit:** a customer can pay later, or pay a part. A list shows the unpaid bills and the money that the customers owe. With an optional customer name on an unpaid bill, the shop finds all bills of one customer and receives one payment for them. The name is not on the receipt. The bill keeps its number and its link when the customer pays, and after an edit.
- **Bills:** all sales with their details. Each receipt has a QR code that opens the bill online.
- **Dashboard:** sales, bills, the cash share of the money received, products, and the monthly sales chart.
- **Business settings:** currency, tax rate, and logo. Owner and cashier accounts.
- **Two languages:** English and Arabic, with a full right-to-left layout. The app selects the browser language, and a switch changes it.
- **Stack:** Laravel 12, Inertia, React 18 with TypeScript, Tailwind CSS, and MySQL. One Docker image.

The screenshots use the demo data of `database/seeders/ScreenshotDemoSeeder.php`.

| Inventory | Dashboard |
|---|---|
| ![Inventory page](public/assets/screenshots/cornertill-inventory.png) | ![Dashboard page](public/assets/screenshots/cornertill-dashboard.png) |

# Try it with Docker

You need Docker with Docker Compose. This starts CornerTill and a MySQL database on your computer, with demo data:

```shell
git clone https://github.com/Ahmad-Alkaf/CornerTill
cd CornerTill
echo "APP_KEY=base64:$(openssl rand -base64 32)" > .env
docker compose up -d --build --wait
docker compose exec app php artisan db:seed --class=ScreenshotDemoSeeder --force
```

Open http://localhost:8080 and log in as `ali@example.com` with the password `password`. The first build takes some minutes.

- To make your own store, click "Register". There is no mail server: the email verification link is in `docker compose logs app`.
- Stop: `docker compose down`. Delete all data: `docker compose down -v`.
- `docker-compose.yml` is for a trial on your computer only (fixed database passwords, no HTTPS). For a server, see [Deploy on Coolify](#deploy-on-coolify). For the license terms, read [License](#license).

# Contributing

Open pull requests to the `dev` branch. The live site deploys from the `production` branch.

# Development Environment (without Docker)

Clone the repo to your local computer:
```shell
git clone https://github.com/Ahmad-Alkaf/CornerTill
```
Navigate to the cloned project folder:
```shell
cd CornerTill
```
Install the dependencies:
```shell
composer install
```
copy `.env.example` file and rename the copy to `.env`. This file is not in the repo because it is sensitive:
```shell
cp .env.example .env
```

Configure the database information in the `.env` file (`DB_*`).
```js
DB_DATABASE=yourdatabase_name
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

Sets the `APP_KEY` value in your `.env` file:
```shell
php artisan key:generate
```

Create the `database/migrations` schema:
```shell
php artisan migrate
//OR to drop all existing tables
php artisan migrate:fresh
```

Seed the database with fake data. 
Note: there will be a user with email of `asdf@asdf.asdf` and password of `asdfasdf`, you can login directly with it. 
```bash
php artisan db:seed
```

Generate a link folder (shortcut) on the public directory to serve the client with files that located on a private directory.
```bash
php artisan storage:link
```

Install all dependencies:
```shell
npm install
```

Run Vite, to hot module reloading (HMR):
```shell
npm run dev
```

In a separate terminal run the Laravel app:
```shell
php artisan serve
```

# Launch switches

`config/features.php` reads these variables. They hide features; they do not remove code.

| Variable | Default | Effect |
|---|---|---|
| `PAYMENTS_ENABLED` | `false` | `false`: free beta. Paddle plans, pricing, subscription routes, the Paddle webhook, and Paddle.js are off (routes return 404). The pages show "Free during beta". Every business uses the beta limits. `true`: the Paddle subscription flow works as before (see the warning below). |
| `BETA_MAX_ACCOUNTS`, `BETA_MAX_PRODUCTS`, `BETA_MAX_BILLS_PER_MONTH` | `2`, `500`, `15000` | Beta limits for each business (same as the Basic plan). |
| `SOCIAL_GOOGLE_ENABLED` | `true` | Google login button and `/auth/google/*` routes. |
| `SOCIAL_GITHUB_ENABLED` | `false` | GitHub login button and `/auth/github/*` routes. |
| `SOCIAL_X_ENABLED` | `false` | X login button and `/auth/x/*` routes. |

A disabled provider hides its button, and its routes return 404. The privacy policy names only Google; name each other provider there (sections 4 and 7) before you turn it on.

**Before you set `PAYMENTS_ENABLED=true`:** name the payment provider in Privacy section 7 (`resources/js/Pages/Anyone/PrivacyPolicy.tsx`), update Terms section 7 (`resources/js/Pages/Anyone/TermsAndConditions.tsx`), publish a refund policy and link it from the pricing cards, and change `LEGAL_LAST_UPDATED` (`resources/js/Utilities/Constant.ts`). The legal pages now say that CornerTill takes no payments and has no paid plans, and the flag does not change them.

# Language

The app detects the browser language. Arabic browsers get Arabic; all other browsers get English (the default). The EN/AR switch in the guest header and the app header changes the language. The selected language is kept in `localStorage` (`i18nextLng`) and a cookie (`i18next`). The home page also has an Arabic URL, `/ar`, which is always Arabic, so that search engines (which send no language) can index it; a visit to `/ar` saves Arabic as the selected language, so the next pages stay in Arabic; both home URLs have `hreflang` links, and on the home page the switch is a link between `/` and `/ar`. Arabic uses a full right-to-left layout: `<html dir="rtl">`. Use logical Tailwind classes (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`, `text-start`, `rounded-s-`, ...) and `rtl:space-x-reverse`, not `ml-`/`mr-`/`left-`/`right-`. Exception: classes on Material Tailwind components go through its tailwind-merge 1.8, which does not know logical classes; there use physical classes with `ltr:`/`rtl:` variants. Wrap user text (names, descriptions) in `<bdi>`.

Server messages (validation, flash, error pages, emails) follow the same language: the `SetLocale` middleware reads the path (`/ar`), then the `i18next` cookie, then `Accept-Language`. A queued email is rendered in the queue worker, which has no request: send it with `->locale(app()->getLocale())`. Arabic texts are in `lang/ar/*.php` and `lang/ar.json`. Translations are in `public/locales/<lang>/translation.json`.

# Deploy on Coolify

Domain: **https://cornertill.com** (apex) is the canonical host. Add `www.cornertill.com` too and redirect it to the apex with HTTP 301.

Build pack: **Dockerfile** (the repository `Dockerfile`). The image builds the Composer and Vite assets. No build-time variable is necessary.

- **Port:** `8080`.
- **Health check:** `GET /api/health`. It returns HTTP 200 `{"status":"ok","database":"ok"}` when Laravel runs and MySQL answers, and HTTP 503 when MySQL fails. The route has no session and no auth. The database check waits at most about 2 × `DB_HEALTH_TIMEOUT` (default 2 seconds); when the MySQL host name does not resolve, the DNS lookup can add about 10 seconds. In Coolify, set the health check path to `/api/health` and the port to `8080`.
- **Start:** the container caches config, routes, views, and events. Then `php artisan db:wait` waits until MySQL answers (at most `DB_WAIT_SECONDS`, default 60; after a server reboot MySQL can start after the app). If MySQL stays down, the start stops with exit code 1. The roles `all` and `web` then run `php artisan migrate --force` (it tries again for about 60 seconds). Set `RUN_MIGRATIONS=false` to skip it. Then it runs `php artisan bills:fill-sale-values`: bills that an older version wrote (also the old container during a rolling deploy) get their stored tax rate, currency, and prices. The scheduler repeats it every hour. It is safe to run any number of times.
- **Persistent storage:** add a Coolify volume mount at `/var/www/html/storage`. It holds the uploads (`storage/app/public/products-images` and `storage/app/public/businesses-logo`), sessions, and the framework cache. The image already links `public/products-images` and `public/businesses-logo` to these folders (the same result as `php artisan storage:link`). Use a volume, not a root-owned bind mount: the app runs as `www-data`. For S3-compatible storage, set `FILESYSTEM_DISK=s3` and the `AWS_*` values instead.
- **Deleted businesses:** "Delete business" is a soft delete. Support can restore a business with `php artisan business:restore <id>` (see `--help`). Every day, `php artisan business:purge-deleted` permanently deletes all data of each business that was deleted more than 30 days before (`config/constants.php`). This also applies to businesses that an older version deleted. Before the first deploy of this feature on a database that has older deleted businesses, run `php artisan business:purge-deleted --dry-run` to see what the first daily run will delete.
- **Queue worker and scheduler:** with the default `CONTAINER_ROLE=all`, supervisord runs nginx, PHP-FPM, `php artisan queue:work`, and `php artisan schedule:work` (it runs `schedule:run` every minute) in the same container. To run them as separate Coolify services, use the same image with `CONTAINER_ROLE=web` for the app, `CONTAINER_ROLE=worker`, and `CONTAINER_ROLE=scheduler`.

Required environment variables:

| Variable | Value |
|---|---|
| `APP_KEY` | Output of `php artisan key:generate --show`. The container does not start without it. |
| `APP_URL` | `https://cornertill.com` |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` (image defaults) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The dedicated MySQL database |
| `QUEUE_CONNECTION` | `database` (image default; the `jobs` table comes from the migrations) |
| `FILESYSTEM_DISK` | `local` (image default; uploads on the volume) or `s3`. Do not leave it empty: `config/filesystems.php` then selects the S3 disks. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` | SMTP account |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `noreply@kaflabs.com`, `CornerTill` |
| `MAIL_REPLY_TO_ADDRESS`, `MAIL_REPLY_TO_NAME` | `support@kaflabs.com`, `CornerTill Support` (defaults). Every email gets this Reply-To header, because the sender address has no mailbox. Empty address: no header. |
| `ADMIN_REPORT_EMAIL` | Receiver of the daily database table counts email (scheduled task): businesses, users, products, and bills, the businesses registered in the last 7 days, and the businesses with a bill in the last 7 days. Empty: no email; the counts go only to the log (`Daily Schedule: Email Me Database Tables Counts`). |
| `SENTRY_LARAVEL_DSN` | DSN of the Sentry project for server error reports. Empty: Sentry is off. Set it as a runtime-only variable. `config/sentry.php` and `App\Support\SentryScrubber` keep the user, IP address, request body, cookies, and SQL values out of the reports. Test: `php artisan sentry:test` in the container. |
| `SENTRY_BROWSER_DSN` | DSN of a separate Sentry project for browser error reports. Empty: the browser SDK is not downloaded and nothing is sent. Set it as a runtime-only variable; the page gets it in a `<meta>` tag. `resources/js/sentry.ts` keeps the user, cookies, headers, bodies, query strings, and console text out of the reports. In the Sentry project, keep "Prevent Storing of IP Addresses" on. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GITHUB_CLIENT_ID`, `GITHUB_CLIENT_SECRET` | OAuth apps, or turn the provider off with its `SOCIAL_*_ENABLED` switch |
| `PAYMENTS_ENABLED` | `false` for the free beta (read the warning in "Launch switches" before `true`) |

Logs go to the container output (`LOG_CHANNEL=stderr`).

Local test of the image:

```shell
docker build -t cornertill .
docker run --rm -p 8080:8080 -e APP_KEY=base64:... -e DB_HOST=... -e DB_DATABASE=... \
  -e DB_USERNAME=... -e DB_PASSWORD=... -v cornertill-storage:/var/www/html/storage cornertill
curl -i http://localhost:8080/api/health
```

# License

Copyright (C) KafLabs (https://kaflabs.com). CornerTill is open source under the [GNU Affero General Public License v3.0](LICENSE) (`AGPL-3.0-only`). If you change it and run it as a network service, you must offer the changed source to its users. See the license for the conditions.

Third-party images keep their own licenses, and the AGPL does not cover them.
