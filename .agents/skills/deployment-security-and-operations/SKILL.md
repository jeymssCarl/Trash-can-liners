---
name: deployment-security-and-operations
description: Prepares and deploys the Laravel/MariaDB website to Hostinger Premium with secure configuration, backups, and operational handover.
---
# Deployment, Security, and Operations

The target is Hostinger Premium Web Hosting, not a VPS by default. Verify the exact plan’s PHP version, extensions, database support, document-root configuration, SSH/Composer/Artisan availability, storage behavior, resource limits, SSL, backups, and email options before deployment.

## Environment separation
- Local development uses local MariaDB.
- Production uses a separate Hostinger MariaDB database.
- Never copy local credentials into production.
- Never expose `.env` or application source files publicly.
- Set production debug mode off.
- Use HTTPS and secure session/cookie settings.

## Deployment safety
- Prepare a deployment checklist and rollback/backup plan.
- Back up database and uploaded images before risky changes.
- Never run destructive production commands without explicit approval.
- Do not deploy, purchase hosting, change DNS, or send client communications without approval.
- Verify migrations and production configuration before launch.

## Security
Use Laravel protections for CSRF, validation, output escaping, authentication, authorization, rate limiting, and safe file uploads. Do not hard-code secrets.

## Handover
Document deployment steps, domain/DNS ownership, hosting renewal responsibility, database backup/restore, admin usage, and the first-year hosting arrangement. Do not include passwords in documentation.
