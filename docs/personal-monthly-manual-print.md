# LCALPSH6 manual printing

Personal Size A6 for this SKU is **95 x 171 mm**, not ISO A6. One pack
contains 30 physical sheets. The production PDF has 60 pages: decorative page 1,
29 pairs of left/right monthly pages, and decorative page 60. Keep the original
two-page PDF as the master. Trial page numbers are absent from production.

The last numbered four-sheet trial confirmed by the user used:

1. Even pages ascending: `2,4,6,8`.
2. Flip the entire stack left to right, as when opening a book. Preserve the
   top/bottom orientation and do not rearrange individual sheets. Reinsert
   **all** sheets with their unprinted side toward the rear tray's print side.
3. Odd pages ascending: `1,3,5,7`.

Production extends this to `2,4,...,60`, then `1,3,...,59`. The complete
30-sheet run has not yet been physically verified. Both stages use the
**EPSON WF-C5390 Custom Color** preset, rear/top **Paper Tray (261)**,
custom driver size **95 x 171 mm**, original scale and **simplex**. Do not
skip blank pages or enable automatic duplex. The intended final stack reads
1 through 60, with the decorative opening page on top.

## Application flow

The SKU profile applies to order items, bulk order printing, mapping PDF
printing. The generic stock action is blocked for this SKU because it assumes
20 sheets per pack. Starting a manual session creates a persistent
`personal_manual_sessions` row and queues only the even phase. Printer Job
shows the session, its number of sheets and the paper flip instructions.
The operator confirms that every sheet has exited and been reinserted before
the odd phase can be queued. Repeated continuation requests reuse the same
odd job. After the odd phase, the operator checks the output and finishes the
session; only then is the order item marked printed.

All Paperbell jobs targeting a WF-C5390 alias wait during the session. Other
printers continue normally. This reservation does not control print jobs
submitted by other Windows applications. Cancel a failed/queued session
through Printer Job after clearing its paper; do not retry an older phase
after continuing or closing the session. Refreshing the page preserves the
session. Phase failures remain available through the existing job controls.

The native print helper backs up and restores the user driver's settings and
validates custom dimensions, tray and simplex before submitting. The master
and production PDFs live under ignored runtime `storage/product-pdfs/`.
Register verified copies without sending any print job:

```powershell
C:\xampp\php\php.exe tools\register-personal-monthly.php --ready 'C:\path\ready.pdf' --master 'C:\path\master.pdf' --apply
```

Without `--apply`, the command previews the mapping. It checks the hashes of
both PDFs, backs up any existing mapping and refuses to replace a different
runtime PDF. The active Windows installation needs only its `wf5390` worker
restarted when worker code changes, after confirming no job is processing.
Only the `wf5390` (or legacy `all`) worker takes the device advisory lock.
Its owner connection is retained explicitly until release, including when a
database deadlock causes the main worker connection to be replaced. Idle
workers must not retain this lock; activity on other printer groups cannot
block a Personal session.

Validation: `php tests/PersonalManualPrintTest.php` exercises phase order,
reservation, refresh state, continuation idempotency, completion, cancellation
the real PrintService duplicate protection and lock release after a database
reconnect while a statement retains the old connection, using connection-local
temporary tables. The native helper supports `-Paper Personal -ValidateOnly`
for a driver check that submits no print job.

## Partial replacement after a misprint

At the final inspection in Printer Job, **Cetak pengganti** accepts physical
sheet numbers 1–30 and a required reason. Wait for both original phase jobs
to finish in the printer queue first. For sheets 1–8, load eight new sheets:
the app prints `2,4,6,8,10,12,14,16`, pauses for the normal stack flip, then
prints `1,3,5,7,9,11,13,15`. Endpapers remain in the sequence. Keep the good
output separate and assemble the complete pack before confirming completion.
Each replacement applies to one pack, even when the original run had multiple
copies. Repeat for another damaged pack if necessary.

