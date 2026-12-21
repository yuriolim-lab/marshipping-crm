# MARSHIPPING CRM — PHP + MariaDB migration

## Scope
Build a PHP application for the existing cPanel account, using MariaDB as the operational database. Keep the current Firebase application and its data intact until the replacement passes acceptance and the CEO authorizes cutover.

## Source baseline
- Repository: yuriolim-lab/marshipping-crm
- Source branch: rc2-foundation
- Migration branch: php-mariadb-migration
- Initial MariaDB schema: php/database/schema.sql

## Deployment layout (planned; not yet created on cPanel)
- Public document root: the contents of php/public/
- Private application code: outside the public document root where the cPanel layout permits.
- Private configuration: /home/mtsangol/private/marshipping-crm/config.php
- Private documents: outside public_html; access only through authenticated PHP download handlers.
- Database: a dedicated MariaDB database and least-privilege database user.

No server directories, databases, users, subdomains, cron jobs or files are created by this repository change.

## Functional migration sequence
1. PHP runtime and database connection foundation.
2. Authentication, session lifecycle, password reset and role-based authorization.
3. Users and team administration (admin, manager, member).
4. Clients, contacts, counterparties and product catalogue.
5. Projects, transactional MTS-[TYPE]-[YEAR]-[SEQUENTIAL] numbering and two-stage approvals.
6. Tasks, acceptance/execution workflow, reports and manager review.
7. Commercial opportunities and offers with restricted commercial terms.
8. Compliance records, expiry warnings and audit events.
9. Private document upload/download, versioning, checksums and access control.
10. CEO dashboard, KPIs, notifications and scheduled jobs.

## Data migration controls
- Export from Firebase staging only; never use production data as a test fixture.
- Preserve Firebase document IDs as source identifiers during mapping.
- Produce row counts, rejected-record reports and checksums for every export/import batch.
- Make imports idempotent and resumable; use transactions and explicit mapping tables.
- Reconcile counts and critical relationships before acceptance.
- Keep Firebase operational until the PHP/MariaDB replacement passes all role, workflow, security, backup and restore tests.

## Release gate
No cPanel deployment, DNS change, production import, Firebase shutdown, or public cutover is included in this phase. Each requires a separate explicit go-live authorization after staging acceptance.
