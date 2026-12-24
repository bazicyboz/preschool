# Deploying on Hostinger web hosting

This puts the whole platform on one domain on Hostinger's shared (web) hosting:

- `https://your-domain/api/v1/...` is the Laravel API.
- Every other address is the web app, served as static files (no Node.js server needed).

You never upload code by hand. GitHub builds a ready-to-run copy of the site on every push to `main` (the **Hostinger bundle** workflow) and commits it to the `hostinger` branch. Hostinger pulls that branch.

Database details and passwords go only into `api/.env` on the server. Never put them in the repository.

## What runs where

| Part | On Hostinger web hosting |
| --- | --- |
| API | PHP 8.3, from `api/public/index.php` through the root `.htaccess` |
| Web app | Static HTML and JavaScript in `site/` (all current screens work: sign-in, dashboard with Customize, leads, reports with downloads, set password) |
| Database | Hostinger's MariaDB. The schema and all tests are checked on MariaDB 10.11 in CI |
| Scheduled jobs and queue | One cron job every minute runs Laravel's scheduler, which also sends queued emails |
| Not possible on this plan | A long-running queue worker, WebSockets, server-side rendering. None of these are needed today |

## 1. PHP version (once)

hPanel → **Websites** → your site → **Advanced** → **PHP Configuration**:

1. Choose **PHP 8.3**.
2. Under **PHP extensions**, make sure `intl`, `sodium`, `fileinfo`, `mbstring`, `pdo_mysql`, `zip` and `gd` are ticked (`zip` and `gd` are for Excel and PDF report downloads).

## 2. Database (once)

hPanel → **Databases** → **MySQL Databases**. Create a database and user if you haven't, and note the database name, user name and password.

From the website itself, the database host is `localhost`. The `srvNNNN.hstgr.io` host that hPanel shows is for connecting from outside Hostinger. You don't need it here.

## 3. Git deployment (once)

1. Empty the site's folder first. Hostinger can only deploy into an empty folder, so delete the default `index.php` or `default.php` with **File Manager**.
2. hPanel → your site → **Advanced** → **GIT**:
   - **Repository**: `https://github.com/bazicyboz/preschool.git`
   - **Branch**: `hostinger`
   - **Directory**: leave empty to deploy into the site's `public_html`
3. Press **Create**, then **Deploy**.
4. For automatic deployment on every push, press **Auto Deployment** and copy the webhook URL. In GitHub, go to the repository → **Settings** → **Webhooks** → **Add webhook**, paste the URL and save.

The `hostinger` branch appears after the **Hostinger bundle** workflow has run once on GitHub (Actions tab). You can also start it by hand there with **Run workflow**.

## 4. The `.env` file (once)

In **File Manager**, open the site folder, then `api/`:

1. Copy `.env.hostinger.example` to `.env`.
2. Edit `.env` and fill in:

| Key | Value |
| --- | --- |
| `APP_URL` | `https://your-domain` (for example the subdomain you pointed at Hostinger) |
| `FRONTEND_URL` | the same address as `APP_URL` |
| `DB_HOST` | `localhost` |
| `DB_DATABASE` | your database name from step 2 |
| `DB_USERNAME` | your database user from step 2 |
| `DB_PASSWORD` | that user's password |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | a mailbox from hPanel → **Emails**, for invites, password resets and absence notices |

Leave `APP_KEY`, `JWT_SECRET` and `PAYMENT_WEBHOOK_SECRET` empty. The next step creates them on the server.

## 5. Finish each deployment

This runs the database migrations, creates the secret keys the first time, and caches the configuration. Run it after the first deployment and after every later one.

**With SSH** (hPanel → **Advanced** → **SSH Access**; Hostinger uses port 65002):

```bash
cd ~/domains/<your-site-folder>/public_html   # the folder hPanel shows for the site
php -v                                          # should say 8.3
bash post-deploy.sh
```

If `php -v` shows another version, run it as `PHP=/opt/alt/php83/usr/bin/php bash post-deploy.sh` (ask Hostinger support for the PHP 8.3 path if that one doesn't exist).

**Without SSH**: add a one-time cron job (see step 7) with the command `bash /home/<user>/domains/<your-site-folder>/public_html/post-deploy.sh >> /home/<user>/post-deploy.log 2>&1`. Read the log in File Manager, then delete the cron job.

Check `https://your-domain/api/v1/health`. It should answer `"status":"ok"` with `"database":"ok"`.

## 6. Create your school and first login (once)

```bash
cd ~/domains/<your-site-folder>/public_html/api
php artisan preschool:install
```

It asks for the school group name, a short sign-in code for the group, the first branch, and the School Admin's name and email. It then prints a one-time link (and emails it when mail is set up). Open the link to choose the admin password. Without SSH, run the same command from a one-time cron job, give every answer as an option (`--group="..." --slug=... --branch="..." --code=... --admin-email=... --admin-name=...`), and read the link from the log file. Delete the log afterwards.

The demo data and demo logins are never loaded on a production server.

**Lost a password, or the invite link?** Run `php artisan preschool:reset-link` in the same `api` folder to see each school group's sign-in code and its School Admin emails, then `php artisan preschool:reset-link you@example.com` for a new one-time link (it expires in 30 minutes). Open it and choose a new password.

## 7. Cron job (once)

hPanel → **Advanced** → **Cron Jobs** → **Custom**, every minute (`* * * * *`):

```
/usr/bin/php /home/<user>/domains/<your-site-folder>/public_html/api/artisan schedule:run >> /dev/null 2>&1
```

This sends follow-up reminders, scheduled announcements and queued emails, builds large report downloads, marks overdue invoices each night and deletes report files older than 7 days (Dubai time). Use the PHP 8.3 path from step 5 if `/usr/bin/php` is another version.

## 8. SSL (once)

hPanel → **Security** → **SSL**: install the free certificate for your domain, then turn on **Force HTTPS**. The refresh-token cookie needs HTTPS to work in browsers.

## Updating

Push to `main`. GitHub rebuilds the `hostinger` branch, Hostinger pulls it (automatically with the webhook, or press **Deploy**), then run `bash post-deploy.sh` again. Uploaded documents and `api/.env` stay in place between deployments.

## Still to set up before parents use it

- **SMS or WhatsApp codes**: parents can sign in by email invite today. Codes by text need a provider account (Unifonic, Twilio or Meta WhatsApp) and an adapter.
- **Online card payments**: checkout asks parents to pay at the office until a payment provider account (for example N-Genius) is set up.
- **Backups**: turn on Hostinger's daily backups, and download a database export regularly.
