# CargoPulse

**Smart Shipment Management System**  
*Every kilo counted. Every kilometre visible.*

CargoPulse is a VTU community project by Team **The Impact** for MSME industries. It supports quantity-based transport pricing and shipment tracking.

## Stack
- Frontend: HTML5, CSS3 (custom properties, grid), vanilla JavaScript (ES modules-style scripts)
- Backend: PHP 8 REST-style JSON API (PDO)
- Database: MySQL/MariaDB (`smart_shipment_db`)
- Server: XAMPP (Apache + MariaDB). Also compatible with Linux `/opt/lampp`.
- Libraries (CDN, pinned): Leaflet 1.9.4, Chart.js 4.4.1, QRCodeJS 1.0.0 (used in later phases)

## Phase 1 (Foundation) - implemented
- Database schema (`sql/schema.sql`) and seed data (`sql/seed.sql`)
- Session auth (register/login/logout/me) with role checks
- Roles: Customer, Transporter, Driver, Admin (+ Public tracking endpoint)
- Role-based dashboard shell with responsive sidebar / mobile bottom nav
- Dark/light theme (logistics control tower style)
- Public shipment tracking lookup (no personal data exposed)
- Public server-side quote estimate (uses real DB settings/materials)
- Admin transporter approval workflow

## Phase 2 (Quote and booking) - implemented
- Transporter vehicle management API + dashboard UI (`api/transporter/vehicles.php`)
- Transporter rate-rule management API + dashboard UI (`api/transporter/rates.php`)
- Server-side pricing engine (`api/pricing.php`) using the spec formula (volumetric weight, min charge, material surcharge, express fee, tax from settings)
- Distance via OSRM public routing with cache; fallback to haversine * 1.3 labeled `estimated`
- Customer quote comparison API (`api/customer/quote.php`) with eligible-vehicle filtering (capacity) and tags (cheapest/fastest/top rated)
- Customer booking API (`api/customer/book.php`) that recalculates server-side and stores full price breakdown snapshot with the shipment
- Customer dashboard: New Booking (map picker for pickup/drop, quote comparison, booking) and My Shipments list
- Public landing quote estimate now uses the same server-side pricing helper

## Setup (XAMPP on Windows)
1. Install XAMPP and start **Apache** and **MySQL**.
2. Place the project folder in XAMPP htdocs:
   - `C:\xampp\htdocs\cargoPlus`
   (or keep it elsewhere and configure Apache alias; easiest is htdocs.)
3. Create/import the database:
   - Open phpMyAdmin or MySQL CLI and run:
     - `sql/schema.sql`
     - `sql/seed.sql`
   - CLI example (from project folder):
     ```powershell
     C:\xampp\mysql\bin\mysql.exe -u root < sql\schema.sql
     C:\xampp\mysql\bin\mysql.exe -u root < sql\seed.sql
     ```
4. Configure API:
   - Copy `api/config.sample.php` to `api/config.php` if needed.
   - Default XAMPP settings are already set (`root`, empty password, localhost).
5. Open the app:
   - `http://localhost/cargoPlus/`

## Setup (Linux /opt/lampp)
1. Copy project to `/opt/lampp/htdocs/cargoPlus`.
2. Start services: `sudo /opt/lampp/lampp start`
3. Import schema/seed:
   ```bash
   /opt/lampp/bin/mysql -u root < sql/schema.sql
   /opt/lampp/bin/mysql -u root < sql/seed.sql
   ```
4. Ensure `uploads/` is writable by the web server.
5. Open `http://localhost/cargoPlus/`.

## Docker (fast deploy / local)
```bash
docker compose up --build
```
App: `http://localhost:8080` (MySQL auto-initialized from `sql/schema.sql` + `sql/seed.sql`).

## Railway (recommended for quick live hosting)
1. Create a Railway project from this folder/repo (use your own GitHub account; do not use cyberhatc).
2. Add a **MySQL** service in Railway.
3. Deploy this app as a Docker service (uses included `Dockerfile`).
4. Set env vars in the app service:
   - `DB_HOST` (from Railway MySQL)
   - `DB_PORT` (usually 3306)
   - `DB_NAME` (Railway DB name)
   - `DB_USER`
   - `DB_PASS`
   - `APP_SECURE_COOKIES=true`
5. Import `sql/schema.sql` then `sql/seed.sql` into the Railway MySQL database.
6. Open the generated Railway URL.

## Render (Docker)
- Deploy as a Docker web service using this repo/folder.
- Use an external MySQL (Railway MySQL/PlanetScale-compatible MySQL) and set the same `DB_*` env vars.
- Set `APP_SECURE_COOKIES=true`.

## Development demo logins (local seed only)
Use these only with `sql/seed.sql` (local/dev). Do **not** use in production.

| Role | Email | Password |
|---|---|---|
| Admin | `admin@cargopulse.local` | `Admin@123` |
| Customer | `customer@cargopulse.local` | `Customer@123` |
| Transporter (approved) | `transporter@cargopulse.local` | `Transporter@123` |
| Driver | `driver@cargopulse.local` | `Driver@123` |

## Production setup
1. Import `sql/schema.sql` then `sql/seed.prod.sql` (no demo users).
2. Set env vars:
   - `APP_ENV=production`
   - `APP_SECURE_COOKIES=true`
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` (first admin auto-created if no admin exists)
3. Do not use default passwords. Set strong admin password.

## Phase 1 checks (run)
- Each role logs in and lands on the role dashboard (manual via browser, verified by API tests below).
- A customer calling an admin API gets `403` (verified by API test).

### API smoke tests (local PHP server)
Run from project root:

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8088 -t .
```

Then in another terminal use the provided curl/PowerShell calls (see `docs`/notes in chat) or test manually:
- `GET /api/auth/me.php` returns `authenticated:false` and a CSRF token.
- `POST /api/auth/login.php` logs in each demo role.
- `GET /api/admin/overview.php` returns 403 for customer, 200 for admin.
- `GET /api/public/track.php?tracking_id=CP-2026-100001` returns public tracking timeline.

## Security notes (implemented)
- Passwords hashed with `password_hash` / verified with `password_verify`
- PDO prepared statements only
- CSRF token required for state-changing API requests
- Session ID regenerated on login
- Role checks on server; transporter approval gate for transporter operations
- Public tracking rate-limited; login/register rate-limited
- Config kept out of git (`api/config.php` ignored)

## Geolocation note (for later phases)
Driver live location (`navigator.geolocation.watchPosition`) requires HTTPS or `localhost`. For phone testing, use HTTPS or a tunnel that serves over HTTPS.

## Project structure
```text
api/                PHP JSON API endpoints
  auth/             login, logout, register, me
  admin/            admin endpoints
  customer/         customer endpoints
  transporter/      transporter endpoints
  driver/           driver endpoints
  public/           public tracking & quote estimate
assets/
  css/              app.css (theme + layout)
  js/               api.js, ui.js
sql/
  schema.sql        full database schema
  seed.sql          demo data (Karnataka routes)
index.html          landing page
login.html          login
register.html       registration
dashboard.html      role-based dashboard shell
```

## Out of scope (future work)
- Real payments, SMS, native apps, export shipments
- Full booking/pricing workflow (Phase 2+)
- Live map/location updates and chat (Phase 4)
- Invoices, ratings, analytics, CSV export (Phase 5)