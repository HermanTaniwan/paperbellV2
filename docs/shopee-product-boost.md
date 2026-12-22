# Shopee product boost

Windows task `Paperbell Shopee Product Boost` executes every four hours under
the current Windows account, including when logged out. The computer must be on.
Missed runs execute when available, without overlapping jobs.

Each run reads all NORMAL Shopee listings, filters for positive available stock,
and chooses four distinct listings uniformly at random (or all eligible listings
if fewer than four are available). Boost applies to the product, not
an individual variation. For listings with variations, available stock is read
from `get_model_list`; a listing is eligible when at least one variation has
positive available stock, even when parent stock is absent.
Shopee cooldown/slot restrictions remain authoritative;
rejections are logged as failures, without automatic retries or paid ads.

Previously confirmed boosted item IDs are excluded from the initial selection,
using the retained last month of history (including partial successes). If fewer than four
products are selected, fill remaining slots randomly from live, in-stock loose leaf
or planner listings, including previously boosted listings. Names containing
loose leaf, loose-leaf, looseleaf, or planner identify this fallback; sticker
listings are always excluded. Each product can appear only once per batch.
The entire sticker group gets at most one successful product slot per calendar
day in Asia/Jakarta, and at most one sticker is selected per batch. Names containing
the words stiker, sticker, or stickers identify this group. Fewer than four products
are sent when these rules leave insufficient candidates; no candidates means skip.
The Products & SKU page shows confirmed boosts, including partial successes,
with WIB timestamps, product names, SKUs and Shopee IDs, newest first.
`runs.jsonl` retains only the last calendar month (same time in the previous
month, clamped to its last day). Expired records are removed under a shared
file lock when history is viewed or the scheduled job reads/writes it.
Expired products become eligible for initial selection again.
Malformed history stops the job rather than ignoring exclusions.

Preview: `C:\xampp\php\php.exe tools/boost-shopee-products.php`

Execute: `C:\xampp\php\php.exe tools/boost-shopee-products.php --send`

Install: `powershell -File tools/install-shopee-boost-task.ps1`

Logs: `storage/shopee-boost/runs.jsonl`. Concurrent CLI runs are locked.
Disable with `Disable-ScheduledTask -TaskName 'Paperbell Shopee Product Boost'`.

The task uses the existing Shopee OAuth connection. A boost is successful only
when Shopee includes every selected item in `response.success_list.item_id_list`.
