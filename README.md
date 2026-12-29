# AAIB Inventory & Ticketing System

Group project built with Laravel 13 and MySQL. `main` holds the shared base: login, roles and permissions, core tables, layout, dashboard and placeholder pages.

## Set up

You need PHP 8.3 or newer, Composer, Node.js 22 or newer, Git, and MySQL 8.

1. Turn on the MySQL driver. Run `php --ini` to find `php.ini`, then remove the `;` from the start of `;extension=pdo_mysql`.
2. Get the project:

   ```sh
   git clone https://github.com/dmmarasinghe25-stack/AAIB_Project.git
   cd AAIB_Project
   git switch member-01-core        # use your own branch
   composer install
   npm install
   ```

3. Copy `.env.example` to `.env`, then run `php artisan key:generate`.
4. Create an empty MySQL database called `aaib_system`. Put your MySQL username and password in `.env`, and choose an `ADMIN_PASSWORD`.
5. Create the tables and the first admin:

   ```sh
   php artisan migrate --seed
   ```

6. Start the app in two terminals, then open http://127.0.0.1:8000:

   ```sh
   php artisan serve
   ```

   ```sh
   npm run dev
   ```

Log in with `ADMIN_EMAIL` and `ADMIN_PASSWORD` from your `.env`. If you left the password empty, the seeder printed a random one.

**No MySQL yet?** In `.env`, set `DB_CONNECTION=sqlite` and delete the `DB_DATABASE` line. Create an empty file `database/database.sqlite`, then continue from step 5.

## Who works where

| | Member 01: Core | Member 02: Inventory | Member 03: Ticketing |
| --- | --- | --- | --- |
| Branch | `member-01-core` | `member-02-inventory` | `member-03-ticketing` |
| Work | Users, offices, departments, approvals, audit logs, settings | Items, categories, stock, transfers, assets, QR codes, reports | Tickets, comments, attachments, maintenance, reports |
| Routes | `routes/modules/core.php` | `routes/modules/inventory.php` | `routes/modules/ticketing.php` |
| Menu | `config/menu/core.php` | `config/menu/inventory.php` | `config/menu/ticketing.php` |
| Permissions | `config/permissions/core.php` | `config/permissions/inventory.php` | `config/permissions/ticketing.php` |
| Controllers | `app/Http/Controllers/Core` | `app/Http/Controllers/Inventory` | `app/Http/Controllers/Ticketing` |
| Views | `resources/views/core` | `resources/views/inventory` | `resources/views/ticketing` |
| Tests | `tests/Feature/Core` | `tests/Feature/Inventory` | `tests/Feature/Ticketing` |

Put new models in `app/Models/Inventory` or `app/Models/Ticketing`. Create migrations with `php artisan make:migration`, and never edit a migration that is already on `main`.

Everything else is shared, including the layout, `routes/web.php`, `resources/css/app.css` and the models directly in `app/Models`. Tell the group before you change a shared file.

## Add a page

1. Add its permissions and default roles to your file in `config/permissions`, then run `php artisan db:seed`. Default roles apply only when a permission is first created.
2. Add the route to your routes file with `->middleware('can:your.permission')`.
3. Add the menu item to your menu file.
4. In a view, use `@can('items.manage') ... @endcan` to hide buttons.

To record a change in the audit log, call `AuditLog::record('item.updated', $item, $old, $new)`.

The ticketing and maintenance module is described in [docs/ticketing.md](docs/ticketing.md).

## Tests

```sh
php artisan test
```

Tests use a temporary in-memory SQLite database and never touch your own data.

## Every day

Start by getting the latest `main` into your branch:

```sh
git switch member-02-inventory      # your own branch
git pull
git fetch origin
git merge origin/main
composer install
npm install
php artisan migrate --seed
```

Save your work:

```sh
php artisan test
git status
git add .
git commit -m "Add item list"
git push
```

When a part is finished, open a pull request on GitHub from your branch to `main` and ask another member to check it. Never force push, and never commit `.env`, `vendor` or `node_modules`.
