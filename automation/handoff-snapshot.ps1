# Refreshes the "Auto snapshot" block in HANDOFF.md with the repo's current state
# (branch, last commits, changed files). Safe to run any time; it only rewrites the
# text between the two SNAPSHOT markers. Claude Code runs it after every reply
# (Stop hook in .claude/settings.local.json); Antigravity can run it by hand:
#   powershell -File automation/handoff-snapshot.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$file = Join-Path $root 'HANDOFF.md'
if (-not (Test-Path $file)) { exit 0 }

Push-Location $root
try {
  $branch  = (git rev-parse --abbrev-ref HEAD) -join ''
  $commits = (git log --oneline -5) -join "`n"
  $status  = (git status --short) -join "`n"
  if (-not $status) { $status = '(clean)' }
  $stat    = (git diff --stat HEAD) -join "`n"
  if (-not $stat) { $stat = '(no uncommitted changes to tracked files)' }
} finally { Pop-Location }

$now = Get-Date -Format 'yyyy-MM-dd HH:mm'
$block = @"
<!-- SNAPSHOT:START -->
_Refreshed $now by automation/handoff-snapshot.ps1_

Branch: ``$branch``

Last 5 commits:
``````
$commits
``````

Working tree (git status --short):
``````
$status
``````

Uncommitted diff (tracked files):
``````
$stat
``````
<!-- SNAPSHOT:END -->
"@

$text = [System.IO.File]::ReadAllText($file)
$pattern = '(?s)<!-- SNAPSHOT:START -->.*?<!-- SNAPSHOT:END -->'
if ($text -match $pattern) {
  $text = [regex]::Replace($text, $pattern, { param($m) $block })
  [System.IO.File]::WriteAllText($file, $text, (New-Object System.Text.UTF8Encoding($false)))
}
