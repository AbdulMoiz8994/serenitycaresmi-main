# 2026-10-14 — Extensionless Drive ID files (profile photo miss)

> Written for: the next developer / Claude chat. **No secrets, no names, no PHI** (see README).

## 1. Goal and outcome
After Clients → Sync from Drive, many clients **and** caregivers had empty photo / thin demographics — same root cause as the first sample: Drive files with **no extension** (and often HEIC). Scanners only kept `allowed_extensions`, so IDs never entered the run. **Fix coded locally** (FileTypes + HEIC converter); not on production until PR merge + bulk re-sync.

## 2. What we did (with proof)
- Audited Patient Folder Desktop: **31 extensionless files** (~20 client charts + **10 under Caregiver/**). Almost all are ID/SS/Medicaid/INS photos; 1 is an MP3 (correctly skipped); 3 are Adobe HTML stubs on Desktop (not real bytes — use Google API).
- `DocumentMigrationFileTypes` — MIME + **magic bytes**, name fallback (id/ss/social/medicaid/ins/invoice/medical needs), reject HTML stubs when path present.
- Wired into Desktop + Google scanners + materializer cache names.
- `HeicJpegConverter` + hooks in `DocumentStorageService` (profile photo) and `DriveDocumentFieldExtractor` (OpenAI vision). Needs Imagick or `magick`/`heif-convert` on the server for HEIC→JPEG.
- Unit: FileTypes + HeicJpegConverter tests green.
- Live server check: **not verified by Claude** (no SSH).

## 3. Decisions made (and why)
- Prefer MIME when present; for Desktop/extensionless identity names fall back to `jpg` so ID cards are indexed without renaming Drive files. Claude recommendation.

## 4. What we decided NOT to do
- Not renaming/moving files in the client’s Drive.
- Not treating every extensionless file as allowed (only MIME match or identity-ish names).

## 5. Limitations and risks
- Production still skips these files until deploy.
- **HEIC:** most phone IDs are HEIC. Without Imagick/`magick`/`heif-convert` on the server, indexing succeeds but **avatar + GPT OCR stay empty**.
- **Desktop HTML stubs** (Adobe shell ~700KB): Desktop source cannot materialize real bytes — staff should sync with **Google API**.
- Field extract / OpenAI credits still required for scanned demographics; indexing alone does not fill charts.

## 6. Waiting on the client / other people
- Umair: run prod probe (§8), merge/deploy fix, restart `queue:work`, staff re-sync the affected client(s).
- Staff: confirm OpenAI credits if extract still empty after re-sync.

## 7. Branches, PRs, state of the world
| Item | State |
|---|---|
| Extensionless FileTypes fix | Local uncommitted (with other Drive-sync work) |
| Live re-sync of affected client | Pending deploy |

## 8. Next steps (in order)
1. Claude/Umair: PR + merge (FileTypes + HEIC converter).
2. **Umair — after deploy, confirm HEIC convert** (one paste):
   ```bash
   cd /home/beydswaw/valoracares.com && php -r "echo 'imagick='.(extension_loaded('imagick')?'Y':'N').PHP_EOL;" && which magick heif-convert 2>/dev/null; php artisan tinker --execute="echo App\Models\DocumentMigrationRun::query()->where('source_type','client_sync')->latest('id')->take(3)->get(['id','status','phase','people_total','people_matched','finished_at'])->toJson(JSON_PRETTY_PRINT);"
   ```
   If `imagick=N` and no `magick`/`heif-convert`, install **php-imagick** (or ImageMagick) before expecting HEIC avatars/OCR.
3. Staff: Clients (and caregivers if that sync is enabled) → multi-select affected people → Sync from Drive with **Google API**, fill empty. One bulk pass covers the ~30 extensionless IDs.
4. Spot-check a few HEIC clients (avatar + member ID) after extract finishes.

## 9. Mistakes and lessons
Drive Desktop routinely strips extensions; allowlists on `pathinfo` alone silently drop the most important ID photos.

## 10. Start prompt for the next chat
Read `docs/HANDOFF.md` and `docs/sessions/2026-10-14-extensionless-drive-id.md`. Extensionless Drive ID files were skipped by `allowed_extensions`; `DocumentMigrationFileTypes` is wired locally but needs PR/deploy and a re-sync. Probe production for the Barfield client photo/medicaid and latest `client_sync` runs if still empty after deploy.
