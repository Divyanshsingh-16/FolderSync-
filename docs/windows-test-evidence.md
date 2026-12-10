# Windows Test Evidence Template

**Purpose:** record actual results for `docs/windows-runtime-validation.md`.
**Status rule:** every test remains `NOT RUN` until it is executed on a real Windows
10/11 machine. Do not copy results from macOS builds, CI, or simulated runs.

## Environment record

| Field | Value |
|---|---|
| Tester | |
| Date / time | |
| Windows edition / build | |
| Machine / VM name | |
| Service account | |
| Standard test user | |
| API base URL used | |
| Worker version / commit | |
| WPF version / commit | |
| Installer version / hash | |

## Evidence conventions

- Attach raw command output, not paraphrases.
- Include screenshot filenames relative to `docs/evidence/windows/`.
- Include relevant `worker-*.log` excerpts with timestamps.
- Include Event Viewer entries (source, ID, timestamp).
- A failed test must record an error code or log excerpt; "did not work" is insufficient.
- Every reproduced defect gets an ID `P2-Dnn` and an automated test reference.

## Test results

### P2-01 — Publish WPF application — NOT RUN

```text
Command:
Exit code:
Artifact path:
SHA-256:
Screenshot:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-02 — Publish Worker Service — NOT RUN

```text
Command:
Exit code:
Artifact path:
SHA-256:
Screenshot:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-03 — Install / uninstall service — NOT RUN

```text
Install command:
sc qc output:
Start-Service output:
Uninstall command:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-04 — Service auto-start after reboot — NOT RUN

```text
Reboot timestamp:
Get-Service output:
Event Viewer ID 7036 entry:
Screenshot:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-05 — Worker continues after WPF closes — NOT RUN

```text
Job UUID:
WPF closed timestamp:
Worker log excerpt:
API job status:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-06 — Named pipe communication and ACL — NOT RUN

```text
Exact pipe name:
pipelist output:
accesschk -l output:
Effective-access check (intended user):
Effective-access check (unintended user):
IPC ping results (admin / standard / denied user):
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-07 — DPAPI credential protection — NOT RUN

```text
Stored value (redacted preview only):
Plaintext present? yes/no
Reboot timestamp:
Worker API call after reboot:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-08 — Folder monitoring and periodic reconciliation — NOT RUN

```text
Configured folder:
Watcher event log excerpt:
Reconciliation interval used:
Service-stopped change timestamp:
Reconcile job UUID:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-09 — Large file upload — NOT RUN

```text
File size:
Job UUID:
Chunk count:
Final SHA-256:
Duration:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-10 — Network interruption during upload — NOT RUN

```text
Disconnect timestamp:
Reconnect timestamp:
Retry log excerpts:
Local uploads rows:
Duplicate upload check:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-11 — Reboot recovery — NOT RUN

```text
Reboot timestamp:
Job UUID before reboot:
Recovery log excerpt:
Final job status:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-12 — Tally backup and restore verification — NOT RUN

```text
Tally product and version:
Company / financial year:
Baseline trial balance totals:
Baseline sample ledger balance:
Baseline voucher count:
Baseline screenshots:
Snapshot UUID:
Restored directory:
Restored trial balance totals:
Restored sample ledger balance:
Restored voucher count:
Tally verification utility output:
Original folder hash comparison:
Restore record verification_result / original_preserved:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-13 — Self-contained installer — NOT RUN

```text
Selected technology and rationale:
Installer path:
SHA-256:
Silent install command:
Signature verification:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-14 — Install / upgrade / uninstall — NOT RUN

```text
v1 installer:
v2 installer:
Config preserved after upgrade:
Service state after upgrade:
Uninstall service state:
Customer data retained:
Result: NOT RUN
Defect ID:
Automated test:
```

### P2-15 — Service-account filesystem permissions — NOT RUN

```text
Service identity:
icacls output (ProgramData\FolderSync):
icacls output (worker.db):
icacls output (appsettings.json):
icacls output (backup folder):
Negative test job UUID:
Negative test error code / log:
Positive retest result:
Result: NOT RUN
Defect ID:
Automated test:
```

## Defect log

| ID | Test | Description | Evidence | Automated test | Fixed commit |
|---|---|---|---|---|---|
| P2-D01 | | | | | |

## Evidence index

| File | Test | Captured by | Date |
|---|---|---|---|
| | | | |

## Sign-off

All tests remain `NOT RUN` until executed on Windows.

| Role | Name | Date | Result |
|---|---|---|---|
| Tester | | | NOT RUN |
| Reviewer | | | NOT RUN |
| Release manager | | | NOT RUN |

**Overall Windows runtime status:** NOT VALIDATED.
