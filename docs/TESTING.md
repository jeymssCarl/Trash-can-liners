# Local verification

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

## Phase 02-D admin login redesign checks on 20 December 2026

The complete test suite passed with **108 tests and 2,450 assertions**
(`0` failures, `0` errors), Laravel Pint passed on all Phase 02-D PHP files,
and `npm.cmd run build` compiled cleanly.

- **Automated feature coverage (`AdminPanelTest`):** Verified `GET /admin/login`
  renders `admin-login-shell`, `Welcome back`, `Sign in to manage your
  business.`, `The right liner for every bin.`, `Back to website`, dynamic
  copyright year, local WebP + JPEG asset references and physical files, and
  omits unapproved auth links (`Register`, `Forgot password`, OAuth).
  Verified `AdminLogin::class` rejects empty fields, invalid email formats,
  wrong passwords, missing accounts (generic error without account
  enumeration), non-admin users, and rate-limits repeated failed attempts;
  verified valid admin sign-in with `Remember me` persists a remember token,
  redirects to `/admin`, renders all authenticated sections without leaking
  `admin-login-shell`, and logs out cleanly.
- **10-viewport & live auth QA (Headless Chrome against isolated SQLite):**
  Verified all 10 viewports (`1920×1080`, `1536×864`, `1440×900`,
  `1366×768`, `1280×720`, `1024×768`, `768×1024`, `430×932`, `390×844`,
  `375×667`) with `0` horizontal overflow, `0` vertical scroll needed,
  exact `0.0px` horizontal and vertical container centering, loaded WebP
  product showcase (`864×1152` desktop / `640×853` mobile banner), password
  visibility toggle, clickable `Remember me` label, keyboard tab order,
  generic invalid-credential error rendering without layout shift, real
  `Enter`-key sign-in redirecting to `/admin` Dashboard (regression-checked),
  logout returning to `/admin/login`, `Back to website` navigating to `/`,
  and `0` console errors, `0` uncaught exceptions, and `0` failed HTTP
  requests.

## Phase 02-C targeted UI/UX refinement checks on 20 December 2026

The complete test suite passed with **106 tests and 2,387 assertions**
(`0` failures, `0` errors), Laravel Pint passed across all Phase 02-C PHP
files, and `npm.cmd run build` succeeded cleanly.

- **Global modal centering measurements (Headless Chrome):** Measured 15
  modal scenarios across 7 viewports (`1920×1080`, `1440×900`, `1366×768`,
  `1280×720`, `1024×768`, `768×1024`, `390×844`), short-screen `1280×540`,
  expanded and collapsed sidebar states, top/middle/bottom scroll offsets,
  and 5 modal types (single product delete, bulk product delete, inquiry
  delete, add administrator, and remove unsaved category). Every scenario
  measured **`0.00px` horizontal** and **`0.00px`–`0.01px` vertical** center
  deviation (down from `-130.13px` before the fix), zero redundant
  confirmation prompts, safe initial `Cancel` focus on destructive modals,
  Escape dismissal, and properly positioned top-right toast notifications.
- **Interactive dashed Add Category card (Headless Chrome + PHPUnit):**
  Verified exact `0px` left/width/height alignment with `Category 1`
  (`1120×350px` at `1440×900`, `16px` radius), fixed `350px` height
  unaffected by validation errors (`376px` card height vs. `350px` slot),
  compact `188px` mobile height (`390×844`), `0` overflow across all 7
  viewports, hover state transitions, full-card clickability (icon, label,
  empty area), keyboard `Enter` and `Space` activation, preserved
  upper-right `Add category` shortcut, dirty middle-card removal modal,
  and clean multi-category batch submission with zero empty or duplicate
  records and zero console/HTTP errors.

## Phase 02-B product management enhancement checks on 20 December 2026

The complete test suite passed with **105 tests and 2,360 assertions**
(`0` failures, `0` errors), including the new 15-test
`ProductEnhancementTest` suite covering all 55 functional scenarios.
Laravel Pint passed on all Phase 02-B PHP files and `npm.cmd run build`
compiled all Filament and public assets cleanly. To run the Phase 02-B
product suites independently:

