# Deploying CallyWorld

CallyWorld needs PHP 8.2, a MySQL or MariaDB database, and a disk that keeps uploaded files (product photos, profile photos and videos are saved under `public/img`, `public/profiles` and `public/videos`).

The repository includes a production `Dockerfile`, so any host that runs containers can run it. Four ways are described below, including a free one (2b).

## 1. Settings

Copy `.env.production.example` to `.env.production` (it is ignored by git) or enter the same values in your host's environment variables. The important ones:

| Variable | Value |
|---|---|
| `APP_KEY` | Run `php artisan key:generate --show` once and paste the result. Keep it the same across deploys, or every session is lost. |
| `APP_URL` | The public address, for example `https://callyworld.example.com`. It is used in verification e-mail links. |
| `APP_DEBUG` | `false`. Never `true` on a public site, it shows stack traces and settings. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Your database. |
| `MYSQL_ATTR_SSL_CA` | Only for databases that require an encrypted connection, such as TiDB Cloud. In the Docker image, use `/etc/ssl/certs/ca-certificates.crt`. |
| `TRUSTED_PROXIES` | `*` when the host puts the app behind its own load balancer (Render, Railway, Fly.io, a reverse proxy). |
| `SESSION_SECURE_COOKIE` | `true` once the site is served over https. |
| `RUN_MIGRATIONS` | `true` to create and update the tables when the container starts. |
| `SEED_DEMO_DATA` | `true` to add the demo accounts and products (see the README). Safe to leave on, the seeder never duplicates rows. Turn it off for a real shop. |
| `MAIL_*` | An SMTP provider to send verification e-mails. With `MAIL_MAILER=log` nothing is sent and new accounts must be verified by hand. |
| `MAIL_FROM_ADDRESS` | An address on a domain your SMTP provider lets you send from. |
| `STRIPE_KEY`, `STRIPE_SECRET` | Optional Stripe test keys for card payments. |

## 2a. A VPS with Docker (simplest to keep running)

Any small Linux server with Docker works (Hetzner, DigitalOcean, Lightsail, Oracle Cloud free tier, ...).

```bash
git clone https://github.com/bilalkaderi/CallyWorld.git
cd CallyWorld
cp .env.production.example .env.production
nano .env.production        # APP_KEY, APP_URL, DB_PASSWORD, mail settings

docker compose --env-file .env.production up -d --build
```

This starts the app and a MariaDB database. The database and the uploads are kept in Docker volumes, so they survive restarts and rebuilds. The site listens on port 8080 (`HOST_PORT=80` in `.env.production` publishes it on port 80 instead).

For https, put a reverse proxy in front, for example [Caddy](https://caddyserver.com/docs/quick-starts/reverse-proxy):

```bash
caddy reverse-proxy --from callyworld.example.com --to localhost:8080
```

To update later:

```bash
git pull
docker compose --env-file .env.production up -d --build
```

## 2b. Free: Render + TiDB Cloud

Good for a portfolio demo, at no cost. The limits of the free plans:

- The app sleeps after 15 minutes without visitors. The next visit takes up to a minute to load while it starts again.
- Files uploaded on the live site (new product photos, profile photos, videos) are lost whenever the app restarts. The demo products' images are part of the build and always come back.
- No e-mail is sent (`MAIL_MAILER=log`), so new sign-ups can't verify their accounts. The demo accounts are already verified.

The app and its tests have been checked against TiDB v8.5, the version TiDB Cloud runs.

**Database (TiDB Cloud):**

1. Sign up at [tidbcloud.com](https://tidbcloud.com) and create a **Starter** cluster. Pick an AWS region close to the Render region in `render.yaml` (Frankfurt, so `eu-central-1`).
2. Open the cluster's **SQL Editor** and run `CREATE DATABASE callyworld;`.
3. Click **Connect**, generate a password, and note the **host**, **username** (it looks like `xxxxxxxx.root`) and **password**. The port is `4000`.

**App (Render):**

1. On your computer, run `php artisan key:generate --show` and copy the output (it starts with `base64:`).
2. Sign up at [render.com](https://render.com) with your GitHub account.
3. Choose **New > Blueprint**, select the CallyWorld repository, and Render reads `render.yaml`.
4. Fill in the values it asks for:
   - `APP_KEY`: the key from step 1.
   - `APP_URL`: `https://callyworld.onrender.com`. Render shows the real address once the service exists. If it's different, update this value afterwards.
   - `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`: from TiDB.
5. Click **Apply**. The first build takes a few minutes. When the container starts, it creates the tables and the demo data.
6. Open the address and sign in with a demo account from the README.

Every push to `main` deploys again automatically. To show the site in an interview, open it a minute beforehand so it is awake.

## 2c. A container platform (Render, Railway, Fly.io, ...)

1. Create a MySQL or MariaDB database, on the same platform or elsewhere, and note its host, port, name, user and password.
2. Create a web service from this GitHub repository. The platform detects the `Dockerfile`.
3. Add the settings from step 1 as environment variables, with `TRUSTED_PROXIES=*` and `RUN_MIGRATIONS=true`. The container listens on the `PORT` the platform gives it.
4. Attach a persistent disk or volume at `/var/www/html/public/img`, and also at `public/profiles` and `public/videos` if the platform allows several. Without one, uploaded photos disappear on every deploy (the demo images are restored automatically).

## 2d. Shared hosting with cPanel (no Docker)

1. Create a MySQL database and user in cPanel.
2. On your computer, run `composer install --no-dev --optimize-autoloader` and upload the whole project (including `vendor/`) to a folder **outside** `public_html`, for example `~/callyworld`.
3. Point the domain's document root to `~/callyworld/public`. If the host doesn't allow that, copy the contents of `public/` into `public_html` and change the `__DIR__.'/../'` paths in `public_html/index.php` so they point at `~/callyworld`.
4. Create `~/callyworld/.env` from `.env.production.example`. Leave `TRUSTED_PROXIES` empty unless the host says otherwise.
5. In cPanel's terminal (or over SSH):

   ```bash
   cd ~/callyworld
   php artisan migrate --force
   php artisan db:seed --force      # optional demo data
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

6. Make sure `storage/`, `bootstrap/cache/`, `public/img`, `public/profiles` and `public/videos` are writable by the web server.

## 3. After the first deploy

- Open the site, sign in with the demo accounts from the README, and place a test order.
- Change the demo passwords, or set `SEED_DEMO_DATA=false` and remove the demo accounts if the site is for real use.
- Register a new account and check that the verification e-mail arrives and its link points at `APP_URL`.
- After changing `.env` on shared hosting, run `php artisan config:cache` again. The Docker image does this on every start.
