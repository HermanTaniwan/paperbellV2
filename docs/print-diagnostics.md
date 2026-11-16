# Windows print diagnostics

The existing `print-spooler-watchdog.ps1` records read-only diagnostics for all
Windows print jobs, even while the Paperbell browser page is closed. It polls
every 15 seconds and records job status changes, snapshots every minute, and
departures from the queue. Jobs that start and finish between polls may not be
observed. The existing L3210 USB recovery behavior is unchanged.

Evidence is stored in `storage/logs/print-diagnostics.jsonl`, with timestamps
including the host UTC offset. Rotation retains one previous file (`.jsonl.1`)
at approximately 5 MiB each. These local logs contain document names and printer
addresses; storage is denied to web clients.

Each snapshot includes Windows status masks, driver page counters, document name,
printer/port state and, where a network address is available, ICMP and TCP 9100
probes (500 ms timeout each). EpsonNet port addresses are read from the Windows
registry; standard TCP/IP ports use PrinterHostAddress. USB/WSD ports without an
address are explicitly marked unavailable. Recent PrintService/Admin events
include Windows event IDs and their original error messages. This collector does
not enable additional Windows event channels or change printer settings.

Failed probes are evidence of reachability at that moment, not proof of a Wi-Fi
disconnect: protocols can be blocked or unsupported. Compare status transitions
and Windows errors with the physical printer panel. Driver page counters may
count PDF pages rather than sheets/copies. A job leaving the queue does not prove
that all physical sheets were printed. Never automatically retry a partial job.

Inspect recent records in PowerShell:

```powershell
Get-Content storage/logs/print-diagnostics.jsonl -Tail 20 |
    ForEach-Object { $_ | ConvertFrom-Json } | Format-List
```

After changing the watchdog or its diagnostics module, restart only the watchdog
process, leaving Apache, MariaDB and print workers running. Validate with:

```powershell
powershell.exe -NoProfile -File tests/PrintDiagnosticsTest.ps1
```
