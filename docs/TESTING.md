# Phase 5 checks

Run these commands in PowerShell from the project root. The test suite uses
the bundled PDO SQLite extension for this process and an in-memory database.
The browser build writes generated files to `public/build`. The status and
platform checks only read the existing setup.

```powershell
$php = 'C:\tools\php84\php.exe'
& $php -d extension=pdo_sqlite vendor/bin/phpunit
& $php artisan route:list --path=admin
& $php artisan migrate:status
& $php C:\ProgramData\ComposerSetup\bin\composer.phar check-platform-reqs
npm.cmd run build
```

## Results on 19 December 2026

- Seven tests passed with 78 assertions. Coverage includes first-admin
  creation, password hashing, refusal to create another initial admin, guest
  redirects, blocked registration, denial for ordinary users, administrator
  sign-in, section access, logout and the public layout.
- Filament 5.12.7 and Livewire 4.4.13 were installed on Laravel 13.48.0.
  Composer validated the package configuration and platform requirements.
  The Vite build completed with separate public and admin stylesheets.
- The MariaDB application connection reported nine tables and four applied
  migrations. The existing administrator passed the panel access policy.
  The local site returned HTTP 200 for the homepage, health check and login.
  All four protected destinations redirected guests to login. Both registration
  URLs returned 404.
- A separate headless Chrome run used an isolated SQLite database with
  synthetic credentials. It exercised login, all three section links, the
  mobile menu, Escape, logout and the guest redirect after logout. The final
  run recorded no browser errors. The test did not use a real password.
- Checked 375px, 768px and 1440px layouts for the public page, sign-in and
  dashboard, plus the 320px public layout. No horizontal overflow appeared.
  The public skip link was the first keyboard focus target.
- An earlier simultaneous browser and PHPUnit run encountered a Windows
  access-denied error when replacing a compiled Blade view. PHPUnit now
  compiles under `storage/framework/testing/views`. The subsequent suite
  and complete browser run passed. Full screen-reader testing remains open.
