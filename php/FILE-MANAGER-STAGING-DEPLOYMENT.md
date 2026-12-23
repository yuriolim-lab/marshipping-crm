# MARSHIPPING CRM — staging deployment via cPanel File Manager

## Isolation boundary
This package is for isolated staging only. Do not point production at it and do not overwrite Firebase or RC2.

Private application root: /home/mtsangol/private/marshipping-crm/staging

Expected layout: app/, bin/, database/, backups/, migration/, config.php and public/. Only public/ is the web document root.

Set the staging subdomain document root to /home/mtsangol/private/marshipping-crm/staging/public. The front controller loads PHP from the private staging root. Bootstrap reads staging/config.php unless MARSHIPPING_CRM_CONFIG is set.

## Before uploading
1. In cPanel > MySQL Databases, create a database ending in _staging, for example mtsangol_marshipping_crm_staging.
2. Create a dedicated database user and grant privileges only on this staging database. Do not reuse production database users.
3. In cPanel > Domains, create crm-staging.mts-angola.com with the document root above. If cPanel refuses a document root outside its allowed web area, stop and report the exact restriction; do not move private application code into a public folder.
4. Confirm AutoSSL/HTTPS for the staging hostname.

## File Manager deployment
1. Enable Show Hidden Files.
2. Create the private staging root and its app, bin, database, backups, migration, and public subfolders.
3. Upload this ZIP to a temporary private folder, extract it, and move php/app/* to private staging/app/; php/bin/* to private staging/bin/; php/database/schema.sql to private staging/database/; php/public/* to staging/public/; and php/migration/import-firestore.php to private staging/migration/.
4. Copy php/config.example.php to staging/config.php. Edit it in File Manager with the staging database name, dedicated staging user, and password. Never place this file under public/ and never send its contents in chat.
5. Set private directories to the most restrictive permissions supported (normally 0700) and private files to 0600 or 0640. Do not use 0777.

## Schema and connectivity validation
1. In phpMyAdmin, select only the database whose name ends _staging.
2. Import staging/database/schema.sql.
3. Open the HTTPS staging hostname. A healthy app should return the login interface; investigate errors rather than bypassing them.
4. Validate login/API health and confirm the app is connected to the staging database only.
5. Do not create the first administrator through a public permanent installer. create-admin.php is CLI-only; a controlled temporary bootstrap method must be designed and reviewed before provisioning an admin without terminal access.

## Migration boundary
import-firestore.php is CLI-only and requires explicit staging target, mode and confirmation environment variables. phpMyAdmin is for schema import, not for running this importer. Do not expose the importer through a public URL. Upload the Firebase export and reconciled package only to a private migration directory after staging validation. Prefer a one-time cPanel Cron Job execution if supported, with dry-run first and explicit review before apply.

## Stop conditions
Stop before moving files if cPanel rejects the private document root, before importing if the selected database name does not end _staging, and before real migration if database connection, identity reconciliation, dry-run, or backup checks fail.