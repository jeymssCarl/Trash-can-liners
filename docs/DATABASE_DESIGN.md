# Catalog and inquiry database

Phase 6 added seven tables to the local `company_website` database on MariaDB
11.8.10, and Phase 11 added `site_settings` for singleton website contact
and branding information. The application connects through the restricted
`company_app` account on loopback. Laravel migrations define the schema.
The tables use InnoDB, `utf8mb4` and `utf8mb4_unicode_ci`.

## Entity relationships

Each child belongs to exactly one parent on each line. A parent can exist
without children. A completed quote submission needs at least one line, while
a general message has none. That distinction is enforced at submission time.

```mermaid
erDiagram
    categories ||--o{ products : groups
    products ||--o{ product_sizes : dimensions
    products ||--o{ product_images : illustrates
    products ||--o{ product_specifications : describes
    products ||--o{ inquiry_products : requested
    inquiries ||--o{ inquiry_products : includes
    inquiries ||--o{ inquiry_notes : contains
    users ||--o{ inquiry_notes : writes

    categories {
        bigint id PK
        varchar name UK
        varchar slug UK
        boolean is_active
        int sort_order
    }
    products {
        bigint id PK
        bigint category_id FK
        varchar name
        varchar slug UK
        varchar sku UK
        decimal price
        enum status
        boolean is_featured
        int sort_order
    }
    product_images {
        bigint id PK
        bigint product_id FK
        varchar image_path UK
        varchar alt_text
        boolean is_primary
        int sort_order
        tinyint primary_slot
    }
    product_sizes {
        bigint id PK
        bigint product_id FK
        decimal width
        decimal length
        enum unit
        int sort_order
    }
    product_specifications {
        bigint id PK
        bigint product_id FK
        varchar specification_name
        text specification_value
        int sort_order
    }
    inquiries {
        bigint id PK
        char inquiry_reference UK
        enum inquiry_type
        varchar customer_name
        varchar email
        varchar phone
        varchar company_name
        text message
        enum status
    }
    inquiry_products {
        bigint id PK
        bigint inquiry_id FK
        bigint product_id FK
        decimal requested_quantity
        varchar quantity_unit
        text additional_notes
    }
    inquiry_notes {
        bigint id PK
        bigint inquiry_id FK
        bigint user_id FK
        text note
    }
    users {
        bigint id PK
        boolean is_admin
    }
```

The diagram highlights relationships. The field guide below includes the
descriptions, defaults and optional fields omitted from the diagram.

## Field guide

Every new table has an auto-incrementing unsigned BIGINT `id` primary key
and Laravel's nullable `created_at` and `updated_at` timestamps. Timestamps
on quote lines distinguish the original request from later edits. They do
not provide a full audit trail. Foreign keys are required unsigned BIGINTs.
Where present, `sort_order` is an unsigned integer starting at zero.
Lower values appear first, with `id` as the tie-breaker. All other fields
are required unless marked optional or generated.

### Categories and products

| Table | Field | Storage and meaning |
| --- | --- | --- |
| categories | name | VARCHAR(150), unique display label |
| categories | slug | VARCHAR(180), unique URL segment |
| categories | description | Optional TEXT, explanatory copy |
| categories | is_active | Boolean, defaults to true |
| categories | sort_order | Category display order |
| products | category_id | FK to categories.id, one category per product |
| products | name | VARCHAR(200), catalog title |
| products | slug | VARCHAR(220), unique URL segment across the catalog |
| products | sku | Optional unique VARCHAR(80), client product code |
| products | price | Nullable DECIMAL(12,2) UNSIGNED, exact amount without a currency or unit assumption |
| products | short_description | Optional VARCHAR(500), listing summary |
| products | description | Optional TEXT, full description |
| products | status | ENUM `draft` or `published`, defaults to `draft` |
| products | is_featured | Boolean, defaults to false |
| products | sort_order | Product display order |

Categories are flat. Phase 7 added the unique index `categories_name_unique`
to prevent duplicate names during concurrent saves. The existing MariaDB
collation compares names without regard to case. The admin form trims names.
The model generates lowercase slugs on creation and appends a number when a
slug is taken. Renaming preserves the slug. The existing unique slug index
guards concurrent inserts. An inactive category keeps its products and is
excluded from the active selection scope and new listing validation.

Normalize empty product codes to NULL. MariaDB permits multiple
NULL codes and compares populated codes using the table's case-insensitive
collation. Public selection requires a published product in an active
category. Featuring a product does not override either condition.
Price is optional. NULL means unknown and zero is distinct. The form
accepts amounts from 0 through 9,999,999,999.99. No stock or checkout
fields were introduced.

### Sizes, images and specifications