```powershell
& $php -d extension=pdo_sqlite vendor/bin/phpunit --filter "ProductEnhancementTest|ProductManagementTest"
```

- **Table selection & single/bulk deletion:** Verified checkbox selection,
  current-page-only `Select All`, exclusion of inquiry-linked products,
  indeterminate header state, disabled-at-zero and dynamic `(N)` toolbar
  `Delete selected` button beside `Filters`, selection clearing on search/
  filters/sorting/pagination, individual and bulk confirmation modals
  (cancel vs. confirm, safe initial Cancel focus, permanent-deletion
  warning), stale-selection and inquiry-link all-or-nothing rollback,
  post-commit unreferenced file cleanup, pagination reconciliation, and
  non-admin authorization denial.
- **Currency & pricing:** Verified unset default (`NULL`), `USD` (`$`) and
  `PHP` (`₱`) formatting across table/create/edit, decimal values, blank
  vs. `0.00` distinction, invalid price and invalid currency rejection, and
  zero conversion/mutation of existing prices when switching currency.
- **Available Sizes & SKU preservation:** Verified single and multi-size
  creation (`in` and `cm`), removing middle size entries, rejecting zero,
  negative, incomplete, invalid-unit and canonical duplicate entries
  (`12 × 12 in` vs. `12.00 × 12.0 in`), table `Sizes` badges and in-place
  `+N more` expansion, hidden visible SKU input, preserved existing
  `products.sku` values on edit, and retained internal SKU search.
- **Cover Image vs. Additional Images:** Verified separate 35%/65% upload
  panels, explicit cover (`is_primary = true`) vs. gallery (`is_primary =
  false`), gallery reordering preserving cover, `Set as cover` promotion,
  fallback thumbnail when no cover is set, upload validation, and legacy
  `product_images` compatibility.
- **Multiple product creation:** Verified removal of `Create & create
  another`, `[ Create / Create N products ] [ Cancel ]` left + `[ + Add
  another product ]` far-right alignment, 1/3/5 independent product batches
  with isolated images/sizes/specs, auto-collapsing filled cards, dirty
  removal and cancel confirmations, zero partial DB/image writes on batch
  validation failure or simulated mid-batch DB failure, duplicate-submit
  protection, Edit Product isolation, and public `/` compatibility.
- **Isolated offline MariaDB 11.8.10 verification:** Verified forward
  application of migrations `2026_12_20_000010` and `2026_12_20_000011`,
  `product_sizes_positive_dimensions` CHECK constraint,
  `product_sizes_unique_dimensions` UNIQUE index, `ON DELETE CASCADE`,
  preservation of existing `products.sku`/`products.price`/`product_images`,
  clean 2-step rollback (`migrate:rollback --step=2`), and clean re-apply.
- **Live Headless Chrome QA across 7 viewports:** Executed against an
  isolated SQLite database (`SESSION_DRIVER=database`, `CACHE_STORE=database`)
  and cleaned temporary QA files afterward. Verified **0 console errors**,
  **0 HTTP 4xx/5xx errors**, and **0 horizontal page overflow** across
  all **21 page × viewport combinations** (`1920×1080`, `1440×900`,
  `1366×768`, `1280×720`, `1024×768`, `768×1024`, `390×844` on
  `/admin/products`, `/admin/products/create`, and `/admin/products/{id}/edit`).
- **Real development database (`company_website`):** Applied batch 7
  (`16` total migrations). Preserved the existing product (`id=1`,
  `sku="wew"`, `price="5666.00"`), its image, category and administrator
  account unchanged; `site_settings` remained empty (`0` rows, business
  currency intentionally unset pending client confirmation) and
  `storage/app/public/` remained clean.

## Phases 10–12 dashboard, settings, accounts and final admin checks on 20 December 2026

The complete Admin Dashboard test suite passed with **84 tests and 1,784
assertions** (`0` failures, `0` errors). Laravel Pint passed across `app/`,
`tests/` and the new migration; Composer platform checks passed; and
`npm.cmd run build` built all public and Filament assets cleanly. To run
the Phase 10–12 suites independently in PowerShell from the project root:

