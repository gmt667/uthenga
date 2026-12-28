# Uthenga

Events, rooms, transport, drinks and tours across Malawi, booked in one place.

The site has six parts: Home, Events, Accommodation, Transport, Shop and Tourism.
Customers book, pay, and show a code at the door. Businesses sell and scan.

## Who uses what

| Person | Where | What they get |
| --- | --- | --- |
| Visitor | the public website | Browse everything, with live counts of tickets, seats, rooms and places left |
| Customer | `dashboard.php` | Tickets, payments, cart and drinks orders, account |
| Event organiser, transport company, lodge owner, tour guide | `vendor/portal.php` | A different home for each trade, listings and tickets with pictures, the gate scanner, scan to pay, money |
| Administrator, super administrator | `admin/`, on its own address | Businesses, listings, the Uthenga drinks shop, payments, support, settings |

Customers and businesses must create an account and enter the code sent to their
email before they can sign in. A business is then approved by an administrator.

## Set up

Needs PHP 8.2 or newer with PDO MySQL, GD and cURL, and MariaDB 10.6 or newer (the updates use MariaDB-only commands).

1. Copy `php_app/.env.example` to `php_app/.env` and fill it in.
2. Run `php php_app/run_migrations.php`. It is safe to run again after every update.
3. Point the web server at `php_app/`. Use HTTPS: phone cameras do not open without it,
   so neither the gate scanner nor scan to pay would work.
4. Point a second address, such as `admin.your-domain.com`, at the same folder and set
   `UTHENGA_ADMIN_URL`. `/admin` then stops answering on the public address.
5. Set `UTHENGA_SMTP_*`. Without a mail server nobody receives a sign-up code.
6. Set `UTHENGA_TICKET_SIGNATURE_SECRET` once and keep it. Changing it breaks tickets already sold.

7. Set `UTHENGA_DATA_KEY`, or back up `php_app/storage/data.key` once it appears. It locks the ID numbers
   businesses give; without it they cannot be read again.

Set `UTHENGA_SUPER_ADMIN_EMAIL`, `UTHENGA_SUPER_ADMIN_PASSWORD`, `UTHENGA_ADMIN_EMAIL` and `UTHENGA_ADMIN_PASSWORD` in
`.env`. The super admin and admin sign in with exactly those, and no page can change them. Once they are set,
the starter administrator accounts from `setup.sql` stop working.

## Charges, boosts and the shop

Each paid sale is charged a 2% fee and 1% tax (`uthenga_fee_rules`). Under Admin, Charges and boosts: approve
posters for the home page (MK 50,000 each), set the dollar rate, and see totals. Under Admin, Shop, Prices, stock and
photos: confirm prices and set real stock before selling. New drinks start at a placeholder stock of 24.

## Payments are off

`uthenga_financial_callback_commit_allowed()` in `php_app/includes/financial_controls.php`
returns false, so no customer can be charged and no withdrawal is sent. Everything up to
that point works. Turn it on only after testing real PayChangu payments and callbacks.

## Sample content

`php php_app/tools/sample_content.php install` adds invented events, buses, stays, tours,
taxis and cars, with paid tickets to practise scanning. `remove` takes them all away.
Samples can be booked only when `UTHENGA_ENV=development`.

## How the important parts work

- **What is left**: `includes/availability.php` counts tickets, seats, rooms and places.
  Pages print a count with `ut_left()`, and `assets/js/availability.js` refreshes it every 15 seconds.
- **The gate**: every scan, from any screen, goes through `includes/gate.php`. It locks the booking,
  lets each ticket in once, and never admits more than were sold.
- **Scan to pay**: `includes/scan_to_pay.php` makes the codes, `pay.php` is where they lead.
- **Rooms**: `includes/stay_setup.php` gives each room its nightly price and stock, so it can be booked.
- **Ask Amai**: `includes/amai.php` reads the question, searches what is on sale and answers with it.
  A Gemini key in `.env` only improves the wording. `trip-planner.php` adds up a whole trip.
- **Shared taxis**: `includes/shared_taxi.php`. Drivers work from `vendor/taxi.php`, passengers from `mbanda/`.
- **Helpers on the gate**: an organiser invites someone (`staff-invite.php`), who then scans from `gate-duty.php`,
  only for the events they were given.
- **Staff passwords**: set the `UTHENGA_SUPER_ADMIN_*` and `UTHENGA_ADMIN_*` lines in `.env`.
- **Time**: everything is stored in UTC and shown in Malawi time, with the helpers in `config.php`.
- **`frontend/`**: the earlier React app, kept for reference. The site no longer uses it; `ai.php` forwards its old links.

## Tests

- `php php_app/tests/ScanToPayTest.php`, and the other files in `php_app/tests/`
- `cd frontend && npm test`
- `python3 php_app/tests/browser/booking.py http://localhost/ customer@example.com password`

Three older tests in `tests/tie` (Availability, Context and Coordination) fail and did so before this work.

## What is on, Uthenga AI and the office

- **Posters**: boosted posters come first on the home page, then businesses' own events, then shows, FDH Bank Premiership matches and coaches sold elsewhere (`uthenga_whats_on`). Staff edit them at `admin/whats-on.php`. The artwork is drawn by `ut_poster()`; no crest or original poster is copied.
- **Teams** (`uthenga_teams`, `admin/teams.php`): Malawian league clubs and national sides. Vendors pick two for a sports event and can make a match day poster. Badges are drawn from initials until the office uploads the club's own logo.
- **Coaches**: fares, times and offices of companies that sell by phone (`uthenga_coach_fares`, `uthenga_coach_times`, `uthenga_coach_offices`). Who sells something and where the facts came from are staff notes and never shown to visitors.
- **Uthenga AI** (`includes/amai.php`) answers from the shop, listings, what is on and `includes/malawi_guide.php`. It never gives a price it has not looked up. Set `GEMINI_API_KEY` to let it search the web and show its sources.
- **Links between roles**: `includes/connect.php` tells a business or a customer when the office acts on something of theirs.
- **Going live**: `scripts/golive.sh rehearse` updates a copy of the live database, signs in as every kind of user (`scripts/walk.php`) and opens their pages. Run `live` only when it passes.

Developed by [GiantPlus](https://giantplus-mw.com/).

## Email

Codes are sent as info@uthenga.co. In the cPanel Terminal:

- `php ~/public_html/scripts/set_mail.php` connects a mail service (Brevo, Gmail or another) and tests it before saving. Without one, codes go through the shared server: some can land in spam, and Outlook refuses them.
- `php ~/public_html/scripts/mail_check.php` shows what happened to recent messages.

Staff can confirm people by phone under Waiting for a code. Sample accounts and the rehearsal copy never send email.
