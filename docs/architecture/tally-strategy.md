# Tally Backup Strategy

Tally data is file-based business data, commonly stored under a Tally data directory. Copying a live directory is not a guaranteed consistent backup: Tally may be mid-write, and files may be locked or partially flushed.

## Principles

1. Never back up a live Tally directory by naive file copy.
2. Prefer documented Tally backup/export mechanisms where available.
3. Use a Windows Volume Shadow Copy (VSS) for a point-in-time file image when Tally is running.
4. Treat VSS output as crash-consistent unless proven application-consistent; communicate that honestly.
5. Validate restored data before declaring success.
6. Let the customer choose strict consistency (Tally closed) when required.

## Layered approach

### 1. VSS shadow copy (default for live Tally)

- Detect the Tally data path and Tally processes.
- Create a VSS shadow copy of the containing volume.
- Copy and chunk files from the shadow device, not the live directory.
- VSS gives a single point-in-time image, but Tally does not necessarily provide a VSS writer for application-consistent quiescing. The resulting state is at best crash-consistent.
- Release the shadow copy after the scan/copy completes; do not hold it for the upload.

### 2. Tally-native mechanisms (preferred when available)

- Use documented Tally backup/export functionality for the supported Tally version.
- Detect availability by version; fall back to VSS.
- Export output is treated as a Tally-managed artifact and backed up with provenance metadata (`method`, `tally_version`, `exported_at`).

### 3. Strict mode (Tally closed)

- Customer opts in to guaranteed consistency.
- UI detects running Tally and asks to close it before the run (or schedules outside business hours).
- Backup proceeds with a normal consistent file copy.

### 4. Restore and validation

- Stop Tally before restoring.
- Take a safety snapshot of the current data directory.
- Restore into a staging directory, verify every file hash against the manifest.
- Apply to the target only after staging verification.
- Validate the restored company data (Tally data verification/repair utilities where documented, or a guided check by the customer).
- On failure, roll back to the safety snapshot automatically.
- Record the validation outcome in the restore record.

## Detection details

- Tally process names and data directory locations are version-dependent; a `TallyLocator` abstraction keeps them configurable.
- Multi-company setups may have multiple data directories; each becomes a backup set.
- Locked files are expected: reading from the shadow copy avoids the lock problem.
- Exclusions (temp, lock, cache) are conservative and documented; when in doubt, include the file.

## Open questions for the beta

- Supported Tally versions (TallyPrime releases, ERP 9) and their data layouts.
- Which documented Tally export/backup mechanisms exist per version and whether they can be automated.
- The safest practical validation procedure after restore.
- Whether VSS crash consistency is acceptable in practice for Tally data or strict mode must be the default.

These are resolved with real customer data during the beta, not assumed in code.
