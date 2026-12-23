[CmdletBinding()]
param([ValidatePattern('^([01]\d|2[0-3]):[0-5]\d$')][string]$At='07:00')
$ErrorActionPreference='Stop'
if((Get-TimeZone).Id -ne 'SE Asia Standard Time'){throw 'Host timezone must be Asia/Jakarta.'}
if([TimeSpan]::Parse($At) -ge [TimeSpan]::FromHours(8)){throw 'Monitoring must be scheduled before 08:00 WIB.'}
$root=Split-Path -Parent $PSScriptRoot
$settingsFile=Join-Path $root 'storage\shopee-daily-monitoring\publish.json'
if(-not (Test-Path -LiteralPath $settingsFile)){throw 'Prepare and verify the restricted Drive CSV destination first.'}
$publish=Get-Content -Raw -LiteralPath $settingsFile|ConvertFrom-Json
if($publish.csv_path -ne 'G:/My Drive/Paperbell/Data/Shopee/paperbell-daily-monitoring.csv'){throw 'Unexpected CSV destination.'}
if(-not (Test-Path -LiteralPath $publish.csv_path)){throw 'The verified Google Drive target is not available.'}
$name='Paperbell Shopee Daily Monitoring'
$php='C:\xampp\php\php.exe'
$job=Join-Path $PSScriptRoot 'collect-shopee-daily-monitoring.php'
$arguments='"{0}" --publish' -f $job
$existing=Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
if($existing -and $existing.Actions.Arguments -notcontains $arguments){throw 'Existing task has a different action; stopped.'}
$action=New-ScheduledTaskAction -Execute $php -Argument $arguments -WorkingDirectory $root
$trigger=New-ScheduledTaskTrigger -Daily -At $At
# Drive for Desktop is mounted in the interactive user's existing session.
# Do not create a new Google login, tunnel, credential or remote desktop session.
$principal=New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
$settings=New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 15)
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Read-only Shopee daily aggregate monitoring at 07:00 WIB. Rechecks last 3 created-date cohorts and snapshots item metrics. Publishes only aggregate CSV to restricted Google Drive. Requires this user logged in and Drive mounted.' -Force | Out-Null
Get-ScheduledTask -TaskName $name | Select-Object TaskName,State,@{n='Logon';e={$_.Principal.LogonType}}
Get-ScheduledTaskInfo -TaskName $name | Select-Object NextRunTime,LastTaskResult
