# ElectronicsShop

An English storefront and branch management application built with Laravel 13, React 19, Inertia, TypeScript, Vite and PostgreSQL.

## Run on Omarchy or Linux

Extract the archive and open its ElectronicsShop folder. Run as your normal user.

```bash
bash demo.sh
```

Open [the store](http://127.0.0.1:8010) or [staff sign-in](http://127.0.0.1:8010/staff/login). Use **ElectroDemo!26** for each sample account.

| Access | Email |
| --- | --- |
| Customer | customer@electronics.test |
| Owner and all permissions | owner@electronics.test |
| Branch manager | manager@electronics.test |
| Sales, payments and counter | sales@electronics.test, reviewer@electronics.test, cashier@electronics.test |
| Warehouse and repairs | stock@electronics.test, technician@electronics.test |

The first run installs packages from the lockfiles. It needs internet access, PHP 8.4+ with PDO PostgreSQL, mbstring, OpenSSL, DOM, fileinfo, cURL, GD and pcntl, Composer 2, Node 22.12+ and npm, PostgreSQL server tools, and util-linux. The script starts its own database on local port 55449, the web server, a queue worker and the scheduler. Stop with Ctrl+C. Rerun the same command to resume. Keep `.electronics-demo`, `.env` and `storage` private.

## A short tour

- Select a branch, search for `AB14` or browse by category. Compare up to four models. The bag, wishlist and model selections stay in this browser. Sign in to order.
- Use two separate browser profiles for the customer and owner. In the Bahir Dar workspace, accept order **ES-DEMO-108**. Submit a sample screenshot and a unique test reference as the customer. Staff check receipt of funds independently before approving the transfer. Prepare the order, mark it ready and use the customer’s collection code. All products, bank accounts and transactions in the demo are fictional. Never send money.
- For a phone, record a unique serial and optional IMEIs at handover. Inventory is counted per branch and variant until then. Open **My devices** as the customer or **Devices & repairs** as the technician for the sample headset case.
- In **Shop settings**, save a draft, review it and publish. The default demo already has ETB transactions. To try another region, run `ELECTRO_SAMPLE_SALES=false bash demo.sh` on the first launch of a fresh extraction. Select a two-decimal currency before the first order or cash shift. Verify all prices and fees manually. The app keeps one trading currency per installation.
- For a custom local database, use a fresh extraction with `DB_DATABASE=electronics DB_USERNAME=electronics DB_PASSWORD='your-password' bash start.sh`. Create the database first. Local email goes to `storage/logs/laravel.log`. Set SMTP credentials and `ELECTRO_DEMO_SKIP_OTP=false` in `.env` to test privileged email challenges. Staff invitation links expire after 24 hours.

## Verify

While the demo is running, open another terminal in the project folder.

```bash
php artisan test
npm run check
CHROME_BIN=/usr/bin/chromium npm run smoke
```

The tests rebuild a separate `electronics_test` database. To exercise a complete purchase including payment upload, use `ELECTRO_WRITE_DEMO=yes CHROME_BIN=/usr/bin/chromium npm run smoke` on disposable demo data. It consumes one sample phone.

## Before real use

The launchers are local development tools. Use a new database, a unique app key, working mail, private file storage and tested backups for live data. Set `APP_ENV=production`, `APP_DEBUG=false` and the initial `ELECTRO_OWNER_NAME`, `ELECTRO_OWNER_EMAIL` and `ELECTRO_OWNER_PASSWORD` before seeding. Remove the bootstrap password afterwards. Configure branch details, payment accounts, customer policies, a scheduler, queue workers and storage links. Use genuine product photos and specifications. Transfer verification and delivery coordination are manual. The demo includes layered artwork, CSS perspective and pointer lighting with reduced-motion support.

## Email on Vercel

Set `GOOGLE_MAILER_CLIENT_ID`, `GOOGLE_MAILER_CLIENT_SECRET`, `GOOGLE_MAILER_REFRESH_TOKEN` and `MAIL_FROM_ADDRESS` as sensitive production variables. Use a Gmail account with the Gmail API enabled and a refresh token authorized for `gmail.send`. The sender address must match that account. Keep these credentials out of the repository and client bundle.

The hosted demo uses in-memory mail during setup and Gmail for application requests. Reserved example domains such as `.test` cannot receive messages. Owners can open settings and select **Send test email** to check the configured sender’s inbox. Staff sign in directly at `/staff/login`.
