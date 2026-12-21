# RC2 dependency remediation

Date: 2026-12-21
Branch: rc2-foundation

## Changes

- Kept Firebase CLI on 15.40.0 to retain compatibility with the installed Java 21 runtime. Firebase CLI 16.0.1 was evaluated but its emulator command stopped because it requires Java 25; the local JDK 25 installation was not completed.
- Added narrowly scoped npm overrides for vulnerable transitive development dependencies: `glob` 15.0.9, `minimatch` 11.0.20, `archiver` 8.0.0, `zip-stream` 7.0.5, `uuid` 11.1.1, `re2` 1.27.2, and `@google-cloud/pubsub`'s `@opentelemetry/core` 2.8.0.
- The OpenTelemetry override is scoped to `@google-cloud/pubsub`; it is not forced across Firebase's unrelated OpenTelemetry packages.
- No production dependencies were changed and no production service was contacted or deployed.

## Validation

- `npm audit`: 0 vulnerabilities (including development dependencies).
- `npm audit --omit=dev`: 0 vulnerabilities.
- `npm run test:all`: passed.
  - Static security checks: 18 passed.
  - Firestore rules tests: 10 passed.
  - Browser functional integration: 11 passed.
  - Total: 39 passed, 0 failed.

## Compatibility note

The installed Node.js runtime is 25.6.0. Firebase CLI 15.40.0 works with the installed Java 21 runtime but emits a forward-compatibility warning that future CLI 16 releases will require Java 25. The attempted Java 25 installation did not complete; the working Java 21 environment was retained. The CLI 15.40.0 dependency graph is currently clean under `npm audit`.