| Table | Field | Storage and meaning |
| --- | --- | --- |
| product_sizes | product_id | FK to products.id (`ON DELETE CASCADE`) |
| product_sizes | width | DECIMAL(8,2) UNSIGNED, positive width (`CHECK width > 0`) |
| product_sizes | length | DECIMAL(8,2) UNSIGNED, positive length (`CHECK length > 0`) |
| product_sizes | unit | ENUM `in` or `cm`, defaults to `in` |
| product_sizes | sort_order | Display order for sizes within a product |
| product_images | product_id | FK to products.id |
| product_images | image_path | Unique VARCHAR(255), relative Storage path |
| product_images | alt_text | Optional VARCHAR(255), accessible image description |
| product_images | is_primary | Boolean, defaults to false (`true` = explicit Cover Image) |
| product_images | primary_slot | Generated virtual TINYINT, 1 when primary and NULL otherwise |
| product_images | sort_order | Gallery display order (`0` for cover, `1..N` for additional images) |
| product_specifications | product_id | FK to products.id |
| product_specifications | specification_name | VARCHAR(120), client-supplied label |
| product_specifications | specification_value | TEXT, client-supplied value including units where relevant |
| product_specifications | sort_order | Specification display order |

Phase 02-B introduced `product_sizes` (`2026_12_20_000011_create_product_sizes_table`)
without altering, renaming or removing `products.sku`. Existing SKU values
remain preserved on every edit, internal SKU uniqueness remains enforced
at the database and service layers, and the Products table search bar still
matches `products.sku`. `product_sizes` enforces `UNIQUE (product_id, width, length, unit)`
(`product_sizes_unique_dimensions`) and MariaDB CHECK
`product_sizes_positive_dimensions (width > 0 AND length > 0)`.

A product may have zero sizes, images or specifications. The unique pair
`(product_id, primary_slot)` allows many additional gallery images and at
most one explicit Cover Image (`is_primary = true`). Reordering additional
gallery images never modifies the explicit Cover Image; when no cover image
is set, `Product::displayImage()` falls back to the first gallery image for
listing thumbnails. Never assign the generated `primary_slot` column. The
unique pair `(product_id, specification_name)` prevents duplicate labels
within a product. Use a confirmed value for each label and omit missing
specifications.

### Inquiries and private correspondence

| Table | Field | Storage and meaning |
| --- | --- | --- |
| inquiries | inquiry_reference | Unique CHAR(26), ULID assigned on creation by Eloquent |
| inquiries | inquiry_type | ENUM `general` or `quote` |
| inquiries | customer_name | VARCHAR(150), sender's name |
| inquiries | email | VARCHAR(254), reply address |
| inquiries | phone | Optional VARCHAR(40), preserves prefixes and formatting |
| inquiries | company_name | Optional VARCHAR(200), sender's organization |
| inquiries | message | TEXT, sender's request |
| inquiries | status | ENUM `new`, `under_review`, `responded` or `closed`, defaults to `new` |
| inquiry_products | inquiry_id | FK to inquiries.id |
| inquiry_products | product_id | FK to products.id |
| inquiry_products | requested_quantity | Optional DECIMAL(12,3), positive when supplied |
| inquiry_products | quantity_unit | Optional VARCHAR(50), unit as supplied |
| inquiry_products | additional_notes | Optional TEXT, customer comments for this product |
| inquiry_notes | inquiry_id | FK to inquiries.id |
| inquiry_notes | user_id | FK to users.id, authenticated administrator author |
| inquiry_notes | note | TEXT, internal staff note |

There is no customer account or additional personal profile. An inquiry
reference identifies correspondence and grants no access. Product requests
are unique per `(inquiry_id, product_id)`. A NULL quantity means unknown.
MariaDB enforces `inquiry_quantity_positive`. Submission rules also enforce
the precision, range and permitted product list before storage.

### Website settings

| Table | Field | Storage and meaning |
| --- | --- | --- |
| site_settings | singleton_key | Unique TINYINT UNSIGNED defaulting to `1`; MariaDB CHECK `site_settings_singleton_only` enforces `singleton_key = 1` so at most one row can exist |
| site_settings | company_name | Optional VARCHAR(200), confirmed public business name |
| site_settings | currency_code | Optional VARCHAR(3) (`USD`, `PHP`, `CAD`, `EUR`, `GBP`, `AUD`), defaults to `NULL` until business currency is confirmed; formats display only without converting stored prices |
| site_settings | company_email | Optional VARCHAR(254), public contact email |
| site_settings | contact_number | Optional VARCHAR(40), public phone number |
| site_settings | business_address | Optional TEXT, multiline business address |
| site_settings | business_hours | Optional VARCHAR(255), operating hours summary |
| site_settings | short_description | Optional VARCHAR(500), short company summary |
| site_settings | logo_path | Optional unique VARCHAR(255), relative public disk path (`site/{uuid}.{ext}`), not mass-assignable |
| site_settings | logo_alt_text | Optional VARCHAR(255), accessible logo description |
| site_settings | facebook_url | Optional VARCHAR(500), public `http`/`https` link |
| site_settings | instagram_url | Optional VARCHAR(500), public `http`/`https` link |
| site_settings | linkedin_url | Optional VARCHAR(500), public `http`/`https` link |

