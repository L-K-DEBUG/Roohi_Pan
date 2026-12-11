# Roohi Pan House

Laravel point-of-sale and stock-management application based on the original Roohi Pan PHP project.

## Requirements

- PHP 8.2 or newer with PDO SQLite enabled
- Composer
- Node.js and npm

## Local setup

No MySQL server or XAMPP is needed. The app uses a local SQLite database at
`database/database.sqlite`.

On Windows, install PHP and Node.js with winget, then install Composer from
[getcomposer.org](https://getcomposer.org/download/):

```powershell
winget install --id PHP.PHP.8.4 --source winget
winget install --id OpenJS.NodeJS.LTS --source winget
```

Make sure PHP's `pdo_sqlite` extension is enabled, then open a new terminal so
the updated PATH is loaded. If `php --ini` reports that no configuration file
is loaded, copy `php.ini-development` to `php.ini` next to `php.exe`. In that
file, point `extension_dir` to PHP's `ext` folder and enable
`pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `fileinfo`, `curl`, `zip`, and
`intl`. Verify the extensions with `php -m`. From this directory, run:

   ```powershell
   composer run setup
   php artisan serve
   ```

`composer run setup` installs the PHP and JavaScript dependencies, creates the
SQLite file if it does not exist, generates the app key, runs migrations and
seeders, and builds the frontend assets. Open the URL printed by
`php artisan serve` and register the first account. The first account is the
owner; later registrations are employees. Owners can manage inventory and
staff.

To provision an additional owner account, run `php artisan app:create-owner`
and enter its username and password at the prompts. The password is not stored
in source code or printed. Owner accounts have full management permissions and
are visible in Staff Management.

Migrations update the existing database schema; do not use `migrate:fresh` if
you need to keep existing data.

## Features

- Username sign-in and staff registration
- POS orders, receipts, menu-stock deductions, and order cancellation
- Unpaid-order credit book and payment settlement
- Sales reports for day, week, month, and year
- Owner-managed measured ingredient and individual drink inventory with recipe-based deductions, plus staff roles
