[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$php = 'C:\xampp\php\php.exe'
$job = Join-Path $PSScriptRoot 'boost-shopee-products.php'
$name = 'Paperbell Shopee Product Boost'
$arguments = '"{0}" --send' -f $job
$existing = Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
if ($existing -and $existing.Actions.Arguments -notcontains $arguments) { throw 'Existing task has a different action.' }
$action = New-ScheduledTaskAction -Execute $php -Argument $arguments -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(5) -RepetitionInterval (New-TimeSpan -Hours 4)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType S4U -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Boost four distinct random live in-stock Shopee products every four hours. Logs: storage/shopee-boost/runs.jsonl.' -Force | Out-Null
Get-ScheduledTaskInfo -TaskName $name | Select-Object NextRunTime, LastTaskResult