`site_settings` stores only public company details — never SMTP passwords,
API keys or credentials. When empty (0 rows), `SiteSetting::current()`
returns a blank unsaved model until an administrator saves confirmed details.

## Foreign keys and indexes

The columns in each composite index are listed in query order. The primary
key, unique constraints above and the following secondary indexes cover
the intended lookups.

| Table | Secondary indexes | Delete behavior when the referenced parent is removed |
| --- | --- | --- |
| categories | (is_active, sort_order) | No parent |
| products | (category_id, status, sort_order), (status, is_featured, sort_order) | Restrict category deletion while it contains products |
| product_sizes | (product_id, sort_order) | Cascade from product |
| product_images | (product_id, sort_order) | Cascade from product |
| product_specifications | (product_id, sort_order) | Cascade from product |
| inquiries | (status, created_at), (inquiry_type, created_at) | No parent |
| inquiry_products | (product_id) | Cascade from inquiry, restrict product deletion while referenced |
| inquiry_notes | (inquiry_id, created_at), (user_id) | Cascade from inquiry, restrict author deletion while referenced |

Retire a referenced product by returning it to draft. A quote line refers to
the current product record. If exact historical naming becomes important,
agree on a snapshot requirement before introducing duplicate fields. Explicit
inquiry deletion removes the associated private data. Decide retention and
deletion permissions before adding management actions.

## Eloquent and authorization

- `Category::products()` and `Product::category()` link the catalog.
- `Product::images()`, `primaryImage()` and `specifications()` expose media and
  attributes. Both child models have `product()`.
- `Inquiry::inquiryProducts()` and `Product::inquiryProducts()` return line
  records. Each `InquiryProduct` has `inquiry()` and `product()`.
- `Inquiry::notes()` and `User::inquiryNotes()` return internal notes.
  Each `InquiryNote` has `inquiry()` and `user()`.
- PHP enums in `app/Enums` map the three database enums. Migration values
  are fixed so future enum changes need an explicit schema migration.

`InquiryPolicy` restricts internal access to administrators. All three
inquiry models serialize only their ID by default. Loaded private relations
are hidden on products and users. Future controllers and Filament resources
must authorize every read and write and explicitly select response fields.
Policies do not filter raw queries automatically. Never return notes,
customer data or author details from a public endpoint.

Create notes through `$inquiry->notes()->create(...)` in an authorized session.
The model gets the author from authentication, protects the original author
and parent during edits, and checks permissions on updates and deletes.
Use Eloquent for these writes. Bulk queries bypass model events.

## Validation and future workflows

`CatalogRules` provides validation for categories, products, image uploads
and per-product specifications. Pass persisted models for unique checks
on edits. `InquiryRules` separates submission, internal status and note rules.
Use validated fields only. Public submissions cannot supply an internal
status, note list or inquiry reference.

Save a quote and its distinct product lines in one transaction. Submission
validation requires at least one eligible product for quotes. General
messages omit the products field. Eloquent rejects lines on general
messages and prevents reclassifying an inquiry with lines as general.
These are application rules across tables. The database alone cannot
ensure that a newly created quote has finished receiving its lines.
Recheck eligibility inside the future submission transaction.

### Product editing, batch creation and image storage

`ProductPolicy` limits the resource to administrators and uses eager-loaded
`inquiry_products_exists` when available to prevent N+1 queries during
table selection and action rendering. `ProductEditor` locks existing
products, checks a locked column-scoped form revision (`REVISION_COLUMNS`
plus sizes, specifications and images) to reject stale edits, verifies the
category and writes product and child rows in a transaction.
`ProductEditor::saveBatch()` pre-validates every entry and upload in a
multi-product submission and creates all records atomically in a single
transaction, rolling back DB writes and discarding any newly written files
on error without touching pre-existing product files.
`ProductEditor::deleteMany()` re-verifies existence, authorization,
inquiry restrictions and per-record revision snapshots under `lockForUpdate()`
for all-or-nothing transactional bulk deletion.

`ProductPhotos` synchronizes explicit cover images (`cover_upload`,
`is_primary = true, sort_order = 0`) independently of additional gallery
images (`gallery` and `uploads`, `is_primary = false, sort_order = 1..N`),
preventing duplicate path references and preserving existing `is_primary`
records seamlessly. New files use `products/{product-id}/{uuid}.{ext}` on
the public disk and are validated for extension, MIME type, dimensions
(max 6,000 px per side), size (max 2 MiB) and GD decodability (JPEG, PNG,
WebP). Obsolete files are deleted only after database commit and only if
no remaining `product_images` row references the path.

