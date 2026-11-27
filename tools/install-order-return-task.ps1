[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$job = Join-Path $PSScriptRoot 'check-order-returns.php'
$php = 'C:\xampp\php\php.exe'
$name = 'Paperbell Order Return Alerts'
$arguments = '"{0}" --send' -f $job
$existing = Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
if ($existing -and $existing.Actions.Arguments -notcontains $arguments) { throw 'Existing task has a different action.' }
& $php $job --check-smtp
if ($LASTEXITCODE -ne 0) { throw 'Configure Paperbell SMTP before installing return alerts.' }
$action = New-ScheduledTaskAction -Execute $php -Argument $arguments -WorkingDirectory $projectRoot
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(10) -RepetitionInterval (New-TimeSpan -Minutes 15)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType S4U -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 14)
$description = 'Check Shopee and TikTok returns/refunds every 15 minutes; show Paperbell bell notifications and email each return once through existing SMTP.'
try {
    Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description $description -Force -ErrorAction Stop | Out-Null
} catch {
    $principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
    Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description ($description + ' Runs while this user is logged in.') -Force -ErrorAction Stop | Out-Null
    Write-Warning 'S4U unavailable; task runs while this Windows user is logged in.'
}
Get-ScheduledTask -TaskName $name | Select-Object TaskName,State
Get-ScheduledTaskInfo -TaskName $name | Select-Object NextRunTime,LastTaskResult
