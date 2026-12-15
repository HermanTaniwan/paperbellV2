# Looseleaf Mix

Mix combines the existing note types of one looseleaf design, paper size and
hole option. Each available type contributes five physical sheets printed
long-edge duplex. The order is Dot, Grid, Line, Blank, omitting types the
product does not offer. Four types produce 40 PDF pages / 20 sheets; two
types produce 20 PDF pages / 10 sheets.

The local mappings are ordinary `data_mappings` rows with `group_name=L`,
`variant_2=MIX`, `copies=1` and their own SKU, such as `LKUCAMIXA5` or
`LKUCAMIXA5H6`. They appear in Data Mapping, manual orders and mapping print
selection. An order quantity of two prints two copies of the complete PDF,
through one queue job for that order item. Separate Mix order items remain
separate jobs.

## Register or rebuild

```powershell
C:\xampp\php\php.exe tools/register-looseleaf-mix.php
C:\xampp\php\php.exe tools/register-looseleaf-mix.php --sku=LKUCAMIXA5 --apply
C:\xampp\php\php.exe tools/register-looseleaf-mix.php --apply
```

Without `--apply`, the command reports the planned groups and exceptions.
Applying builds the PDFs and registers the valid mappings. It never submits
print jobs, changes existing source mappings, alters inventory quantities or
creates marketplace listings. Before database writes, it saves a backup of
the affected mappings and SKU aliases. PDF files, backups and the last report
are runtime files in `storage/bundles/looseleaf-mix`, excluded from Git.
Run the command again after adding or changing source mappings to refresh
the complete mapping catalog. Repeated runs update the same Mix SKUs.

Only group L note types DOT/GRI/LIN/BLA are included. Planner durations and
single-type products are excluded. Unknown SKU formats, duplicate note
types, missing files, invalid page ranges, and conflicting printer settings
are reported for correction. The current SKU conventions include A5, A5H6,
A5H20 and B5; hole options remain distinct. Every component must already map
exactly one front/back pair. Mix uses five copies of that pair regardless of
the ordinary variant's pack size.

A legacy filename containing whitespace immediately before `.pdf` is accepted
only when exactly one matching file exists in the source directory. This
does not rename files or alter the original source mappings.

## Cache and source changes

Explicit PDF-open, order preview and print actions validate Mix sources and
reuse the generated PDF when its source hashes and page ranges match. A
changed source creates a new PDF with a different fingerprint in its name.
Old files are preserved for already queued jobs; do not delete them while
jobs or retryable jobs still reference them. Ordinary order listing does not
generate PDFs or read source files on the Drive mount.

The PDF builder opens each source file once per bundle, even when multiple
note types use different ranges of the same file. A file lock prevents
concurrent requests from generating the same SKU simultaneously, and the
completed PDF is moved into place only after its page count is validated.

## Marketplace and stock

Use the registered Mix SKU when creating the corresponding marketplace
variant. Empty or shared marketplace SKUs need an explicit variant identity
alias, following the existing Shopee mapping convention; do not assign a
shared product parent SKU to Mix. Marketplace prices, stock, weights and
listing changes are separate from local registration and require the final
commercial settings. Mix stock represents complete ready-made packs; it
does not deduct stock from the individual note-type SKUs.

## Validation

```powershell
C:\xampp\php\php.exe tests/LooseleafMixServiceTest.php
storage/runtime/python-full/python.exe tests/build_bundle_pdf_test.py
C:\xampp\php\php.exe -d zend.assertions=1 -d assert.exception=1 tests/PrintServiceFileCacheTest.php
C:\xampp\php\php.exe tests/BrotherProductPrintTest.php
```

The Mix integration test uses an in-memory SQLite database and a generated
fixture PDF. It verifies one job for a two-pack order, duplicate-click
handling, PDF reuse, regeneration after a source change, preservation of an
already queued PDF and rejection of missing sources. It never sends a job
to a physical printer.