### Phase 02-B additive migrations and rollback

Batch 7 added two reversible additive migrations (`16` total applied):
`2026_12_20_000010_add_currency_code_to_site_settings_table` and
`2026_12_20_000011_create_product_sizes_table`. Both leave existing
`products`, `products.sku`, `products.price`, `product_images`,
`categories`, `inquiries` and `site_settings` intact. To roll back only
Phase 02-B in an emergency (after backing up any saved `product_sizes`
rows), run `php artisan migrate:rollback --step=2` (never `migrate:fresh`
or `db:wipe`).

### Inquiry management and response workflow

Phase 9 added the Filament `InquiryResource` (`ListInquiries`, `ViewInquiry`,
and `NotesRelationManager`) and `InquiryManager` service directly on top of
the existing `inquiries`, `inquiry_products` and `inquiry_notes` tables. No
new migrations or columns were required: the schema intentionally omits
`subject`, `responded_at`, `deleted_at` and separate status-history tables.

- `InquiryPolicy` restricts viewing, updating, deleting and note operations
  to authenticated administrators (`is_admin = true`). `InquiryResource::canCreate()`
  returns `false` so administrators cannot invent customer inquiries in the
  panel, while `InquiryPolicy::create()` remains active for `InquiryNote`.
- `Inquiry` keeps `status` and `inquiry_reference` outside `#[Fillable]`, and
  all three inquiry models keep `#[Visible(['id'])]` so default array/JSON
  serialization never exposes customer PII or internal notes.
- `InquiryManager` locks target rows inside database transactions for status
  updates (`InquiryRules::status()`), response marking (status update plus
  optional `InquiryNote` in one transaction), internal note CRUD
  (`InquiryRules::note()`, rejecting any submitted `user_id`), and confirmed
  inquiry deletion.
- For retention, administrators set completed inquiries to `closed` rather
  than relying on soft deletes. Explicit confirmed deletion compares a
  snapshot revision captured when the confirmation modal opened (blocking
  deletion if a concurrent update or new note arrived), deletes associated
  notes through Eloquent authorization hooks, removes `inquiry_products`
  links, and deletes the `inquiries` row atomically while preserving catalog
  `products` and `users`.

### Dashboard statistics, website settings and account controls

- `DashboardStats` computes all 12 catalog and inquiry KPI counts using
  three grouped SQL aggregate queries (`products`, `categories`, `inquiries`)
  and loads at most five recent rows per activity feed with eager loading,
  avoiding full-table loads and N+1 queries. It authorizes `viewAny` on
  `Product`, `Category` and `Inquiry` before executing.
- `SiteSettingPolicy` restricts `site_settings` access to administrators
  (`is_admin = true`) and disables deletion. `SiteSettingsManager` locks the
  singleton row inside a transaction, enforces optimistic revision checks,
  validates fields via `SettingsRules::siteSettings()`, validates uploaded
  logos with GD/MIME/dimension/extension checks, stores them under
  `site/{uuid}.{ext}` on the `public` disk, and cleans up obsolete files
  after commit (rolling back new files on failure).
- `UserPolicy` and `AdminAccountManager` restrict administrator profile
  edits strictly to the authenticated administrator (`$user->is($target)`),
  require current-password verification for email changes, password
  rotations, creating secondary administrators, and deleting secondary
  administrators, keep `is_admin` non-fillable, and protect the original
  administrator, the active session user, the last remaining administrator,
  and any account referenced by `inquiry_notes` from deletion.

## Existing tables and verification

The nine original tables are `users`, `password_reset_tokens`, `sessions`,
`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` and `migrations`.
The author relationship references the original `users.id`. The existing
`is_admin` flag and Filament panel authorization are unchanged.

On 19 December 2026, migrations 000010 through 000016 ran as batch 3 on
the local database. All seven new tables were empty. The original records
and user schema were compared in memory before and after migration.
On 20 December 2026, batch 4 added only the category name index. The
administrator and all business records were unchanged.
On 20 December 2026, batch 5 added only the optional product price.
The local database then had 13 applied migrations, one category and no
products. All existing non-migration rows matched before and after.
Phase 9 required no additional migrations; the local database remained at
13 applied migrations with all existing records preserved and zero sample
inquiries inserted.
On 20 December 2026, Phase 11 applied batch 6 (`2026_12_20_000003_create_site_settings_table`)
creating the empty `site_settings` table. The local database then had 14
applied migrations, 1 administrator user, 1 category, and 0 rows across
`products`, `product_images`, `product_specifications`, `inquiries`,
`inquiry_products`, `inquiry_notes` and `site_settings`.
See [the testing notes](TESTING.md) for verification boundaries.
