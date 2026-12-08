# Kindred — Online Charity Fundraising

A responsive PHP and MySQL application for charities to publish fundraising campaigns, donors to contribute and follow their impact, and administrators to manage users, charities, campaigns, and donations.

## Requirements

- XAMPP with PHP 8.0+ and MySQL/MariaDB (PHP PDO MySQL enabled).
- A modern browser. Campaign search uses JavaScript Fetch; the server-rendered campaign list and forms remain usable without it.

## Setup

1. Copy the project folder to `C:\xampp\htdocs\charity` (or configure an equivalent Apache document root).
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`, select the SQL tab, and import `schema.sql`, followed by `seed.sql`. Alternatively, run:

   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\charity\schema.sql"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\charity\seed.sql"
   ```

4. Open [http://localhost/charity/](http://localhost/charity/).
5. Sign in with the seeded administrator account:
   - Username: `admin`
   - Password: `ChangeMe123!`
6. Change the demo password after setup. A donor account is also seeded: `amina` / `ChangeMe123!`.

### Database credentials

Defaults are in `config/database.php` and match a standard local XAMPP installation:

| Setting | Default |
|---|---|
| Host | `127.0.0.1` |
| Database | `charity_fundraising` |
| Username | `root` |
| Password | (blank) |

Set `CHARITY_DB_HOST`, `CHARITY_DB_NAME`, `CHARITY_DB_USER`, and `CHARITY_DB_PASS` in the PHP/Apache environment to override these values. Use a least-privilege database account and a strong password outside local development. Do not expose production credentials in source control.

## Routes and capabilities

All page routes use `index.php?view=...`; mutations are POST-only and require the session CSRF token.

| Route | Purpose | Access |
|---|---|---|
| `index.php` or `index.php?view=dashboard` | Browse campaigns and see computed fundraising progress | Public |
| `index.php?view=register` | Create a donor account | Public |
| `index.php?view=login` | Sign in | Public |
| `index.php?view=donations` | See the signed-in donor's contributions | Signed-in donor |
| `index.php?view=users` | Create, list, edit, and delete accounts | Administrator |
| `index.php?view=charities` | Create, list, edit, and delete charities | Administrator |
| `index.php?view=campaigns` | Create, list, edit, and delete campaigns | Administrator |
| `index.php?view=donations` | Create, list, edit, and delete donations | Administrator |
| `index.php?view=form&entity=ENTITY&id=ID` | Edit a record; omit `id` to create | Administrator |
| `index.php?api=campaigns&q=TERM` | Search campaigns; JSON `{data, meta: {count}}` | Public, GET |

Administrators see an **Add campaign** shortcut on the homepage; donors can browse and contribute but cannot create or manage campaigns.

The campaign API returns HTTP 200 on success. Its fields include `campaign_id`, `title`, `charity_name`, `target_amount`, `raised_amount`, and `end_date`. The browser debounces input and cancels superseded requests. Search errors appear beside the campaign list.

## Data model

`users`, `charities`, `campaigns`, and `donations` each have an integer primary key. Campaigns reference charities, and donations reference campaigns. Foreign keys restrict deletion of records that still have dependent rows. Unique constraints protect usernames, email addresses, and charity registration numbers.

Campaign `raised_amount` is deliberately not stored as a second copy: the campaign query calculates it as the sum of donations. This avoids a redundant value that could drift out of sync and keeps the schema normalized. Donation names are stored as requested by the project brief; authenticated donors' contributions use the username from their server-side session.

## Project structure

- `index.php`: front controller, route selection, form handling, and page templates.
- `config/database.php`: PDO MySQL connection.
- `includes/bootstrap.php`: session setup and shared includes.
- `includes/functions.php`: output escaping, CSRF, flash messages, and access checks.
- `includes/validation.php`: authoritative server-side validation.
- `includes/models.php`: prepared queries and CRUD persistence.
- `assets/css/style.css`: responsive presentation.
- `assets/js/app.js`: debounced Fetch/JSON campaign search and safe DOM updates.
- `schema.sql`, `seed.sql`: database setup and demo data.

## Security and behavior

- PDO prepared statements are used for SQL values; dynamic table names come only from a fixed whitelist.
- Form values and database content are escaped with `htmlspecialchars`; asynchronous results are rendered with DOM `textContent` and form properties, not interpolated HTML.
- PHP validates inputs even when browser validation is bypassed. Passwords use `password_hash()` / `password_verify()`.
- State-changing forms require a per-session CSRF token and use POST. Successful actions use a 303 redirect and one-time session flash message.
- Login regenerates the session ID; cookies are HttpOnly and SameSite=Lax, and Secure is enabled when served over HTTPS.
- Only administrators can manage records. Donors can submit contributions, which are attributed to their session username rather than a submitted donor name.
- Foreign-key deletion failures show a friendly message; technical database details are written to the PHP error log, not displayed.


## Limitations

- The source schema does not associate donations with a user foreign key; donor history is matched to the authenticated username captured on creation.
