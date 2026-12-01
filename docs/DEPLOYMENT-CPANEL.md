# Deploying to cPanel

The platform needs **PHP 8.3 or newer** (your host offers PHP 8.4), MySQL/MariaDB and Composer. No Node.js build is required.

## One-time setup

1. **PHP version:** in cPanel *Select PHP Version* (or *MultiPHP Manager*), choose PHP 8.3+ for the domain or subdomain. Required extensions: `pdo_mysql`, `mbstring`, `openssl`, `intl`, `fileinfo`, `bcmath`, `ctype`, `tokenizer`, `xml`, `curl`, `gd` (PDF generation in Part 6).
2. **Database:** create a new MySQL database and user (*MySQL Databases*). Keep it separate from the legacy `djvxhzkz_dq` database; the old data is imported in Part 10.
3. **Code:** upload or `git clone` the repository **outside** `public_html`, e.g. `~/dataatease`.
4. **Web root:** point the (sub)domain's document root to `~/dataatease/public`. If the host cannot change the document root, symlink `public_html/<folder>` to `~/dataatease/public`.
5. **Environment:** copy `.env.example` to `.env` and set:
   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://<your-domain>
   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_DATABASE=<db>
   DB_USERNAME=<user>
   DB_PASSWORD=<password>
   SESSION_SECURE_COOKIE=true
   MAIL_MAILER=smtp           # plus your SMTP settings
   ```
6. **Install** (cPanel *Terminal*, or SSH):
   ```bash
   cd ~/dataatease
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=CountrySeeder --force
   php artisan dae:sync-roles
   php artisan dae:create-staff you@dataatease.com --name="Your Name"
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
7. **Scheduler and queue** (needed from Part 6 for PDFs and email). Add a cPanel *Cron Job* every minute:
   ```
   * * * * * cd ~/dataatease && php artisan schedule:run >> /dev/null 2>&1
   ```
8. **HTTPS:** enable AutoSSL and force HTTPS.

## Updating

```bash
cd ~/dataatease && git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```