The existing session and printer reservation stay active throughout repair.
The original phase IDs, damaged sheet range, reason, operator and time are
retained in `personal_manual_replacements`; Printer Job shows the latest 20
records. Repeat requests for the same inspection reuse the recorded repair.
Further damaged sheets can be replaced again at the next inspection.

On **Sudah dicetak**, Personal items use the same **Pengaturan cetak item**
section below the item as A5. Enter PDF page numbers under **Halaman dari** and
**Sampai**, then press the main **Cetak ulang** button. Pages 1–16 replace eight
sheets. Ranges are expanded to complete front/back pairs (pages 2–3 become
pages 1–4); the confirmation shows the actual page range and sheet count.
This starts a separate two-phase replacement session linked to the order line,
preserving the original printed flags and completion time. There is no separate
replacement form for this order flow; the inspection repair form remains in
Printer Job for an active manual session.
The server also honors explicit partial `page_from`/`page_to` ranges sent by
older browser tabs before normalizing the fixed Personal profile. Pages 1–16
therefore create an eight-sheet replacement even without the newer browser
request format. Ambiguous full-pack reprints without explicit replacement
settings are rejected with a reload instruction; they never silently queue
30 sheets. Partial requests for an unprinted item are rejected as well.
Partial replacements cannot start a previously unprinted order as a full pack.
No inventory quantities are added for replacement sheets. Cancellation retains
the damage record; the history describes the session status as well.

## LWEKA6PSH6 weekly layout

LWEKA6PSH6 uses the same 95 x 171 mm, 30-sheet manual workflow. Its uploaded
filename says Monthly, but its artwork is a weekly spread (Notes/Mon/Tue/Wed
on the left, Thu/Fri/Sat/Sun on the right). Keep this design separate from
LCALPSH6. The production PDF has decorative pages 1 and 60 and 29 weekly spreads.
The revised source has a zero-origin MediaBox, matching the monthly master.
Preserve the artwork without scaling, cropping or changing the design.

Build and register without submitting print jobs:

```powershell
storage/runtime/python-full/python.exe tools/build_personal_weekly_pdf.py 'C:\path\master.pdf' 'C:\path\ready.pdf'
C:\xampp\php\php.exe tools\register-personal-monthly.php --sku LWEKA6PSH6 --ready 'C:\path\ready.pdf' --master 'C:\path\master.pdf' --apply
```

Both registration profiles validate the inspected master and production hashes.
The weekly layout has been digitally checked; a physical full-pack trial is
still needed to confirm printer alignment and stack order for this design.

## Revised masters (2026-12-25)

The user replaced both designs with stronger lines. `A6 Personal Size - Undated
Monthly (2).pdf` is the monthly master for LCALPSH6; `(3).pdf` is the weekly
master for LWEKA6PSH6, despite its filename. Both contain two pages measuring
269.25 x 484.5 points. The builder above now accepts either revised master;
use the matching SKU when registering. Each production pack repeats the supplied
spread 29 times. Its formerly blank pages 1 and 60 now use the endpapers below.
Previous runtime masters and production PDFs are preserved in `storage/sku-repairs/` before
replacement. No print job is submitted by this update.

## Decorative endpapers (2026-12-27)

Both Personal SKUs now use the user-supplied gray ornament on production pages
1 and 60. The exact uploaded PNG is stored at
`tools/artwork/personal-endpaper.png`; the builder checks its hash and embeds it
across the existing page size. The opening page preserves the uploaded layout,
with about 14.6 mm of clear space on its left edge. Page 60 mirrors that layout
horizontally so the same clear binding margin is on its right edge. There are
no printed hole guides, text or additional decoration.

The 58 interior pages, original two-page masters, 60-page count, 30-sheet pack,
and manual print sequence are unchanged. The builder produces deterministic
PDFs matching the updated registration hashes. Preserve the previous ready PDFs
under `storage/sku-repairs/` before updating the active files. Do not replace a
PDF during an active Personal print session or while its print jobs are pending.
No worker restart is needed for a PDF-only runtime update. Hole placement still
needs a physical check against the actual punch.