```powershell
& $php -d extension=pdo_sqlite vendor/bin/phpunit --filter "DashboardStatsTest|SettingsAndAccountTest|AdminIntegrationTest"
```

- **Phase 10 (`DashboardStatsTest` — 5 tests):** Verifies empty-database
  handling (0 counts, 0% distributions, clean empty states), exact database
  counts across all product/category/inquiry metrics and distributions, live
  updates after record mutations, `created_at` vs. `updated_at` ordering and
  5-item caps on all four recent activity lists, constant-query aggregate
  efficiency (no N+1 queries), and guest/non-admin denial.
- **Phase 11 (`SettingsAndAccountTest` — 7 tests):** Verifies singleton
  `site_settings` creation/persistence/refresh, blank-to-null normalization,
  invalid email and non-HTTP(S) URL rejection, logo upload/replacement/
  removal/cleanup, disguised image rejection, stale revision protection,
  profile name updates, current-password requirement and case-insensitive
  uniqueness for email changes, strong password rules (16–72 bytes, mixed
  case, letters, numbers, confirmed, distinct from current password and
  secrets), secure hashing and login rotation, administrator account
  creation/protection (blocking removal of current admin, original admin,
  last admin, and note authors), and full guest/non-admin denial across
  HTTP routes, Livewire, policies and services.
- **Phase 12 (`AdminIntegrationTest` — 1 comprehensive cross-module test):**
  Exercises guest redirects across all 7 admin modules, sign-in, empty
  dashboard state, category CRUD + deactivation/reactivation, product CRUD +
  specs + multi-image primary swap + publication + search/filter, quote and
  general inquiry workflows + status/notes/Mark as Responded, populated
  dashboard counts/recent activity, website settings + logo, secondary admin
  creation/removal, profile + password rotation, clean chained deletion
  (quote → product + files → category), public `/` isolation, and rotated
  password sign-in.
- **Phase 12 Headless Chrome browser QA:** Ran against an isolated SQLite
  database (`SESSION_DRIVER=database`, `CACHE_STORE=database`) and isolated
  compiled views with zero writes to `company_website` or development
  storage. All **11 end-to-end steps** and all **24 responsive page/viewport
  checks** (`/admin`, `/admin/categories`, `/admin/products`,
  `/admin/inquiries`, `/admin/inquiries/1`, `/admin/settings`,
  `/admin/administrators`, `/admin/profile` at `375px`, `768px`, and
  `1440px`) passed with **zero console errors, zero uncaught exceptions,
  zero HTTP 4xx/5xx errors, and zero horizontal overflow**.
- **Isolated offline MariaDB 11.8.10 verification:** Verified the new
  `site_settings` table enforces both `UNIQUE(singleton_key)` and
  `CHECK (singleton_key = 1)`, rejecting duplicate rows and non-1 keys.
- **Real development database (`company_website`):** Only batch 6
  (`2026_12_20_000003_create_site_settings_table`) was applied (`14` total
  migrations). `site_settings` remained empty (`0` rows) and all existing
  administrator and category records were preserved unchanged.

## Phase 9 inquiry checks on 20 December 2026

The complete suite passed with **71 tests and 1,269 assertions** (adding 14
tests and 366 assertions for Inquiry & Quote Management). Pint passed on all
Phase 9 PHP files and `npm.cmd run build` succeeded. To run just the inquiry
management tests in PowerShell from the project root:

```powershell
& $php -d extension=pdo_sqlite vendor/bin/phpunit --filter InquiryManagementTest
```

- Tests cover empty states, new-inquiry navigation badge and subheading counts,
  blocked admin inquiry creation (`/admin/inquiries/create` returns 404),
  search by reference, customer name, email and company, filtering by inquiry
  type and status, sorting and 10-per-page pagination.
- Tests cover General Inquiry and Quote Request detail views, requested
  products, SKU display, decimal quantity formatting (`10.000` -> `10`,
  `2.500` -> `2.5`, null -> `Not specified`), units, per-product notes and
  graceful handling of inquiries without products.
- Tests cover updating statuses across all four `InquiryStatus` cases,
  rejecting invalid statuses in Livewire and `InquiryManager`, and marking
  inquiries as `Responded` (with and without an optional internal note) while
  updating `updated_at` and refreshing the live detail view.
