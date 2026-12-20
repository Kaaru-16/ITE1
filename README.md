# Teyvat Travel Services

A tour booking system for the seven nations of Teyvat, built with PHP, MySQL and plain JavaScript on XAMPP.

Travelers sign up, browse tour packages and scheduled departures, and book a trip. Each booking gets an invoice with add-ons and a payment deadline. Staff use the Guild Portal to review bookings, confirm them onto departures, and record payments.

## What's in the repo

| Folder | Purpose |
| --- | --- |
| `teyvat-site/` | Public website: nation pages, departures, sign-up, sign-in and password reset, the booking dialog, My Bookings, and account settings. |
| `guild-portal/` | Staff portal: booking queue, booking detail, payments, departure inventory, packages, passengers, and the Director's overview. |
| `shared/` | Code both sides use: sessions, CSRF, passwords, mail, payment methods, departure views, fonts and styles. |
| `database/` | PDO connection, invoice and departure rules, passenger checks, connection settings in `database/config/`, and the SQL files `schema.sql` and `seed.sql`. |
| `tests/` | Smoke test of the running site and a mail check. |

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

2. Start Apache and MySQL in the XAMPP Control Panel.

3. Create the database. `schema.sql` creates the `teyvat_travel` database and its 7 tables, and `seed.sql` adds the nations, packages, and departures. In phpMyAdmin (<http://localhost/phpmyadmin>), import `database/schema.sql` and then `database/seed.sql`. Or:

   In Terminal:

   ```powershell
   cd C:\xampp\htdocs\ITE1
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql"
   ```

4. Put the database settings in `database/config/db.php`. The file returns an array with `host`, `port`, `database`, `username`, `password`, and `ca`, the path to the CA certificate for TLS. For the XAMPP database:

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

   For a cloud MySQL server such as Aiven, use its host, port and user, and set `ca` to the CA certificate (`database/config/ca.pem`). The password stays off GitHub, which blocks pushes that contain it: the project's `db.php` reads it from `database/config/db-password.txt`, which git ignores. Ask the team for the password and save it there.

5. Put the mail settings in `database/config/mail.php`: `host`, `port`, `username`, `password` (a Gmail App Password), and `from_name`. With an empty password, emails are written to `database/config/mail-log.txt` instead of being sent, including the sign-up verification codes.

## Using it

- Website: <http://localhost/ITE1/teyvat-site/company.html>
- Guild Portal: <http://localhost/ITE1/guild-portal/>

## Test accounts

| Role | Where to sign in | Email | Password |
| --- | --- | --- | --- |
| Director | Guild Portal | `kirk.anbasdelasma@teyvat.example` | `password126->?$%%%` |
| Staff | Guild Portal | `staff@teyvat.example` | `08fd3a5a5eb0f573d4d4e8ad` |

The Director sees the KPI overview and manages packages, departures, passengers, and staff. The staff account can review every booking but not manage the catalog. These accounts are on the team's shared database; `seed.sql` adds no accounts.

Travelers make their own account on the website with **Create an account**, which emails a 6-digit code. **Forgot password?** on the sign-in page resets the password the same way.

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