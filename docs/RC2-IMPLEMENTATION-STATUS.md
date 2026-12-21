# MARSHIPPING CRM RC2 — Implementation Status

**Branch:** `rc2-foundation`  
**Environment:** local Firebase Emulator Suite (`demo-marshipping-crm`)  
**Production:** unchanged; no deployment performed.

## Implemented data contracts

### Projects and counters
- `projects/{code}`: `code`, `type`, `year`, `counterId`, `sequence`, `name`, `status`, `approvalStatus`, `description`, `startDate`, `dueDate`, `createdBy`, `createdAt`, `updatedAt`.
- `counters/{TYPE-YEAR}`: `type`, `year`, `counterId`, `lastNumber`, `projectCode`, `updatedAt`.
- Allowed project types: `OPS`, `BUY`, `SELL`, `BUNKER`, `OFFSHORE`, `MARITIME`.
- Codes are generated inside a Firestore transaction in the format `MTS-[TYPE]-[YEAR]-[SEQUENTIAL]`, with a minimum four-digit sequence. The counter, project and creation audit event commit together.
- Counter documents cannot be deleted; type/year identity is fixed and the next sequence must increment by exactly one.

### Project approval
- Initial state: `draft`.
- First decision: `manager_approved`, with `managerApprovedBy` and `managerApprovedAt`.
- Final decision: `approved`, with `adminApprovedBy` and `adminApprovedAt`.
- Manager and administrator must be distinct; the creator cannot perform the manager approval. Firestore rules enforce the transition and field allowlist.

### Commercial collections
The six UI modules are `clients`, `counterparties`, `products`, `opportunities`, `offers` and `complianceRecords`. Common fields are `name`, optional `description`, `status`, `createdBy`, `createdByName`, `createdAt` and `updatedAt`. Reads and writes are limited to active managers/administrators; members do not receive commercial navigation or collection subscriptions. Creator and creation timestamp are immutable. Unknown fields are rejected.

Additional module fields and allowed values:
- `products.product`: `AGO EN590 10 PPM`, `MGO/LSMGO` or `VLSFO 0.5%`.
- `opportunities.stage`: `lead`, `qualified`, `offer`, `negotiation`, `won` or `lost`.
- `complianceRecords.recordType`: `licence`, `certificate`, `insurance`, `permit`, `kyc` or `other`.
- `offers.approvalStatus`: new offers begin in `draft`; offer approval actions are not yet exposed in the UI.

## Security controls
- Registration creates an inactive `member`; self-promotion and self-activation are denied.
- Project numbering and approval transitions are validated by Firestore rules.
- Commercial record creation is schema-limited; creator and creation timestamp are immutable. Opportunity and offer updates now use explicit field allowlists; offer approval identities are distinct and bound to each transition.
- Audit records are append-only in Firestore rules and are written atomically with project creation, commercial creation, report submission and project approvals.
- Audit events are still initiated by the client application. They are not forensic-grade evidence and must not be represented as server-attested logs.
- Document records contain metadata only. Document metadata updates are disabled until a private file service is implemented. No private file upload/download service is enabled; cPanel storage remains gated pending authorization, privacy, backup and restore tests.

## Explicitly not included in this RC2 implementation
- Offer approval UI and two-stage offer decisions.
- Private document upload, download, versioning or malware scanning.
- Server-side audit attestation, email notifications, expiry scheduler or background jobs.
- Full legal/contact/financial field forms for client and counterparty master records; the current UI captures the basic contract only.
- Staging acceptance or production deployment.

These items remain release-gate work and are not implied by the passing local tests.
