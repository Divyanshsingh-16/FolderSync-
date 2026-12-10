# Tally Backup Methods — Supported vs. Requires Validation

This document records which Tally data-protection mechanisms FolderSync may use,
which are documented by Tally Solutions, and which still need per-version
validation before they can be offered to customers. It complements
[ADR-0004](adr/0004-backup-consistency-for-tally.md) and
[the Tally strategy](architecture/tally-strategy.md).

## Rules

1. FolderSync does **not** claim a Tally SDK, COM automation interface, or
   undocumented command-line capability. Only mechanisms published in TallyHelp
   are considered supported.
2. A live Tally data directory is **never** copied and labelled consistent.
   A run is either taken from a stable source (VSS image, Tally-closed folder,
   or a Tally-produced backup artifact) or it is labelled `plain_folder` with
   `activity_detected` recorded truthfully.
3. Snapshot provenance (`capture_method`, `consistency_note`, `tally_version`)
   is mandatory and is verified on restore.
4. `verified_native_export` is disabled until a specific version is recorded in
   `FS_TALLY_VERIFIED_VERSIONS` after validation.

## Officially documented mechanisms

| Product | Mechanism | Artifact | Status for FolderSync |
|---|---|---|---|
| TallyPrime 7.0+ | Manual Backup to local drive / TallyDrive | Tally backup file | Supported as an **input artifact**: scan the Tally-produced backup, then upload with provenance. |
| TallyPrime 7.0+ | Schedule Backup (Once/Daily/Weekly/Monthly; Full or Incremental; restorable versions) | Tally backup file | Supported as a source-side scheduler. FolderSync's own schedules remain server-side. |
| TallyPrime 6.2 and earlier | Manual Backup / Restore (Alt+Y → Backup / Restore) | `TBK*.***` file | Supported as an input artifact; version-specific naming must be observed, not assumed. |
| Tally.ERP 9 | Backup / Restore from Gateway of Tally → F3: Cmp Info | `TBK900_*.001` (pre-6.0: `TBK900.001`) | Supported as an input artifact. |
| Tally.ERP 9 | Folder-format backup / restore (copy the Data folder) | Folder tree | Supported **only when Tally is closed**. Otherwise it is a plain-folder copy. |
| Tally.ERP 9 / Tally.Server 9 | Auto Backup (per company), Server Monitor backup/restore | Tally backup file | Supported as a source-side mechanism. |
| TallyPrime / ERP 9 | TDL actions `Backup Company` and `Restore Company` | Tally backup file | Documented TDL actions; usable only by a customer-provided, reviewed TDL file. Not a FolderSync-invented API. |
| TallyVault | Password-protected company data | Encrypted company data | FolderSync never stores or bypasses TallyVault passwords. Restore to a TallyVault company requires customer action inside Tally. |

Official sources:

- <https://help.tallysolutions.com/tally-prime/data-management/backup-restore-data>
- <https://help.tallysolutions.com/local-backup/>
- <https://help.tallysolutions.com/setup-backup-restore/>
- <https://help.tallysolutions.com/restore-company-data/>
- <https://help.tallysolutions.com/docs/te9rel66/Data_Management/backup-restore-tally.htm>
- <https://help.tallysolutions.com/docs/te9rel63/Data_Management/DM_Data_Backup.htm>
- <https://help.tallysolutions.com/docs/te9rel66/Data_Migration/bkup_restore_folder_format.htm>
- <https://help.tallysolutions.com/what-are-company-related-actions-in-tdl>

## Requires additional validation (not enabled by default)

| Mechanism | Why validation is required | Gate |
|---|---|---|
| VSS image of a live Tally data directory | Tally may not register a VSS writer; output is crash-consistent, not application-consistent. | Always label `vss` with the crash-consistency note; never claim application consistency. |
| `strict_closed` file copy | Requires reliable detection that Tally is closed; process names differ by version. | API requires `tally_closed_attested`; desktop agent must verify and record detection evidence. |
| `verified_native_export` | Command, outputs, and version applicability must be recorded in an ADR before use. | `FS_TALLY_VERIFIED_VERSIONS` allow-list plus hash verification of the artifact. |
| Activity detection during capture | Size/mtime polling can miss writes between polls; Tally may hold open handles. | Record `activity_detected`; reject `plain_folder` when true; never label such a run consistent. |
| Post-restore Tally data validation | No FolderSync-owned verification procedure exists for arbitrary Tally versions. | Guided customer validation; restore is not declared healthy from file counts alone. |

## Restore safety contract

- Restores only run when `tally_closed_attested` is true for the original location.
- Alternate-location restores preserve original data (`original_preserved = true`).
- Original-location restores set `original_preserved = false` and require the
  customer to acknowledge the replace warning (`warn_acknowledged`).
- File content is SHA-256 verified per chunk and per whole file before a restore
  is marked completed.
- Download URLs are short-lived, single-use tokens bound to a restore and file.
