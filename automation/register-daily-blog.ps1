# Registers the "EarthPlatter daily blog" task: every day at 6:00 AM plus a random 0-2 h delay,
# so it runs between 6 and 8 AM and is live by about 9 AM. If the PC was off or asleep at that
# time, it runs as soon as the PC is back on. Runs as you (it needs your SSH key and GitHub login).
# Run once:  powershell -ExecutionPolicy Bypass -File automation\register-daily-blog.ps1
$script = Join-Path $PSScriptRoot 'daily-blog.ps1'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' `
    -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$script`"" `
    -WorkingDirectory (Split-Path -Parent $PSScriptRoot)
$trigger = New-ScheduledTaskTrigger -Daily -At 6:00AM -RandomDelay (New-TimeSpan -Hours 2)
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -WakeToRun `
    -ExecutionTimeLimit (New-TimeSpan -Hours 2) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName 'EarthPlatter daily blog' -Action $action -Trigger $trigger `
    -Settings $settings -Description 'Writes and deploys the day''s blog post from originals/content-plan' -Force
