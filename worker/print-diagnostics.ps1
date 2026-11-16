# Read-only diagnostics, loaded by the existing Windows spooler watchdog.
$script:printDiagnosticJobs = @{}
$script:printDiagnosticLastPoll = [datetime]::MinValue
$script:printDiagnosticEventId = 0L

function Write-PrintDiagnostic($Path, $Record) {
    # Bound disk usage to two files of approximately 5 MiB each.
    if ((Test-Path -LiteralPath $Path) -and (Get-Item -LiteralPath $Path).Length -ge 5MB) {
        Move-Item -LiteralPath $Path -Destination "$Path.1" -Force
    }
    $Record['time'] = [DateTimeOffset]::Now.ToString('o')
    $Record | ConvertTo-Json -Depth 7 -Compress | Add-Content -LiteralPath $Path -Encoding UTF8
}

function Get-PrintNetworkDiagnostic($Printer) {
    $address = ''
    try {
        $port = Get-PrinterPort -Name $Printer.PortName -ErrorAction Stop
        $address = [string]$port.PrinterHostAddress
        if (-not $address -and $port.PortMonitor -eq 'EpsonNet Print Port') {
            $key = 'HKLM:\SYSTEM\CurrentControlSet\Control\Print\Monitors\EpsonNet Print Port\Ports\' + $Printer.PortName
            $address = [string](Get-ItemProperty -LiteralPath $key -ErrorAction Stop).IpAddress
        }
        if (-not $address) { return @{ available = $false; reason = 'No network address available for this port'; port = $Printer.PortName } }
        $ping = New-Object System.Net.NetworkInformation.Ping
        try { $reply = $ping.Send($address, 500); $icmp = [string]$reply.Status } finally { $ping.Dispose() }
        $client = New-Object System.Net.Sockets.TcpClient
        try {
            $connect = $client.BeginConnect($address, 9100, $null, $null)
            try {
                $tcp = $connect.AsyncWaitHandle.WaitOne(500)
                if ($tcp) { try { $client.EndConnect($connect) } catch { $tcp = $false } }
            } finally { $connect.AsyncWaitHandle.Close() }
        } finally { $client.Close() }
        return @{ available = $true; address = $address; icmp = $icmp; tcp_9100 = $tcp; note = 'A failed probe alone does not prove a Wi-Fi disconnect; ICMP/9100 may be disabled.' }
    } catch { return @{ available = $false; address = $address; error = $_.Exception.Message } }
}

function Save-PrintDiagnosticSnapshot($Path, $Jobs, $Printers, [datetime]$Now) {
    $active = @{}
    foreach ($job in $Jobs) {
        $key = '{0}|{1}' -f $job.Name, $job.TimeSubmitted
        $active[$key] = $true
        $previous = $script:printDiagnosticJobs[$key]
        $mask = [int]$job.StatusMask
        $problem = ($mask -band (1 -bor 2 -bor 64 -bor 32 -bor 512 -bor 1024)) -ne 0
        $changed = -not $previous -or $previous.mask -ne $mask
        if ($changed -or ($Now - $previous.saved).TotalSeconds -ge 60) {
            $printer = $Printers | Where-Object Name -eq $job.HostPrintQueue | Select-Object -First 1
            if (-not $printer) {
                # Win32_PrintJob.Name ends with ", <job ID>"; names may contain commas.
                $name = [regex]::Replace([string]$job.Name, ',\s*\d+$', '')
                $printer = $Printers | Where-Object Name -eq $name | Select-Object -First 1
            }
            $record = @{
                event = $(if (-not $previous) { 'job_observed' } elseif ($changed) { 'job_status_changed' } elseif ($problem) { 'job_error_persists' } else { 'job_progress_snapshot' })
                job = $job | Select-Object Name, JobId, Document, TimeSubmitted, JobStatus, Status, StatusMask, PagesPrinted, TotalPages, Size
                printer = $printer | Select-Object Name, PortName, PrinterStatus, ExtendedPrinterStatus, DetectedErrorState, ExtendedDetectedErrorState, PrinterState, WorkOffline
                note = 'Driver page counters may count document pages rather than physical sheets/copies. A disappeared job does not prove physical completion.'
            }
            if ($printer) { $record['network'] = Get-PrintNetworkDiagnostic $printer }
            Write-PrintDiagnostic $Path $record
            $script:printDiagnosticJobs[$key] = @{ mask = $mask; saved = $Now; name = $job.Name; document = $job.Document }
        }
    }
    foreach ($key in @($script:printDiagnosticJobs.Keys)) {
        if (-not $active.ContainsKey($key)) {
            Write-PrintDiagnostic $Path @{ event = 'job_left_queue'; last_observation = $script:printDiagnosticJobs[$key] }
            $script:printDiagnosticJobs.Remove($key)
        }
    }
}

function Invoke-PrintDiagnostics([string]$Path) {
    $now = Get-Date
    if (($now - $script:printDiagnosticLastPoll).TotalSeconds -lt 15) { return }
    $script:printDiagnosticLastPoll = $now
    try {
        $jobs = @(Get-CimInstance Win32_PrintJob -OperationTimeoutSec 5 -ErrorAction Stop)
        $printers = @(Get-CimInstance Win32_Printer -OperationTimeoutSec 5 -ErrorAction Stop)
        Save-PrintDiagnosticSnapshot $Path $jobs $printers $now
        # Preserve Windows' own error codes/messages even after the job is removed.
        $events = @(Get-WinEvent -FilterHashtable @{ LogName = 'Microsoft-Windows-PrintService/Admin'; StartTime = $now.AddMinutes(-5) } -MaxEvents 20 -ErrorAction SilentlyContinue)
        foreach ($entry in ($events | Sort-Object RecordId)) {
            if ($entry.RecordId -gt $script:printDiagnosticEventId) {
                Write-PrintDiagnostic $Path @{ event = 'windows_print_event'; record_id = $entry.RecordId; event_id = $entry.Id; occurred_at = $entry.TimeCreated.ToString('o'); message = $entry.Message }
                $script:printDiagnosticEventId = $entry.RecordId
            }
        }
    } catch { Write-PrintDiagnostic $Path @{ event = 'diagnostic_collection_failed'; message = $_.Exception.Message } }
}
