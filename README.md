# Beehive Laravel Audit Integration

Install `vnrlabs/platform-audit-laravel` in a Laravel 13 host on PHP 8.5. The package uses the shared Platform Contracts and Eloquent. The host supplies its own `AuditRecorder`. Installation adds no migrations, observers, or recorder bindings.

Run `composer validate --strict --no-check-lock` and `composer --working-dir=tests/ci test` from this package directory. The test command installs a clean Laravel host with development-only PHPUnit.

## Audit a selected operation

Bind the host's recorder to `AuditRecorder` and inject it into your domain service. Use the domain's package-aware `AuditEntryFactory` or inject one configured for that publisher. Supply trusted `AuditContext` when available. Missing attribution stays absent. Use entry metadata only for separately approved business values.

The [verified staff example](tests/Fixtures/StaffAuditExample.php) shows two ways to audit a promotion. Its policy maps `department_code` to `department`, excludes `internal_notes`, and masks `salary`. A promotion that changes designation and salary produces one plain designation change and one masked salary change. An unchanged department produces no change.

- **Explicit flow.** Take the before snapshot with `EntitySnapshot::capture()`, save and refresh the model, then take the after snapshot. Call `EntityAudit::prepare()` with the domain builder and the two snapshots. Submit the result with `EntityAudit::record($entry, $recorder)`. A no-op returns `null` and submission skips it.
- **Callback flow.** Call `EntityAudit::run()` with the policy, original model, mutation callback, and a callback that creates the domain builder. Return the successful refreshed model from the mutation callback. The builder records once through its configured recorder. Pass a null original model for creation and return null for a logical deletion, including soft deletion.
- **Explicit business event.** For an event with no field changes, record directly through the domain builder. Choose one recording flow for each logical operation.

Use the same policy instance for both snapshots. Capture originals before mutation and final values after successful persistence. For explicit create/delete use `EntitySnapshot::absent()` on the missing side. A stored null remains present. Decimal columns should use Eloquent's fixed-precision `decimal:N` cast. Date/time objects normalize to UTC, backed enums to their backing values, associative arrays by key, and lists retain their order. Supply an explicit safe closure under `normalizers` for custom casts. Only approved attributes are read. Snapshot values are operation-local and the exported audit data contains the filtered field changes.

Wrap the chosen flow in a caller-owned transaction if the audit and business write must commit together. Use a recorder on the same participating connection and let callback or recorder failures propagate. Select the proper row lock, isolation, or concurrency checks before capturing the original model. A remote recorder cannot participate in a local database rollback by default.

For retried commands, check or claim a domain idempotency key before running the selected flow, inside the caller's transaction. Correlation and operation IDs describe attribution. Distinct events may share them. The [transaction fixture](tests/TransactionTest.php) verifies a replay, required recorder failure, and two distinct events with the same IDs.

## Standalone CI

Run `composer --working-dir=tests/ci test` with PHP 8.5, Git and Composer. The test fixture fetches the pinned standalone dependencies into a temporary directory. Development aliases exist only in the clean consumer fixture. See [migration provenance](MIGRATION_PROVENANCE.md) for the original source revision.
