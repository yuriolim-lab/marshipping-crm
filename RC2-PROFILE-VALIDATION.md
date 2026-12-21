# RC2 — Real Profile Validation

## Staging identity inventory
Read-only audit performed against `marshipping-crm-staging`.

- Firebase Authentication identities: 6.
- Two identities are clearly synthetic RC2 test accounts.
- Four identities correspond to corporate accounts.
- Firestore `users` documents: 3 active corporate profiles.
- Current Firestore role distribution: 1 administrator and 2 members.
- The corporate identity intended for operations management exists in Firebase Authentication but has no corresponding Firestore `users/{uid}` profile. Its email is not verified in the Auth export.
- No active Manager-role Firestore profile is currently present. The account's email/name is not treated as authority to assign a role.

## Browser sessions prepared
Four isolated Chrome profiles were opened against the RC2 staging preview. The user's original Chrome profile was not reused or modified.

| Purpose | CDP port | Local profile |
|---|---:|---|
| Administrator | 9235 | `admin` |
| Manager | 9236 | `manager` |
| Collaborator — accounts | 9237 | `collab-accounts` |
| Collaborator — supply chain | 9238 | `collab-supply` |

All four sessions were confirmed at the CRM login screen. No credentials were entered or captured.

## Remaining actions
1. Confirm which corporate Auth identity is to receive the Manager role.
2. Confirm that the existing unprofiled Auth identity should be provisioned with a Firestore profile in staging, and whether it should be activated as Manager.
3. Have the account owners sign in manually in their corresponding isolated Chrome sessions. Do not send passwords or one-time codes in chat.
4. Re-run role-specific positive and negative permission checks after authentication.

No real user profile, Auth identity, or role was modified during this audit.
