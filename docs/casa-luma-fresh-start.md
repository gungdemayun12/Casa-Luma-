# Casa Luma operational fresh start

Executed 7 December 2026 against the configured MySQL database `hadir`. No migrations, login code changes, or git resets were performed.

## Backup and verification

Private backup directory (outside the web root and repository):

`C:/Users/ASUS/AppData/Local/Temp/opencode/casa-luma-backup-20261207-085422`

- `hadir.sql`: 7,951,875 bytes; full schema/data, triggers, routines and events, using `mysqldump --single-transaction --quick --hex-blob`.
- SHA-256: `605ae813956bf6e9cd3e2b450a54d5513b7ecd2f6b9f86b0e2c9616d3041c618`.
- Successfully restored into a separate temporary verification database and compared every table's exact row count before resetting. Verification database subsequently removed.
- `manifest.json` records counts, checksum and verification.
- `storage-app/` preserves all five existing storage/app files; hashes compared successfully. Originals were not deleted.
- `after-reset-verification.json` contains the read-only post-reset report, including all 30 employee names.
- `new-employee-credentials.csv` contains unique random employee passwords. Keep private; do not commit or serve this directory. Move the backup to durable private storage before OS temporary-file cleanup.

## Result

- One company: Casa Luma, Asia/Makassar.
- One location: Casa Luma Office. Existing main-office coordinates, 100 m radius, and GPS+QR mode preserved **pending real-site confirmation**. Old sample address and Wi-Fi names removed rather than asserted as real.
- One shift: 09:00–17:00, zero automatic break deduction, 480 working minutes. Both payroll settings remain eight hours/day. No 08:00–16:00 shift.
- Thirty active employees, codes CL-001 through CL-030, six each in Operasional, Keuangan, Sumber Daya Manusia, Teknologi and Penjualan. Existing department/position definitions retained; all employee-position department links validated.
- Thirty employee users plus one unlinked existing super administrator. Existing administrator password hash, MFA fields and roles preserved; no employee record counts the administrator. Sessions cleared, so sign in again with existing credentials.
- All attendance, corrections, adjustments, requests, payroll runs/items, salaries, locks, schedules, notifications, devices and old audit records cleared. Existing leave-type definitions retained. Sample holidays removed.
- No schedules published: working days and real geofence need owner confirmation. No fake attendance, salaries, phone numbers or bank details created. Employee emails use reserved `.test` addresses and need replacement before email delivery.

## Subsequent authorized account update (7 December 2026)

The initial-reset credential statements above are historical and superseded by this targeted update. **No second reset was performed.**

- All 31 accounts now use unique full-name slugs at reserved `example.com` (including `super.admin@example.com`). No `.test` user/employee emails remain. These are placeholders, not deliverable personal inboxes.
- All passwords were rotated to a name + `CasaLuma` base with a unique cryptographically generated eight-digit suffix. All 31 hashes were verified with `Hash::check`. Replace these temporary passwords and emails before real use.
- Exactly 30 employees remain: CL-013 is `hr_admin` (HR department), CL-001 is `manager` (Operations), CL-007 is `auditor` (Finance), and the other 27 have only `employee`. Existing unlinked administrator has only `super_admin`. Roles were assigned with `syncRoles`; permission definitions/direct permissions were not broadened.
- CL-002 through CL-006 report to CL-001. The manager has no manager, so this five-person direct-report scope is acyclic. No unrelated organization changes were made.
- MFA settings were preserved. Existing super administrator still requires configured MFA; HR requires MFA enrollment under the application's existing policy. No MFA bypass was added.
- Affected database sessions, remember tokens, session hashes and old password-reset tokens were invalidated. Histories, schedules, permission definitions and all other operational tables were verified unchanged (framework permission-cache updates excepted).

Fresh pre-update backup and private credential directory:

`C:/Users/ASUS/AppData/Local/Temp/opencode/casa-luma-backup-20261207-090532`

The 89,621-byte `hadir.sql` was restored into a separate verification database and every table count compared before changes. SHA-256: `1d450dc1d77f23b80fe7a4f5b171d1402fdc8d7059bc29b5ce9adb9b39072837`.

`temporary-account-credentials.csv` contains all 31 current credentials and roles; `account-update-verification.json` contains the non-secret outcome. Do not publish or commit the CSV; move it and the backup into durable private storage. The guarded one-time script is outside the repository at `C:/Users/ASUS/AppData/Local/Temp/opencode/casa-update-accounts.php`; its exclusive-create credential output prevents accidental reuse. It requires explicit confirmation and the matching checksum-verified backup and performs changes transactionally. Do not rerun without new authorization and a new backup. No operational test suite was run.

## Implementation and reuse

`database/seeders/CasaLumaFreshStartSeeder.php` is explicitly destructive and is deliberately not called by the default DatabaseSeeder. It uses a database transaction, preserves super administrators, requires a matching checksum-verified backup manifest, and requires `CASA_LUMA_CONFIRM_RESET=DELETE_OLD_OPERATIONAL_DATA` plus `CASA_LUMA_VERIFIED_BACKUP` pointing to a newly verified backup directory. Never rerun against live data without new authorization and a fresh complete verified backup. The original DemoDataSeeder remains a demo-only fixture; do not run it against this operational database.

PHP syntax validation passed. Read-only database verification confirmed the counts and 480-minute target. No test suite was run against the operational database.

Before attendance rollout: confirm office address/coordinates/radius, configure actual employee contact details and role/manager assignments, publish the approved working-day schedule, distribute credentials privately, and enter verified salary/holiday data when required.
