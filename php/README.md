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

## Validation status
The GitHub Actions workflow runs PHP 8.4 syntax checks and static schema/API contract checks. These checks are not a substitute for live MariaDB integration tests.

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
