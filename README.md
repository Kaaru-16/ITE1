# Teyvat Travel Services

A tour booking system for the seven nations of Teyvat, built with PHP, MySQL and plain JavaScript on XAMPP.

Travelers sign up, browse tour packages and scheduled departures, and book a trip. Each booking gets an invoice with add-ons and a payment deadline. Staff use the Guild Portal to review bookings, confirm them onto departures, and record payments.

## What's in the repo

| Folder or file | Purpose |
| --- | --- |
| `teyvat-site/` | Public website: nation pages, departures, sign-up, sign-in and password reset, the booking dialog, My Bookings, and account settings. |
| `guild-portal/` | Staff portal: booking queue, booking detail, payments, departure inventory, packages, passengers, and the Director's overview. |
| `shared/` | Code both sides use: sessions, CSRF, passwords, mail, payment methods, departure views, the profile photo editor, fonts, styles, page animations and the mouse pointer. |
| `database/` | PDO connection, invoice and departure rules, passenger checks, connection settings in `database/config/`, and the SQL files `schema.sql` and `seed.sql`. |
| `tests/` | Smoke test of the running site and a mail check. |
| `Dockerfile` | Runs the public site on Render. XAMPP does not need it. |

## Requirements

- XAMPP with Apache and PHP 8
- MySQL 8, or the MariaDB that comes with XAMPP
- Node.js 18 or newer, for the smoke test only

## Setup

1. Clone the repo into the XAMPP web folder so it is served at `http://localhost/ITE1/`:

   In Terminal:

   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/Kaaru-16/ITE1.git
   ```

2. Start Apache in the XAMPP Control Panel, and MySQL too if you use your own database (step 4).

3. The app uses the team's shared database. `database/config/db.php` connects to it (Aiven MySQL, with its CA certificate in `database/config/ca.pem`) and reads the password from `database/config/db-password.txt`, which comes with the repo. If that file is missing, pages show "The database password is missing on this computer."

4. Or use your own XAMPP database instead. `schema.sql` creates the `teyvat_travel` database and its 7 tables, and `seed.sql` adds the nations, packages, and departures. In phpMyAdmin (<http://localhost/phpmyadmin>), import `database/schema.sql` and then `database/seed.sql`. Or:

   In Terminal:

   ```powershell
   cd C:\xampp\htdocs\ITE1
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql"
   ```

   Then change `database/config/db.php` to the XAMPP settings, and don't commit that change. The file returns an array with `host`, `port`, `database`, `username`, `password`, and `ca`, the path to the CA certificate for TLS (`null` for XAMPP):

   ```php
   <?php
   return [
       'host' => '127.0.0.1',
       'port' => 3306,
       'database' => 'teyvat_travel',
       'username' => 'root',
       'password' => '',
       'ca' => null,
   ];
   ```

5. Put the mail settings in `database/config/mail.php`: `host`, `port`, `username`, `password` (a Gmail App Password), and `from_name`. With an empty password, emails are written to `database/config/mail-log.txt` instead of being sent, including the sign-up verification codes.

## Using it

- Website: <http://localhost/ITE1/teyvat-site/company.html>
- Guild Portal: <http://localhost/ITE1/guild-portal/>

## Public site

- Website: <https://teyvat-travel.onrender.com/>
- Guild Portal: <https://teyvat-travel.onrender.com/guild-portal/>

It runs on the free plan of [Render](https://render.com). Every push to `main` updates it within a few minutes.

- It uses the same shared database as XAMPP, so its bookings, accounts, and emails are real.
- After 15 minutes without visitors it goes to sleep. The next visit then takes about a minute, and everyone has to sign in again.
- Render blocks the ports that SMTP needs, so there a Google script in the project's Gmail account sends the emails, up to 100 a day. The script and its setup are in `database/config/mail-script.gs`. Render keeps its address under **Environment** as `TEYVAT_MAIL_SCRIPT`. Keep that address secret: whoever has it can send emails from the account.

## Animations and pointer

Both sites are animated in the style of Genshin Impact:

- The first page of a visit shows a "Now loading" screen. From then on, each page falls away as golden sand and uncovers the next one.
- Stars fly where you click, behind the mouse, and around buttons and cards. What belongs to a nation has the color of its element.
- Cards and pictures tilt toward the mouse, table rows light up in the color of their nation, and "Our Guild and Story" writes itself.
- Inside the Guild Portal it is calmer, so the tables stay easy to read: no stars behind the mouse and no shooting stars.
- The mouse pointer looks like the one in the game. Text on the pages can't be selected, except what you type into a field.

| File | What it does |
| --- | --- |
| `shared/css/motion.css` | The color of each nation (`--element`), the pointer, text selection, and the animations of the account pages and the Guild Portal. |
| `shared/js/motion.js` | The loading screen, the sand between pages, and where the mouse is on a card. |
| `shared/js/stars.js` | The flying stars. |
| `shared/image/pointer.svg`, `shared/image/pointer-hover.svg` | The pointer, normal and over something you can click. |
| `teyvat-site/css/motion.css`, `teyvat-site/js/animations.js` | The animations of the public pages. |

All movement stops if you turn off animation effects in Windows (**Settings > Accessibility > Visual effects**). A browser that doesn't support an effect skips it.

## Test accounts

| Role | Where to sign in | Email | Password |
| --- | --- | --- | --- |
| Director | Guild Portal | `kirk.anbasdelasma@teyvat.example` | Ask the team |
| Staff | Guild Portal | `staff@teyvat.example` | Ask the team |

The Director sees the KPI overview and manages packages, departures, passengers, and staff. The staff account can view and update the bookings assigned to it, but not manage the catalog. It is deactivated on the shared database: the Director can turn it back on with **Restore access** in Staff Management. These accounts are on the team's shared database; `seed.sql` adds no accounts.

The shared database also has demo data: staff Katheryne (view and update assigned bookings) and Cyrus (view all bookings only), a pending staff request from Noelle, 4 travelers, 5 bookings, and 6 payments. Ask the team for the demo accounts' password.

New staff ask for access with **Request a staff account** on the Guild Portal sign-in page, and the Director approves or rejects the request in Staff Management. Travelers make their own account on the website with **Create an account**, which emails a 6-digit code. **Forgot password?** on the sign-in page resets the password the same way.

To point the app at another database or mail account, for example a local copy for testing, set `TEYVAT_DB_CONFIG` or `TEYVAT_MAIL_CONFIG` to another config file.

## Tests

With Apache running:

```powershell
$env:TEYVAT_URL = 'http://localhost/ITE1/'; node tests/smoke.cjs
```

It checks pages, assets, APIs, and that hidden files stay hidden, without changing data. `TEYVAT_URL` is the address the site is served at.

To send a test email to the account in `mail.php`:

```powershell
C:\xampp\php\php.exe tests\mail-check.php
```