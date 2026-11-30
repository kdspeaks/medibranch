# Deploying to a VPS with CloudPanel

After the one-time setup below, deploying means **merging to `master`**. CI runs the
tests, and when they pass it SSHes into the server and runs `deploy.sh`:

1. Maintenance mode on
2. `git pull` (fast-forward only)
3. `composer install --no-dev`
4. `migrate --force`
5. Seed roles and permissions
6. Rebuild caches
7. Maintenance mode off

Assets in `public/build` are committed, so the server needs no Node.

The same script works by hand on the server: `bash deploy.sh`.

## 1. Create the site in CloudPanel

1. **Sites → Add Site → Create a PHP Site**
   - Application: **Laravel 11**, which sets the web root to `public/`
   - PHP version: **8.2 or newer**
   - Domain: e.g. `pharmacy.example.com`
   - Site user: e.g. `medibranch`. Note the password.
2. **Databases → Add Database**: create a database and user, then note the name, user and password.
3. **SSL/TLS → Actions → New Let's Encrypt Certificate** once DNS points at the VPS.

## 2. First install on the server

SSH in as the **site user**, not root, so file ownership matches PHP-FPM:

```bash
ssh medibranch@your-vps-ip
cd ~/htdocs
rm -rf pharmacy.example.com   # remove CloudPanel's placeholder site
git clone https://github.com/kdspeaks/medibranch.git pharmacy.example.com
cd pharmacy.example.com
cp .env.example .env
nano .env                     # see "Production .env" below
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan app:create-admin  # prompts for name, email, password
bash deploy.sh                # caches, storage link, brings the site up
```

If `php -v` shows a different version than the site uses, run the commands with the site's
binary instead, e.g. `php8.3 artisan ...` and `PHP_BIN=php8.3 bash deploy.sh`.

Do **not** run `php artisan db:seed` on production. The default seeder creates demo
medicines and a demo login with the password `password`.

Log in, then add your branches under **Branches** and set the site branch under **Settings**.

### Production .env

```dotenv
APP_NAME=MediBranch
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pharmacy.example.com

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_DATABASE=your_db
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password

SESSION_SECURE_COOKIE=true
REGISTRATION_ENABLED=false
```

## 3. Automatic deploys from GitHub (optional)

On your own computer, create a key used only for deploys:

```bash
ssh-keygen -t ed25519 -C "github-deploy" -f medibranch_deploy -N ""
```

- In CloudPanel, open the site, go to **SSH/FTP → SSH Keys**, and add the contents of `medibranch_deploy.pub`.
- Get the server's host key for the next step: `ssh-keyscan -p 22 your-vps-ip`.

On GitHub, go to **Settings → Secrets and variables → Actions** in the repo:

| Type | Name | Value |
|---|---|---|
| Secret | `SSH_HOST` | VPS IP or hostname |
| Secret | `SSH_PORT` | `22` (optional) |
| Secret | `SSH_USER` | the site user, e.g. `medibranch` |
| Secret | `SSH_PRIVATE_KEY` | contents of `medibranch_deploy` (the private key) |
| Secret | `SSH_KNOWN_HOSTS` | output of `ssh-keyscan` |
| Secret | `DEPLOY_PATH` | `/home/medibranch/htdocs/pharmacy.example.com` |
| Variable | `PHP_BIN` | e.g. `php8.3` (optional, default `php`) |
| Variable | `DEPLOY_ENABLED` | `true`, which turns the deploy job on |

The deploy job uses a GitHub **environment** named `production`. Under
**Settings → Environments → production** you can require a manual approval before each deploy.

Delete the local `medibranch_deploy` files once the secrets are saved.

## When a deploy fails

The site stays in maintenance mode, so customers never see a half-updated app. Read the
error in the Actions log or terminal, fix it, and run `bash deploy.sh` again. To bring the
old code back up instead, run `php artisan up`.

## Backups

In CloudPanel, open **Admin Area → Backups** (or **Databases → Export**) and schedule
database backups to remote storage. Stock and sales live only in the database.
