---
name: laravel-mariadb-filament-engineering
description: Implements maintainable Laravel, MariaDB, Blade, Tailwind, and Filament functionality for the approved company catalog scope.
---
# Laravel, MariaDB, and Filament Engineering

Follow Laravel conventions and use versions compatible with one another and the target Hostinger Premium environment.

## Architecture
- Use Laravel MVC and Eloquent relationships.
- Use Blade for server-rendered public pages.
- Use Filament for the admin CMS.
- Use MariaDB locally and in production.
- Use standalone MariaDB on Windows; do not use XAMPP.
- Keep controllers focused and validate requests appropriately.
- Add service classes only when they provide real value.

## Data and files
- Use migrations, foreign keys, indexes, unique slugs, and appropriate nullability.
- Store uploaded images through Laravel Storage; store paths/metadata in MariaDB.
- Protect product/category relationships and inquiry data.
- Do not use PostgreSQL-specific syntax or features.

## Scope
This is a company portfolio and product catalog, not e-commerce. Do not add carts, checkout, payments, customer accounts, order tracking, or inventory management without explicit approval.

## Quality
- Protect Filament routes and prohibit public admin registration.
- Validate and authorize all sensitive operations.
- Use eager loading where appropriate.
- Add tests for important business rules.
- Keep secrets in environment variables and out of Git.
