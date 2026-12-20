# Local Laravel development

Open the project root in VS Code and use its PowerShell terminal. The workspace
selects standalone PHP for new terminals. The commands below also specify the
executable so they work when the system default points to XAMPP.

## Start the application

Make sure the standalone MariaDB service is running on `127.0.0.1:3306`.
These commands check the runtime and start a loopback-only server. Leave the
terminal open and use Ctrl+C to stop it.

```powershell
$php = 'C:\tools\php84\php.exe'
$composer = 'C:\ProgramData\ComposerSetup\bin\composer.phar'
& $php --version
& $php $composer --version
& $php artisan --version
& $php artisan serve --host=127.0.0.1 --port=8000
```

Open [the local application](http://127.0.0.1:8000) or the
[admin panel](http://127.0.0.1:8000/admin). The homepage uses the database
session driver, so loading it can create a session row.

## Local settings

This checkout is on a OneDrive desktop. Its private `.env` lives under
`%LOCALAPPDATA%\DirtCheapTrashCanLiners\<checkout-id>\`. The checkout ID is
derived from the absolute project path. On Windows, `bootstrap/app.php` uses
that directory when its file exists and there is no root `.env`. Other
installations retain Laravel's standard root configuration.

To locate the active file without printing any of its contents, run this
from the project root after installing Composer dependencies.

```powershell
& $php -r "require 'vendor/autoload.php'; echo (require 'bootstrap/app.php')->environmentFilePath(), PHP_EOL;"
```

Moving or renaming the checkout changes its ID. Check the active path before
running migrations. Restart the server after changing the private file because
Artisan watches the project root for changes. Keep the database password in
your password manager and use the application account. Never put real keys or passwords in
`.env.example`. Avoid `composer run setup` here because it creates a root
`.env` and runs migrations. Avoid caching configuration in the synced folder
because the generated PHP file contains resolved credentials.

## Dependencies and checks

Run these commands from the same PowerShell session when restoring a checkout.
They install locked dependencies into `vendor` and `node_modules` and rebuild
the browser assets in `public/build`. Keep both lockfiles in version control.

```powershell
& $php $composer install
npm.cmd ci --ignore-scripts
npm.cmd run build
```

For live frontend updates, run `npm.cmd run dev` in a separate terminal.
The Blade project uses Tailwind's Vite plugin. No separate CSS build is needed.

After the local settings are in place, these commands check dependencies,
read migration status and run the tests. The last command enables the bundled
PDO SQLite driver for this process only. Database tests use SQLite in memory
and a separate directory for compiled views. Without this driver, the admin
tests are skipped. MariaDB remains the application database.

```powershell
& $php $composer check-platform-reqs
& $php artisan migrate:status
& $php -d extension=pdo_sqlite vendor/bin/phpunit
```

Only run `& $php artisan migrate` after verifying the intended database and
reviewing pending migrations. It changes the schema. Do not use a reset or a
fresh migration to inspect an existing database.

## Product image storage

Laravel stores approved catalog photos in `storage/app/public/products` and
optional website logos in `storage/app/public/site`.
Keep this disk writable, outside Git and separate from private uploads.
The local checkout already has a Windows directory junction at
`public/storage`. For a new checkout, inspect the destination in the
project-root PowerShell terminal. Create the link only when absent.
This command creates a public link to the entire public disk. Never put
credentials, private documents or customer uploads there.

```powershell
Get-Item -LiteralPath public\storage -Force -ErrorAction SilentlyContinue
if (-not (Test-Path -LiteralPath public\storage)) {
    & $php artisan storage:link
}
```

The configured application URL must match the browser origin for previews.
This installation uses `http://127.0.0.1:8000`. Standalone PHP has GD
with WebP, Fileinfo, a 2 MiB upload limit and an 8 MiB POST limit. The
form uploads one file at a time. Ensure PHP can write temporary uploads
and Laravel storage. Verify equivalent settings, non-executable image
storage and public link support before any future hosting setup.

Back up the product directory alongside the database. Restore matching
versions together. If a process stops mid-save or the log reports
`Product photo cleanup needs attention`, compare the files with
`product_images.image_path` after active uploads finish. Check backups
before removing any confirmed leftover file. Restore missing referenced
files or replace them in the editor. Do not delete the storage link target.

## Email configuration status

Local development uses `MAIL_MAILER=log` with placeholder loopback settings
(`127.0.0.1:2525`, `MAIL_FROM_ADDRESS=hello@example.com`) and no SMTP
credentials. Outgoing customer emails are not sent automatically. Marking an
inquiry as **Responded** in the admin panel updates internal workflow status
and timestamps only.

Before enabling live email notifications or outbound replies in a future
phase or production deployment:

1. Obtain confirmed SMTP or mailbox credentials from the approved mail
   provider (for example, the client's Hostinger mailbox) and confirm the
   official sender (`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`) and recipient
   addresses with the client.
2. Store credentials strictly in the private external `.env` (locally) or
   production `.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`,
   `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`) — never in Git or docs.
3. Verify DNS records (SPF, DKIM and DMARC) for the sender domain and test
   delivery using an authorized test address before launch. Never send test
   emails to real customers during development.
4. Keep inquiry persistence independent of email delivery so that temporary
   SMTP errors are logged safely without losing submitted inquiries.

## Phase 4 verification, 19 December 2026

- PHP 8.4.29, Composer 2.10.2 and Laravel 13.48.0 passed the platform checks.
- MariaDB 11.8.10 accepted the application login over loopback. Three starter
  migrations created nine InnoDB tables with `utf8mb4_unicode_ci`. None were pending.
- Node.js 24.14.1 and npm 11.11.0 built the assets with Vite 8.4.4,
  laravel-vite-plugin 3.2.1 and Tailwind CSS 4.3.5.
- The homepage, health endpoint and both compiled entry points returned
  HTTP 200. Both starter tests passed.
