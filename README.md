# Teyvat Travel Services

A tour booking system for the seven nations of Teyvat, built with PHP, MySQL and plain JavaScript on XAMPP.

Travelers sign up, browse tour packages and scheduled departures, and book a trip. Each booking gets an invoice with add-ons and a payment deadline. Staff use the Guild Portal to review bookings, confirm them onto departures, and record payments.

## What's in the repo

| Folder | Purpose |
| --- | --- |
| `teyvat-site/` | Public website: nation pages, departures, sign-up and sign-in, the booking dialog, My Bookings, and account settings. |
| `guild-portal/` | Staff portal: booking queue, booking detail, payments, departure inventory, packages, passengers, and the Director's overview. |
| `shared/` | Code both sides use: sessions, CSRF, passwords, mail, payment methods, departure views, fonts and styles. |
| `database/` | PDO connection, invoice and departure rules, passenger checks, and connection settings in `database/config/`. |
| `tests/` | Smoke test of the running site and a mail check. |

## Requirements

- XAMPP with Apache and PHP 8
- A MySQL database with the Teyvat Travel schema. Schema changes are run separately, for example in DBeaver, not from this repo.
- Node.js 18 or newer, for the smoke test only

## Setup

1. Clone the repo into the XAMPP web folder so it is served at `http://localhost/ITelect/ITE1/`:

   ```powershell
   git clone https://github.com/Kaaru-16/ITE1.git C:\xampp\htdocs\ITelect\ITE1
   ```

2. Put the database settings in `database/config/db.php`. The file returns an array with `host`, `port`, `database`, `username`, `password`, and `ca`, the path to the CA certificate for TLS (`database/config/ca.pem`).

3. Put the mail settings in `database/config/mail.php`: `host`, `port`, `username`, `password` (a Gmail App Password), and `from_name`. With an empty password, emails are written to `database/config/mail-log.txt` instead of being sent.

4. Start Apache in the XAMPP Control Panel.

## Using it

- Website: <http://localhost/ITelect/ITE1/teyvat-site/company.html>
- Guild Portal: <http://localhost/ITelect/ITE1/guild-portal/>

To point the app at another database or mail account, for example a local copy for testing, set `TEYVAT_DB_CONFIG` or `TEYVAT_MAIL_CONFIG` to another config file.

## Tests

With Apache running:

```powershell
node tests/smoke.cjs
```

It checks pages, assets, APIs, and that hidden files stay hidden, without changing data. Set `TEYVAT_URL` to test another address.

To send a test email to the account in `mail.php`:

```powershell
C:\xampp\php\php.exe tests\mail-check.php
```

## License

Apache License 2.0. See [LICENSE](LICENSE).
