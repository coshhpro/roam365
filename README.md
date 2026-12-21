# Roam365

Travel eSIM store. Plain PHP 8 + SQLite, Stripe Checkout, eSIM Access API.

- `public/` – web root (deployed to `public_html`)
- `app/` – application code (deployed to `~/roam365_app/app`, outside the web root)
- `~/roam365_app/storage/` – SQLite database and logs (never in git)

Keys and passwords are entered in `/admin/settings` and stored in the database, never in this repo.

Local preview: `php tools/sync.php && ROAM_MAIL_LOG=1 php -S 127.0.0.1:8080 -t public public/index.php`

Deploy: push to `main`, then cPanel › Git Version Control › Update from Remote › Deploy HEAD Commit.
Cron (every 5 min): `curl -s "https://roam365.co.uk/cron?key=…"` (exact line shown in Admin › Settings).
