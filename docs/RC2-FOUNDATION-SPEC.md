# MARSHIPPING CRM — RC2 Foundation Specification

**Status:** implementation baseline  
**Branch:** rc2-foundation  
**Base:** audit-remediation / RC1  
**Production:** unchanged; no deployment from this specification.

## 1. Architecture decisions

- Keep Firebase Authentication as the identity provider.
- Keep Cloud Firestore as the operational system of record.
- Keep Firebase Hosting as the application host while the Spark plan and project quotas remain suitable.
- Keep GitHub as source control and CI/test history; do not use GitHub Pages as the commercial SaaS host.
- Keep AG DATA HOST/cPanel for the existing corporate domain, website and email. Do not make the CRM core dependent on cPanel.
- Treat cPanel private file storage and external object storage as candidates only after security, backup, upload and access-control verification.
- Do not introduce a paid integration or service without explicit approval.

## 2. Environments and release controls

- Development and automated tests use Firebase Emulator Suite with project ID `demo-marshipping-crm`.
- Staging uses the existing Firebase staging project only after verifying its current rules, hosting target, Auth users and data.
- Production project `marshipping-crm` remains protected until the release gate is passed.
- Never commit Firebase service-account keys, private keys, passwords, session URLs, tokens or real user data.
- Use a dedicated RC2 branch and pull request. No direct commits to `main` for application changes.
- Deployment must target the explicitly selected Firebase project. A pre-deploy guard must reject emulator/demo IDs for production and reject production IDs for test commands.

## 3. Roles and authorization

Canonical roles:
- `admin`: organization-wide administration and final approvals.
- `manager`: operational management, project/task assignment and first-line review.
- `member`: access only to assigned work and explicitly shared records.

Authorization must be enforced in Firestore Security Rules or a trusted backend, not only by hiding interface controls. Registration creates an inactive `member`; no client may self-activate or self-promote. Sensitive actions must be least-privilege and auditable.

## 4. Core collections and data contracts

### users/{uid}
Fields: uid, name, email, role, active, createdAt, updatedAt, lastLoginAt (optional).
Only admins may change role or active status. A user may change only their own approved profile fields.

### projects/{projectId}
Fields: code, codeType, year, sequence, name, clientId (optional), description, status, ownerId, createdBy, createdAt, updatedAt, startDate, dueDate, confidentiality.
Project code format: `MTS-[TYPE]-[YEAR]-[SEQUENTIAL]`. Generate through a Firestore transaction using a counters document; never generate by client-side query/max.

### tasks/{taskId}
Fields: projectId, title, description, assigneeId, createdBy, status, priority, dueDate, acceptedAt, startedAt, submittedAt, completedAt, updatedAt, evidenceRefs (metadata only).
Members may update only explicitly permitted execution fields for their own assigned tasks.

### reports/{reportId}
Fields: taskId, projectId, userId, body, hours, submittedAt, reviewStatus, reviewedBy, reviewedAt, reviewComment.
A member may submit only for an assigned task. Manager/admin reviews; final completion follows the configured approval policy.

### auditLogs/{eventId}
Fields: eventType, actorUid, actorRole, targetType, targetId, projectId, before (sanitized), after (sanitized), createdAt, requestId.
Client-created logs are not forensic proof. Critical audit events should be written by a trusted backend. Until such a backend is available, keep the current client audit limitation explicit and do not label it tamper-proof.

### clients/{clientId}, counterparties/{counterpartyId}
Fields: legalName, tradingName, country, registrationNumber (optional), contacts, email, phone, address, status, createdAt, updatedAt.
Restrict visibility by role and record confidentiality.

### products/{productId}
Fields: code, name, category, specification, unit, active, createdAt, updatedAt.
Initial catalogue may include AGO EN590 10 PPM, MGO/LSMGO and VLSFO 0.5%, without hardcoded market prices.

### opportunities/{opportunityId}
Fields: reference, type (buy/sell/charter/service), productId, counterpartyIds, volume, unit, location, incoterm (optional), status, ownerId, nextActionAt, createdAt, updatedAt.
Commercial terms and commissions must be access-restricted.

### documents/{documentId}
Metadata only: title, category, projectId, counterpartyId, storageProvider, objectKey, version, mimeType, sizeBytes, checksum, confidentiality, validFrom, validUntil, status, uploadedBy, createdAt.
Do not store confidential file bytes in Firestore. Do not expose permanent public URLs. Use short-lived authenticated download authorization when storage is selected.

### approvals/{approvalId}
Fields: entityType, entityId, stage, requestedBy, assignedTo, status, decision, comment, createdAt, decidedAt.
Separate manager review from administrator final approval where policy requires dual control. Prevent self-approval.

### complianceRecords/{recordId}
Fields: entityType, entityId, category, issuer, referenceNumber, validFrom, validUntil, status, documentId, ownerId, createdAt, updatedAt.
Expiry notifications require a verified scheduler; until then show calculated in-app warnings on page load.

## 5. Project sequence allocation

Use `counters/projectCodes_{TYPE}_{YEAR}` with a Firestore transaction:
1. Read counter.
2. Increment atomically.
3. Format fixed-width sequence (minimum four digits).
4. Create project and reserve code in the same transaction.
5. Reject duplicate code with a unique index document if needed.

Client-side sequential generation is prohibited.

## 6. Document storage security gate

No storage provider is approved until all are demonstrated:
- Private by default; no anonymous/public bucket or directory listing.
- Server-side authorization tied to Firebase identity and CRM role/project access.
- Short-lived signed downloads or authenticated streaming.
- Upload type/size validation and malware scanning strategy appropriate to risk.
- Immutable object key/versioning or controlled replacement.
- Audit events for upload, download, replacement and deletion.
- Backup/restore test and documented retention.
- Data residency, terms and free-tier limits reviewed.
cPanel outside `public_html` is not sufficient proof of secure storage by itself. Cloud object storage is an option only after the above gate and free-tier cost monitoring.

## 7. Security and quality gates

- Firestore rules tests for every role and every collection.
- Negative tests: unauthenticated, inactive, member cross-project access, role escalation, self-approval, immutable audit, invalid fields and invalid state transitions.
- Static tests and functional browser tests.
- Dependency audit: zero known high/critical runtime vulnerabilities; development dependency exceptions documented and reviewed.
- Validate Node.js LTS and Firebase CLI/JDK compatibility before changing toolchain.
- Verify staging end-to-end with test accounts and synthetic data.
- Verify production Auth domains, email templates, rules, indexes, hosting target, quota and rollback before GO-LIVE.

## 8. Release and rollback

GO-LIVE requires:
1. Staging acceptance for login, account approval, roles, projects, tasks, reports, approvals and documents.
2. Security rules tests pass.
3. Backup/export and restore procedure demonstrated.
4. No unresolved high/critical runtime vulnerabilities.
5. Production config and authorised domains verified.
6. Release commit tagged and pull request reviewed.
7. Deploy only to the intended Firebase project.
8. Smoke tests after deploy.
9. Rollback procedure documented and tested.

A successful static build or HTTP 200 alone is not production acceptance.
