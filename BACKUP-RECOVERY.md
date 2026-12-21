# MARSHIPPING CRM — Backup & Recovery (RC2)

## Scope and safety
- All backup exports are read-only against Firestore.
- Production project: `marshipping-crm`.
- Staging project: `marshipping-crm-staging`.
- No production documents, rules, indexes, users, or settings were modified.
- Backups are stored outside the repository under `%LOCALAPPDATA%\MARSHIPPING-CRM\backups\<projectId>\`.
- Backup payloads are encrypted with Windows DPAPI for the current Windows user. Keep the Windows profile available; these files are not portable to another Windows account/device by themselves.

## Automation currently configured
Windows Task Scheduler tasks:
- `MARSHIPPING CRM Staging Firestore Backup` — daily at 02:00 local time.
- `MARSHIPPING CRM Production Firestore Backup` — daily at 02:15 local time.

Both tasks run as the current Windows user with interactive logon. The computer must be powered on, the user must be signed in, and Google Cloud CLI authentication must still be valid. The script keeps 30 days of local encrypted backup files.

## Script
`scripts/firestore-backup.ps1`

Examples:
```powershell
# Create encrypted backup
.\scripts\firestore-backup.ps1 -Mode Backup -ProjectId marshipping-crm-staging
.\scripts\firestore-backup.ps1 -Mode Backup -ProjectId marshipping-crm

# Verify an encrypted backup
.\scripts\firestore-backup.ps1 -Mode Verify -ProjectId marshipping-crm-staging -BackupFile "<path>"

# Restore a backup into the local Firestore Emulator only
.\scripts\firestore-backup.ps1 -Mode RestoreEmulator -ProjectId marshipping-crm-staging -BackupFile "<path>"
```

The restore mode deliberately targets only the local Firestore Emulator; it cannot write to production or staging.

## Recovery drill performed
- Staging: encrypted backup created, decrypted and validated; 47 Firestore documents across 11 collections restored to the local Firestore Emulator; every restored document was read back successfully.
- Production: encrypted read-only backup created and validated; 1 document in 1 collection restored to the local Firestore Emulator; read-back passed.
- Production backup collection was `users` only. This is the observed production Firestore state at the time of export, not an assumption that production contains the same data as staging.

## Important limitations / remaining release gate
This is a no-cost local backup layer, not a complete managed disaster-recovery service:
- Firestore export is paginated and logical; it is not a transactionally consistent point-in-time snapshot.
- Firestore documents only are included. Firebase Authentication identities, Cloud Storage objects, Hosting configuration, and index definitions are not exported by this script.
- DPAPI encryption is bound to this Windows user profile. A separate protected key-recovery arrangement is needed before relying on these files after loss of the PC/profile.
- Live-cloud restore has not been executed. Restore drills were intentionally confined to the local Emulator.
- Firestore managed backups, PITR, clone, and managed export/import require the Blaze billing plan and can incur charges. Do not enable them without explicit billing approval.
- Production Firestore currently reports `freeTier=true`, PITR disabled, and delete protection disabled. Production settings were not changed.

For production release, choose and approve a portable off-device backup/recovery strategy (managed Firestore backups/PITR on Blaze, or an independently managed encrypted off-site backup with separately retained recovery key). Until then, the local encrypted schedule is an interim safeguard, not the sole production backup.
