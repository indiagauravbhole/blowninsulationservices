# Hostinger Shared Hosting Deployment Guide

This guide deploys **Blown Insulation Services** (Laravel 10 + Filament 3.3) to Hostinger shared hosting so that `https://blowninsulationservice.com/admin/login` loads cleanly over HTTPS with zero 404 or 500 errors.

---

## 1. Hostinger hPanel Prerequisites

### A. PHP Version (Required: **PHP 8.2** or **PHP 8.3**)
1. In **Hostinger hPanel** → **Advanced** → **PHP Configuration**.
2. Select **PHP 8.2** or **PHP 8.3** *(required by `phpoffice/phpspreadsheet ^5.13`; PHP 8.1 will fail `composer install`)*.

### B. Required PHP Extensions
In **hPanel → Advanced → PHP Configuration → PHP Extensions**, make sure these extensions are enabled:
- **`intl`** *(critical — Filament `->money('INR')` throws HTTP 500 without `intl`)*
- **`gd`** *(required by PhpSpreadsheet for Excel & Form A embedded photos/signatures)*
- **`zip`** & **`zlib`** *(required by PhpSpreadsheet `.xlsx` export)*
- **`pdo_mysql`** & **`mysqli`** *(MySQL database)*
- **`fileinfo`** *(required by Filament PDF/image uploads)*
- **`mbstring`**, **`xml`**, **`dom`**, **`xmlreader`**, **`xmlwriter`**, **`simplexml`**, **`bcmath`**, **`curl`**, **`ctype`**, **`iconv`**, **`openssl`**

### C. SSL / HTTPS
- Ensure **Force HTTPS** is enabled for `blowninsulationservice.com` in **hPanel → Security → SSL**.
- Root `.htaccess` preserves `/.well-known/` so Let's Encrypt renewals continue automatically.

---

## 2. Connect & Pull from Git

1. Connect `https://github.com/indiagauravbhole/blowninsulationservices.git` (branch `main`) via **hPanel → Advanced → Git** (or clone directly via SSH into `~/domains/blowninsulationservice.com/public_html`).
2. Confirm the root `.htaccess` (which forwards traffic into `public/` and blocks `.env` / hidden files) and `public/.htaccess` are both present.

---

## 3. Connect via Hostinger SSH (Port `65002`)

```bash
ssh -p 65002 uXXXXXXXXX@<YOUR_HOSTINGER_IP>
cd ~/domains/blowninsulationservice.com/public_html
```

*(If Hostinger's default `php` binary on CLI points to an older version, use `/usr/bin/php8.2` or `/usr/bin/php8.3` in the commands below — check with `php -v` first.)*

---

## 4. First-Time Environment Setup (Only on Initial Deploy)

```bash
cp .env.example .env
nano .env
```

Fill in your real Hostinger MySQL credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), mail settings, and confirm:
```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://blowninsulationservice.com
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
FILESYSTEM_DISK=public
```

Then run the first-time setup commands:
```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan storage:link
php artisan filament:optimize
php artisan optimize
```

> **Note:** Only run `php artisan key:generate` **once** on a fresh installation. Never re-run it on an existing production database with active sessions or encrypted data.
> If seeding an initial Super Admin account, set `SUPERADMIN_EMAIL` and a strong `SUPERADMIN_PASSWORD` in `.env` first, then run:
> ```bash
> php artisan db:seed --class=SuperAdminSeeder --force
> ```

---

## 5. Subsequent Redeploy Commands (After Pulling from Git)

```bash
ssh -p 65002 uXXXXXXXXX@<YOUR_HOSTINGER_IP>
cd ~/domains/blowninsulationservice.com/public_html

git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan storage:link
php artisan optimize:clear
php artisan filament:optimize
php artisan optimize
```

---

## 6. Permissions & Troubleshooting Checklist

1. **Writable directories**:
   ```bash
   chmod -R 775 storage bootstrap/cache
   ```
2. **If `public/storage` symlink already exists or fails on shared hosting**:
   ```bash
   rm -rf public/storage
   php artisan storage:link
   ```
3. **If `/admin/login` shows 404**:
   - Confirm root `.htaccess` exists in `public_html/.htaccess` and `public/.htaccess` exists in `public_html/public/.htaccess`.
   - Confirm `mod_rewrite` is active (enabled by default on Hostinger LiteSpeed).
4. **If `/admin/login` shows 500**:
   - Check `storage/logs/laravel.log` via SSH (`tail -n 80 storage/logs/laravel.log`).
   - Verify `php -v` is `8.2+`, `intl` extension is enabled (`php -m | grep -i intl`), `APP_KEY` is set in `.env`, and DB credentials in `.env` connect cleanly.
5. **If `/admin/login` loops or returns 419 Page Expired**:
   - Confirm `APP_URL=https://blowninsulationservice.com` (exact domain with `https://`, no trailing slash).
   - Confirm `SESSION_DRIVER=file`, `SESSION_SECURE_COOKIE=true`, and `storage/framework/sessions` is writable (`775`).
   - Run `php artisan optimize:clear && php artisan filament:optimize && php artisan optimize`.
6. **Verify live URLs**:
   - `https://blowninsulationservice.com/admin/login` → HTTP 200 (Filament login page)
   - `https://blowninsulationservice.com/.env` → HTTP 403 Forbidden (blocked by root `.htaccess`)
   - `https://blowninsulationservice.com/composer.json` → HTTP 403 Forbidden (blocked by root `.htaccess`)
