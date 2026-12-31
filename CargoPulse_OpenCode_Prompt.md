# CargoPulse: Smart Shipment Management System
*Every kilo counted. Every kilometre visible.*

You are the lead full-stack developer. Build this project exactly as specified. It is a VTU community project by team "The Impact" for MSME industries: transport charges based on quantity, plus live shipment tracking.

## 0. Working rules
- Build one phase at a time (section 10). After each phase, run its checks, fix failures, report results, then STOP and wait for "next".
- No placeholder buttons, dead links or fake data hard-coded in the UI. Every screen reads from MySQL.
- Never say something works unless you ran it. Say what you could not test.
- Keep a README with setup steps and demo logins.

## 1. Stack (fixed)
- Frontend: HTML5, CSS3 (custom properties, grid), vanilla JavaScript ES modules
- Backend: PHP 8 REST-style JSON API using PDO
- Database: MySQL/MariaDB, `smart_shipment_db`
- Server: XAMPP (must also run on Linux `/opt/lampp`)
- Libraries via CDN, pinned versions: Leaflet (OpenStreetMap tiles, with attribution), Chart.js, a QR code library
- No frameworks, no build step, no paid APIs

## 2. Roles
| Role | Can do |
|---|---|
| Customer (industry) | Get quotes, compare transporters, book, track, chat, pay (simulated), download invoice, rate |
| Transporter | Manage vehicles, drivers and own rates; accept or reject bookings; assign driver; see earnings |
| Driver | Mobile-first screen: assigned trips, update status, share live location, upload delivery photo, enter delivery OTP |
| Admin | Approve transporters, manage users, materials and base rules; live map of all trips; analytics; audit log |
| Public | Track by tracking ID (no login, no personal data shown) |

Customers and transporters self-register (transporters need admin approval). Transporters create drivers. Admin is seeded. Every API endpoint checks role AND ownership on the server.

## 3. Pricing engine (server side only)
- `chargeable_kg = max(actual_kg, length_cm * width_cm * height_cm * packages / volumetric_divisor)`
- `freight = max(min_charge, base_fee + (chargeable_kg / 1000) * distance_km * rate_per_tonne_km)`
- `total = (freight + material_surcharge + express_fee) * (1 + tax_percent / 100)`
- `volumetric_divisor` and `tax_percent` are admin settings, not constants.
- Distance: OSRM public routing (cache results). If it fails, use haversine * 1.3 and label it "estimated".
- Only vehicles with enough capacity are offered.
- Show the full price breakdown. Save it with the booking so later rate changes do not alter old invoices.

## 4. Shipment lifecycle
`REQUESTED -> ACCEPTED -> ASSIGNED -> PICKED_UP -> IN_TRANSIT -> OUT_FOR_DELIVERY -> DELIVERED`
Side states: `REJECTED`, `CANCELLED` (only before PICKED_UP).
- Enforce transitions on the server; log each one in `tracking` with time and actor.
- Accepting a booking must be atomic so it cannot be accepted or assigned twice.
- A driver or vehicle cannot be on two active trips.
- DELIVERED requires the customer's 6-digit OTP; photo proof optional.

## 5. Features
1. Instant quote calculator with animated price breakdown
2. Transporter comparison: cheapest, fastest, top rated
3. Map picker for pickup and drop
4. Tracking ID (`CP-2026-XXXXXX`, random, unique) and QR code
5. Live map with moving truck, route line, ETA and progress timeline
6. Notification bell with unread count and toast alerts
7. Per-shipment chat between customer, transporter and driver
8. Delay alert when ETA is passed
9. Printable invoice
10. Ratings after delivery
11. Dashboards with charts: spend, shipments, on-time rate, earnings
12. Shipment history with search, filters, CSV export
13. **Demo mode:** admin button that moves a truck along its route, clearly badged "SIMULATED"

## 6. Real time
- Short polling every 3 s of `/api/updates?since=<last_event_id>`, backed by an `events` table. Return only events the user may see.
- Pause when the tab is hidden; back off on errors and show "Reconnecting".
- Driver location: `navigator.geolocation.watchPosition`, sent at most every 10 s, only during an active trip, with a visible "Sharing location" indicator and Stop button.
- Geolocation needs HTTPS or localhost. Document this for phone testing.

## 7. UI design
- Look: "logistics control tower". Dark navy base, electric cyan accent, amber for warnings; light mode too.
- Glass-style cards, large tabular numbers, one consistent icon set, one font with a system fallback.
- Motion: count-up stats, smooth truck movement, animated timeline, skeleton loaders. Respect `prefers-reduced-motion`.
- Landing page: hero with animated route illustration, live quote widget, how it works, tracking search.
- Sidebar on desktop, bottom navigation on mobile. Driver screen uses big one-thumb buttons.
- Every view has loading, empty and error states. Readable contrast and keyboard access.

## 8. Database
`users, industries, transporters, drivers, vehicles, materials, rates, shipments, tracking, locations, notifications, messages, events, ratings, payments, settings, audit_log`
Use foreign keys, indexes on tracking_id, status, user ids and event id, DECIMAL for money. Provide `schema.sql` and `seed.sql` with sample Karnataka routes (Belagavi, Hubballi, Bengaluru) and one demo account per role. Label sample rates as sample.

## 9. Security
`password_hash`/`password_verify`, prepared statements only, CSRF tokens, session ID regeneration on login, output escaping, login and public-tracking rate limits, upload checks (type, size, random name, no script execution), config kept out of git.

## 10. Phases and checks
1. **Foundation:** schema, auth, roles, layout, theme. *Check:* each role logs in; a customer calling an admin API gets 403.
2. **Quote and booking:** rates, vehicles, pricing, comparison. *Check:* hand-calculate 3 quotes, including a minimum-charge case, and match them.
3. **Workflow:** accept, assign, status, OTP. *Check:* illegal jumps and double-accept are rejected.
4. **Live:** map, location, notifications, chat, demo mode. *Check:* two browsers update within 5 s without reload.
5. **Business:** invoices, ratings, analytics, history, export.
6. **Polish:** responsive at 360 px, accessibility, security review, full end-to-end run from booking to delivery, README.

## Out of scope (list as future work)
Real payments, SMS, native apps, export shipments.
