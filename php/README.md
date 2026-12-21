# PHP + MariaDB implementation foundation

This branch is the new PHP application track. It is not yet deployed.

## Runtime layout
Set the cPanel document root to the contents of `php/public/`. Keep `php/app`, `php/database`, and the live configuration outside the document root. Do not expose the repository root or the private document directory over HTTP.

## Private configuration
Use the template in `config.example.php` to create the server-only configuration at `/home/mtsangol/private/marshipping-crm/config.php`. Populate it locally in cPanel with the database credentials created for this application. Never commit credentials.

## Database
Import `database/schema.sql` only into a newly created, dedicated test database. Do not run it against any existing production database. The script is additive but is not a substitute for a reviewed migration/backup.

## Initial API routes
- `GET /health`
- `POST /api/auth/login`
- `POST /api/auth/logout` (CSRF header required)
- `GET /api/auth/me`
- `GET|POST /api/projects`
- `POST /api/projects/{id}/approval`
- `GET|POST /api/tasks`
- `POST /api/tasks/{id}/accept|start|submit|review`

Mutating authenticated requests require the `X-CSRF-Token` header returned by login/me. Authentication uses PHP password hashes; no password is provisioned by this code. The initial admin account must be provisioned through a controlled, one-time setup process before the system can be used.

## Known work still required before production
- Complete CRUD/API and UI for client/contact/counterparty/product/commercial modules.
- Admin user provisioning, account activation, invitation and password-reset workflow.
- Approval separation: prevent same person from requesting and approving; verify both approval stages against configured policy and audit each decision.
- Full authorization checks on task visibility and reports, rate limits and login throttling.
- Robust CSRF origin policy, CSP, session idle/absolute expiry and secure cookie configuration.
- File upload/download with MIME sniffing, quotas, antivirus strategy, access checks, immutable versions and backup/restore.
- Data migration importer/exporter, source ID mapping, dry-run, idempotency and reconciliation.
- Automated integration tests against disposable MariaDB, browser tests, backup/restore tests and security review.
- cPanel deployment and production cutover only after staging acceptance.
