# MARSHIPPING CRM — PHP + MariaDB migration track

This branch contains the cPanel-native PHP/MariaDB implementation track. It is **not deployed** and is not yet approved for production.

## Runtime layout
Set the eventual staging document root to the contents of `php/public/`. Keep `php/app`, `php/database`, `php/bin`, and the live configuration outside the document root. Private documents must also remain outside the public web root.

## Private configuration
Copy `php/config.example.php` to `/home/mtsangol/private/marshipping-crm/config.php` and populate it locally with dedicated staging database credentials. Never commit credentials.

## Database
Import `php/database/schema.sql` only into a newly created, isolated staging database. The schema includes users, clients, counterparties, products, projects, tasks, opportunities, offers, approvals, notifications, documents, compliance records, audit logs and login throttling. Do not run it against any existing production database.

## First administrator
The one-time CLI bootstrap at `php/bin/create-admin.php` creates the first administrator only when the users table is empty. It reads its values from environment variables and requires a minimum 14-character initial password. The initial administrator is forced to change that password on first login. Clear the environment variables immediately after the command.

## Authentication and authorization
- PHP sessions with HttpOnly and SameSite cookies.
- CSRF token required for authenticated state-changing API requests.
- Password hashes use `password_hash` / `password_verify`.
- Login throttling is enforced using `security_login_attempts`.
- New accounts and the initial administrator must change their temporary password before accessing CRM modules.
- Role names currently implemented: `admin`, `manager`, `member`.

## API foundation
- Authentication: login, logout, session identity, mandatory password change.
- Projects and tasks: creation, assignment, task lifecycle and project approval endpoints.
- Master data: users, clients and products.
- Commercial: opportunities, offers, two-stage offer approvals and in-app notifications.

## Backups and restore
- Run `php php/bin/backup.php` from CLI with `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` set in the shell environment.
- Backups are gzip-compressed, SHA-256 checked, and written to `/home/mtsangol/private/marshipping-crm/backups` by default. The directory is set to mode 0700 and files to 0600.
- Restore is CLI-only and refuses to run unless `CRM_RESTORE_TARGET=staging`, `CRM_RESTORE_CONFIRM=RESTORE_STAGING_ONLY`, and the database name ends in `_staging` or `_test`. It verifies the adjacent manifest checksum.
- Restore replaces tables in the selected staging/test database. Never point it at production. Keep a separate off-server copy; encryption at rest and off-site retention must be configured before backups contain live confidential data.

## Firebase export and migration
1. On a trusted local machine, install the Firebase Admin SDK with `npm install firebase-admin`.
2. Obtain a Firebase service-account JSON through the approved Firebase IAM process. Store it locally only; never commit or upload it to GitHub or this repository.
3. Set `FIREBASE_PROJECT_ID` and `GOOGLE_APPLICATION_CREDENTIALS` locally, then run `node php/migration/firebase-export.mjs /secure/path/firebase-export`.
4. The exporter writes NDJSON for Firestore `users`, `projects`, `tasks`, `reports`, and `auditLogs`, plus a Firebase Authentication identity inventory. Passwords are not exported.
5. Transfer the export directory securely to the isolated staging host. Create and migrate the schema in a new database whose name ends in `_staging`; never use production.
6. Run the importer first with `CRM_MIGRATION_TARGET=staging CRM_MIGRATION_MODE=dry-run CRM_MIGRATION_CONFIRM=DRY_RUN_STAGING`. It validates references and collection counts, then rolls back its transaction.
7. Review `mariadb-import-result.json`, especially Authentication UID reconciliation. Then, only on the staging database, run with `CRM_MIGRATION_MODE=apply CRM_MIGRATION_CONFIRM=APPLY_STAGING_IMPORT`. Re-running is designed to be idempotent.
8. Imported Firebase users are deliberately inactive and have no password hash. An administrator must issue a new temporary password for each account; the user must change it on first login. Existing Firebase passwords are not copied.
9. Existing projects are marked approved during import to preserve their legacy operational continuity. This is a migration policy and must be reviewed before cutover.
10. Reconcile source/export/import counts, sample project/task/report links, and user identities before considering staging accepted. Firebase remains the rollback source until a separately approved cutover.

## Validation status
GitHub Actions runs PHP 8.4 lint, static schema/API contract checks, MariaDB 10.11 integration tests for contacts, counterparties, projects, tasks, reports and commercial approvals, a compressed backup/restore drill on a disposable database, and a Firestore fixture dry-run/apply/idempotency test. A passing CI run does not replace browser-based role testing or validation against a real Firebase export.

## Mandatory staging gates before deployment
1. Run the schema against a disposable MariaDB 10.11 database and verify every foreign key/index.
2. Exercise login, forced password change, CSRF rejection, role restrictions and login throttling.
3. Test concurrent project code generation and two-stage approvals with distinct approvers.
4. Exercise opportunity/offer CRUD, approval transitions and notification ownership.
5. Test task visibility, state transitions and report review.
6. Perform backup and restore drills; validate private file storage and access controls.
7. Export Firebase data, perform an idempotent dry-run import, reconcile counts and sample records, and document rollback.
8. Only after staging acceptance, prepare a controlled cPanel deployment. Do not remove or modify Firebase production data before verified cutover.

## Current limitations
The interface is an initial operational console, not the finished product. Remaining work includes approval controls in the UI, full user status management, contact/counterparty CRUD, editable records, richer commercial pipeline and offer terms, audit/CEO dashboards, documents, backup automation, live MariaDB integration tests, and migration reconciliation.

CI validation re-opened against the current staging migration head.