- Tests cover creating, validating, editing and deleting private internal
  notes in strict chronological order (`created_at ASC, id ASC`), pre-filling
  edits despite `#[Visible(['id'])]`, preserving original authorship across
  administrators, and rejecting forged `user_id` values in both service calls
  and Livewire payloads.
- Tests cover XSS escaping, hidden serialization on inquiry/product/user
  models, public route isolation, guest redirects, non-admin 403/policy
  denials, confirmed transactional deletion preserving catalog products and
  administrator accounts, and aborting deletion if the inquiry or its notes
  change after the confirmation modal opens.
- Headless Chrome ran against an isolated temporary SQLite database and
  separate compiled-view directory (leaving the local MariaDB database
  untouched). All 7 workflow steps passed with zero console errors, zero
  uncaught exceptions and zero HTTP 4xx/5xx responses: guest redirect, login
  and dashboard verification, search/filters/pagination, quote detail review,
  status update, note CRUD, Mark as Responded with automatic note refresh,
  general inquiry review, delete cancel + confirmed deletion, logout and
  post-logout redirect. Viewports `1440x900`, `768x1024` and `375x812` on the
  list page and `1440x900` and `375x812` on the detail page all fit with zero
  horizontal overflow.
- Browser QA caught and verified fixes for three real UI issues: disabling
  default Filament 5 lazy-loading on `NotesRelationManager` so internal notes
  render immediately, refreshing `$this->record` in place and invalidating
  the cached `infolist` schema so status updates reflect immediately without
  reload, and moving the 26-character ULID reference to the detail subheading
  so the heading fits `375px` viewports cleanly.
- An isolated offline MariaDB 11.8.10 instance (separate temporary data
  directory with `--skip-networking`) verified `inquiries`, `inquiry_products`
  and `inquiry_notes` writes and constraints: strict ENUM rejection, unique
  `inquiry_reference`, positive `requested_quantity` CHECK constraint, unique
  `(inquiry_id, product_id)`, `RESTRICT` on deleting referenced products or
  note authors, and `CASCADE` deletion of child rows when deleting an inquiry
  while keeping catalog products and users intact.
- On the development `company_website` database, zero migrations were added
  and zero fictional inquiries were inserted. All pre-existing rows matched
  before and after Phase 9.

## Phase 8 product checks on 20 December 2026

The complete suite passed with **57 tests and 903 assertions**. Pint passed
on the Phase 8 PHP files. To repeat just the 16 product tests in PowerShell
from the project root, use the command below. It uses SQLite in memory and
Laravel fake storage disks. GD with WebP and Fileinfo must be enabled.

```powershell
& $php -d extension=pdo_sqlite vendor/bin/phpunit --filter ProductManagementTest
```

- Tests cover CRUD, stable slugs, SKU uniqueness, optional price, active
  categories, status changes, field limits, search, filters, sorting,
  pagination and category deletion protection. Specification edits and
  reordering preserve row identities, including a swap of two labels.
- Tests cover multiple files, JPEG, PNG, WebP, invalid types, oversize
  uploads, incorrect extensions, dimensions, cross-product references,
  primary selection, replacement and cleanup. A failed second upload rolls
  back the first. A failed replacement keeps the original photo. A transient
  deletion failure is retried. A stale form cannot overwrite a newer edit.
- Guests were redirected and non-admin users denied. A quote linked after
  a confirmation opened still prevented deletion. Confirmed deletion of an
  unreferenced product kept another product and its files intact.
- Headless Chrome used an isolated SQLite file and separate storage root.
  The run covered sign-in, the empty list, creation with two photos and
  a specification, SKU search, both filters, rename, reassignment, publication,
  changing and removing the primary photo, replacement, specification edit
  and removal, returning to draft, confirmed deletion, cleanup, navigation
  and logout. The run finished with zero browser errors. The list fit
  375, 768 and 1440 pixel viewports. Create and edit fit 375 and 1440 pixels.
