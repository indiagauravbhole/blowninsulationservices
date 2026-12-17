# Deployment Guide — Blown Insulation Services Admin Portal

All 4 upgrade phases are pushed to the private GitHub repository:
**`https://github.com/indiagauravbhole/blowninsulationservices`** (branch: `main`).

> Note: Because this is a **Laravel 10 + Filament 3.3 (PHP + MySQL)** application, it cannot be hosted on static GitHub Pages. Use either **Hostinger hPanel Git Deployment** or the included **GitHub Actions SSH Deploy** workflow below to publish to `https://blowninsulationservice.com/admin`.

---

## Option 1: Hostinger hPanel Git Auto-Deployment (Simplest)

1. In **Hostinger hPanel** → **Websites** → `blowninsulationservice.com` → **Advanced** → **Git**.
2. Connect repository: `https://github.com/indiagauravbhole/blowninsulationservices.git` (Branch: `main`).
3. Set the install path to your Laravel root folder (e.g., `domains/blowninsulationservice.com/public_html` or parent folder).
4. After pulling, run via Hostinger **SSH Access**:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan db:seed --class=RolesAndPermissionsSeeder --force
   php artisan storage:link
   php artisan optimize:clear
   ```

---

## Option 2: Automated GitHub Actions Deploy to Hostinger

Every push to `main` runs the automated test suite (`php artisan test`). To enable automatic deployment to Hostinger whenever tests pass, add these **Repository Secrets** in GitHub (**Settings → Secrets and variables → Actions**):

| Secret Name | Example / Where to Find It in Hostinger hPanel |
| :--- | :--- |
| `HOSTINGER_HOST` | SSH IP address from **Advanced → SSH Access** |
| `HOSTINGER_PORT` | Usually `65002` (from Hostinger SSH Access) |
| `HOSTINGER_USER` | SSH username (e.g., `u123456789`) |
| `HOSTINGER_SSH_KEY` | Private SSH key matching the public key added in Hostinger |
| `HOSTINGER_DEPLOY_PATH` | Full server path to your Laravel app (e.g., `/home/u123456789/domains/blowninsulationservice.com/public_html`) |

---

## Post-Deployment Checklist
- Rotate the default `superadmin@example.com` password immediately via `/admin/users` or `.env` (`SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD`).
- Verify `APP_DEBUG=false` and `APP_ENV=production` in `.env` on the server.
- Verify `/admin/mark-hr-compliance`, `/admin/muster-sheet`, `/admin/clients`, `/admin/employees`, and `/admin/invoices` load cleanly.
