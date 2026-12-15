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
C:\xampp\php\php.exe tools/register-looseleaf-mix.php --code=FL2 --apply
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

Flower Part 2 also includes legacy source rows whose group is empty and
whose SKU omits the initial `L`. These are normalized only while grouping,
without editing their original IDs or source mapping fields.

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

## Publish Mix to existing marketplace listings

`tools/publish-looseleaf-mix.php` appends Mix options to existing Shopee and
TikTok listings from an inspected catalog snapshot. The supported product
codes are FL1, FL2, GIR, KU2, KUC, MAT and RAB. Christmas is explicitly
excluded. The snapshot contains only product/catalog data, never OAuth
credentials. Requests always use credentials from the local OAuth vault.

```powershell
# Inspect the concrete payloads without sending marketplace writes.
C:\xampp\php\php.exe tools/publish-looseleaf-mix.php --snapshot=<catalog.json> --stock=<quantity>
# Start with one product and provider, then repeat for the remaining listings.
C:\xampp\php\php.exe tools/publish-looseleaf-mix.php --snapshot=<catalog.json> --stock=<quantity> --provider=shopee --code=GIR --apply
```

Publication requires an explicit initial stock quantity. New Mix prices use
the existing ordinary variant price for the same design and paper/hole
option on that marketplace, and conflicting source prices block the plan.
TikTok Flower Part 1 has no legacy A5 six-hole choices; its new A5 six-hole
Mix reuses the existing A5 paper, weight and price.

Apply rereads the selected listing before planning, saves its full previous
catalog and exact request payload under a unique runtime audit directory,
and preserves all existing model/SKU IDs. Shopee appends three size options
and then adds their models. TikTok sends all current SKU IDs plus the new
SKUs, omitting prices and inventory from existing SKUs so purchases cannot
be undone by a stale inventory value. Existing design image URIs are reused.
New Shopee model identities are explicitly linked to the local Mix mapping;
shared parent SKUs are never assigned to Mix.

The tool verifies the returned SKU set and preservation of existing IDs.
For TikTok edits under audit, it retrieves the latest review version with
`return_under_review_version=true`, both before planning a retry and when
verifying the new SKU set. `verified_under_review` confirms the submitted
version, while the active product may still show its previous approved
version. This prevents an already submitted Mix from being added again.
Accepted edits that have not appeared after the bounded verification loop
are recorded as `accepted_pending`; inspect the marketplace audit status
before retrying an uncertain write. Rerunning after a confirmed success
adds nothing. Missing listings require separate handling; the tool does not
create new parent products or replace a partial legacy catalog.

### Shopee Matcha variant limit

Shopee rejects expanding Matcha from 96 to 120 variants because its product
limit is 100. `tools/publish-matcha-mix-listing.php` handles that product as
a dedicated Matcha Mix listing with all 24 design/size combinations. It
copies the original listing's category, attributes, shipping configuration,
images, weight and dimensions, and explains the four sets of five sheets in
the new title and description. The original 96 variants remain in place.

```powershell
C:\xampp\php\php.exe tools/publish-matcha-mix-listing.php --stock=1000
C:\xampp\php\php.exe tools/publish-matcha-mix-listing.php --stock=1000 --apply
```

The new listing starts unlisted with zero default-product stock. The tool
initializes the 24 Mix models with the requested stock, verifies their SKUs,
registers each Shopee model identity with Paperbell, then lists the product.
Durable state at `storage/bundles/looseleaf-mix/shopee-matcha-mix-listing.json`
and a file lock prevent duplicate listings on retries. If a create request
has an uncertain result, inspect the catalog before clearing its intent
record. Existing state always resumes the same product ID. Initial Shopee
catalog responses may briefly omit model SKUs or show stock zero; verify
the refreshed catalog before reporting final availability.

## Validation

```powershell
C:\xampp\php\php.exe tests/LooseleafMixServiceTest.php
C:\xampp\php\php.exe tests/MarketplaceMixPlanTest.php
storage/runtime/python-full/python.exe tests/build_bundle_pdf_test.py
C:\xampp\php\php.exe -d zend.assertions=1 -d assert.exception=1 tests/PrintServiceFileCacheTest.php
C:\xampp\php\php.exe tests/BrotherProductPrintTest.php
```

The Mix integration test uses an in-memory SQLite database and a generated
fixture PDF. It verifies one job for a two-pack order, duplicate-click
handling, PDF reuse, regeneration after a source change, preservation of an
already queued PDF and rejection of missing sources. It never sends a job
to a physical printer.
