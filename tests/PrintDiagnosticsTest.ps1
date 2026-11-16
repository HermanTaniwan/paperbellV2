$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '..\worker\print-diagnostics.ps1')
# No printer/network actions in this test.
function Get-PrintNetworkDiagnostic($Printer) { return @{ available = $true; tcp_9100 = $false; icmp = 'TimedOut' } }
function Assert-True($Condition, $Message) { if (-not $Condition) { throw $Message } }
$path = Join-Path ([IO.Path]::GetTempPath()) ('paperbell-print-test-' + [guid]::NewGuid() + '.jsonl')
try {
    $now = Get-Date
    $printer = [pscustomobject]@{ Name = 'Epson, Office'; PortName = 'test'; PrinterStatus = 1 }
    $job = [pscustomobject]@{ Name = 'Epson, Office, 208'; JobId = 208; TimeSubmitted = '20261116'; Document = 'Buku Absen.pdf'; StatusMask = 8210; PagesPrinted = 2 }
    Save-PrintDiagnosticSnapshot $path @($job) @($printer) $now
    Save-PrintDiagnosticSnapshot $path @($job) @($printer) $now.AddSeconds(15)
    $rows = @(Get-Content -LiteralPath $path | ForEach-Object { $_ | ConvertFrom-Json })
    Assert-True ($rows.Count -eq 1) 'Repeated errors should be throttled.'
    Assert-True ($rows[0].printer.Name -eq 'Epson, Office') 'Printer names containing commas must correlate.'
    Assert-True ($rows[0].network.tcp_9100 -eq $false) 'Connectivity evidence must be retained.'
    Save-PrintDiagnosticSnapshot $path @($job) @($printer) $now.AddSeconds(61)
    $job.StatusMask = 16
    Save-PrintDiagnosticSnapshot $path @($job) @($printer) $now.AddSeconds(62)
    Save-PrintDiagnosticSnapshot $path @() @($printer) $now.AddSeconds(63)
    Save-PrintDiagnosticSnapshot $path @() @($printer) $now.AddSeconds(64)
    $rows = @(Get-Content -LiteralPath $path | ForEach-Object { $_ | ConvertFrom-Json })
    Assert-True ($rows.Count -eq 4) 'Expected initial error, periodic evidence, recovery, and one departure.'
    Assert-True ($rows[1].event -eq 'job_error_persists') 'Persistent failure must be recorded.'
    Assert-True ($rows[2].event -eq 'job_status_changed') 'Recovery must be recorded immediately.'
    Assert-True ($rows[3].event -eq 'job_left_queue') 'Departure must not be labelled physical completion.'
    [IO.File]::WriteAllText($path, ('x' * 5MB))
    Write-PrintDiagnostic $path @{ event = 'rotation_test' }
    Assert-True (Test-Path -LiteralPath "$path.1") 'Log rotation must retain previous evidence.'
    Assert-True (((Get-Content -LiteralPath $path | ConvertFrom-Json).event) -eq 'rotation_test') 'New log must remain valid JSON.'
    Write-Output 'Print diagnostics tests passed.'
} finally {
    Remove-Item -LiteralPath $path -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath "$path.1" -Force -ErrorAction SilentlyContinue
}