- A separate offline MariaDB 11.8.10 data directory used the four catalog
  table definitions with networking disabled. Reopening confirmed the
  saved price, publication state, specification and switched primary photo.
  MariaDB rejected duplicate SKUs, a second primary photo and a negative
  price. Product deletion removed both child types and kept the category.
- On the development database, the only change was batch 5 adding nullable
  unsigned `products.price` and recording the migration. The existing admin
  and category were preserved. No product, specification, photo or inquiry
  fixtures were written to the development database or public disk.

For manual testing, use an isolated checkout with its own environment,
database and storage. Exercise the [product workflow](ADMIN_GUIDE.md)
with two distinguishable images. Verify the preview changes after moving,
removing and replacing the primary photo. Check both stored files and
database rows after deletion. The public storage link must target the
test disk. Never reuse the development disk for fixtures.

## Phase 7 category checks on 20 December 2026

The complete suite passed with **41 tests and 561 assertions**. To run the
10 category management tests independently, use the same isolated setup.

```powershell
& $php -d extension=pdo_sqlite vendor/bin/phpunit --filter CategoryManagementTest
```

- The Filament tests exercise admin access, validation, automatic slug
  collisions and length limits, edit and status changes, active category
  selection, counts, search, filtering, ordering and pagination. They also
  cover a product being linked while confirmation is open, preserving the
  product unchanged, and denying guest and ordinary user access.
- Headless Chrome used an isolated SQLite file, a temporary administrator
  and 12 starting categories. The run checked sign-in, dashboard navigation,
  both sort controls, page changes, search, both filter states, a duplicate
  name, a numbered slug, rename, deactivation, reactivation, confirmation,
  blocked deletion and logout. There were no browser errors. The list fit
  375, 768 and 1440 pixel viewports. Create and edit were checked at 375
  and 1440 pixels. On narrow screens the table scrolls within its container.
- The local MariaDB connection reported 12 applied migrations. Batch 4
  added only the unique name index. The administrator and all seven business
  tables matched their pre-migration records. Both categories and products
  remained empty. The existing product foreign key still restricts deletion.
- An offline MariaDB 11.8.10 check used a separate data directory with
  networking disabled and copies of the two table definitions. SQL writes
  persisted after reopening. The engine refused a case-only duplicate name,
  a duplicate slug and deletion of a linked category. The product and link
  remained intact. No test records went into `company_website`.

For a manual retest, use a separate test database and administrator.
Create two names that differ only by punctuation and check the numbered
slug. Rename one and check its slug stays the same. Toggle availability
and filter the list. Confirm an unused category can be deleted and that
one with a linked draft shows the explanation instead of a delete action.
Do not run test fixtures or database reset commands against the local site.

## Phase 6 database checks on 19 December 2026

The complete suite passed with **31 tests and 372 assertions** after the
local migration. Pint passed on the changed PHP files. The local health
endpoint returned HTTP 200.

The database tests extend `Tests\DatabaseTestCase`. Before running ordinary
migrations, it checks the testing environment, SQLite driver, in-memory
database, empty connection URL and enabled foreign keys. Each test uses
its own connection. No database reset or seeding command is needed.
Always include the process-local PDO SQLite option shown above and check
for skipped tests.

| Check | Environment and result |
| --- | --- |
| Catalog | SQLite tests passed for defaults, optional SKU, uniqueness, ordered galleries, one primary image, upload validation, specifications and deletion rules |
| Inquiries | SQLite tests passed for general and multi-product quotes, optional quantities, invalid values, references, duplicate lines and private notes |
| Access | Isolated Filament login, logout, guest redirects, non-admin denial and internal note authorization passed |
| Local MariaDB | Verified the restricted connection, four original and seven new migration records, 16 InnoDB tables, seven foreign keys, unique constraints, enum definitions, generated primary slot and positive-quantity check |
| Preservation | All pre-existing rows and the original users schema matched immediately after migration. The existing administrator passed the panel policy. No password was requested or printed. |

The MariaDB-specific quantity check was inspected through schema metadata.
Invalid inserts and deletion scenarios were exercised only in isolated
tests. No fictional products or inquiries were added to the local site.
See [database design and ERD](DATABASE_DESIGN.md) for the exact constraints.

## Phase 5 results on 19 December 2026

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
