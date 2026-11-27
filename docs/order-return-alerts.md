# Order return alerts

Windows Task Scheduler runs `tools/check-order-returns.php --send` every 15
minutes. Install with `tools/install-order-return-task.ps1`. The first scan
checks returns updated in the past seven days. Later scans overlap the last
successful check by one day and split downtime into seven-day windows.

Sources: Shopee `/api/v2/returns/get_return_list` and TikTok Shop
`/return_refund/202602/returns/search`, including return/refund requests.
No order fulfillment or inventory is changed. TikTok requires the
`seller.return_refund.basic` scope at both app and access-token level.
If TikTok returns 105005, enable Return & Refund Basic in Partner Center >
App & Service > Manage API, then reauthorize TikTok in Paperbell's marketplace
connections. A failed source shows an explanatory message in the bell and does
not block the other source. Each source retains its own successful checkpoint.
The bell shows order number, return number, and latest observed status. Read
receipts persist per user. A status update preserves the same read receipt.

One email per marketplace and return number is sent through the existing encrypted SMTP
configuration to `halohokushop@gmail.com` and `hermantaniwan@gmail.com`.
Records remain visible after email delivery. Running without `--send` collects
without emailing. State is stored in HTTP-blocked `storage/order-returns/`.

SMTP acceptance does not prove inbox delivery. Pending records retry after a
definite rejection. An interrupted or uncertain delivery keeps a `delivery`
marker and blocks further email until reviewed against provider logs using its
message ID; do not clear it and resend blindly. Collection continues while
email is blocked. Failed/incomplete scans do not advance the checkpoint.

Verification: PHP lint, `tests/OrderReturnNotificationsTest.php`,
`tests/AppNotificationServiceTest.php`, `tests/ShippingFeeAlertsTest.js`, and
`Get-ScheduledTaskInfo -TaskName 'Paperbell Order Return Alerts'`.
