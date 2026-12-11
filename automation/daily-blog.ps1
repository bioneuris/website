# Daily blog post: write today's post from the content plan, check it, commit, push, deploy.
# Run by Windows Task Scheduler every morning (see register-daily-blog.ps1).
# Manual run:  powershell -ExecutionPolicy Bypass -File automation\daily-blog.ps1 [-Date 2026-12-13] [-NoDeploy]
param(
    [string]$Date = (Get-Date -Format 'yyyy-MM-dd'),
    [switch]$NoDeploy
)

$ErrorActionPreference = 'Stop'
$OutputEncoding = New-Object System.Text.UTF8Encoding $false   # pipe the prompt to claude as UTF-8
$repo = Split-Path -Parent $PSScriptRoot
Set-Location $repo
New-Item -ItemType Directory -Force (Join-Path $PSScriptRoot 'logs') | Out-Null
Start-Transcript -Path (Join-Path $PSScriptRoot "logs\$Date.log") -Append | Out-Null

function Stop-Run([string]$why) {
    Write-Host "STOPPED: $why"
    Stop-Transcript | Out-Null
    exit 1
}

try {
    $d = [datetime]::ParseExact($Date, 'yyyy-MM-dd', $null)
    $yyyy = $d.ToString('yyyy'); $mm = $d.ToString('MM'); $day = $d.Day
    Write-Host "== Daily blog for $Date =="

    # 1. Up to date with GitHub
    git pull --ff-only origin main
    if ($LASTEXITCODE -ne 0) { Stop-Run 'git pull failed (local changes or diverged branch)' }

    # 2. Today's row from the content plan
    $planFile = "originals\content-plan\$yyyy\$mm.md"
    if (-not (Test-Path $planFile)) { Stop-Run "no plan file $planFile" }
    $row = Get-Content $planFile -Encoding UTF8 | Where-Object { $_ -match "^\|\s*[A-Za-z]{3}\s+0?$day\s*\|" } | Select-Object -First 1
    if (-not $row) { Stop-Run "no row for day $day in $planFile" }
    $cells = $row.Trim('|').Split('|') | ForEach-Object { $_.Trim() }
    $title = $cells[1]; $slug = $cells[2]; $category = $cells[3]; $keyword = $cells[4]
    if ($slug -notmatch '^[a-z0-9-]+$') { Stop-Run "bad slug '$slug'" }
    Write-Host "Plan: $title | $slug | $category | $keyword"

    $post = "blog\$yyyy\$mm\$slug.html"
    $url = "https://earthplatter.com/blog/$yyyy/$mm/$slug"

    # 2b. Posted or scheduled in the admin panel (/admin, MySQL on the server)? Then the
    #     server publishes it on its date by itself: nothing to do here.
    $inAdmin = ssh -o BatchMode=yes vizibix.in@ssh.gb.stackcp.com "php ~/public_html/earthplatter/lib/admin-post.php $slug"
    if ($LASTEXITCODE -ne 0) { Stop-Run 'could not ask the server whether the admin panel has this post' }
    if (($inAdmin | Select-Object -Last 1) -eq 'yes') {
        Write-Host "The admin panel has '$slug': it goes live from there. Nothing to publish."
        Stop-Transcript | Out-Null
        exit 0
    }

    # 3. A post written ahead waits in originals/blog-queue/YYYY/MM/<slug>.html (not deployed).
    #    On its day it moves into blog/. With no queued post, Claude Code writes one.
    $queued = "originals\blog-queue\$yyyy\$mm\$slug.html"
    if (Test-Path $post) {
        Write-Host "Post already exists: $post"
    } elseif (Test-Path $queued) {
        New-Item -ItemType Directory -Force (Split-Path $post) | Out-Null
        Move-Item $queued $post
        Write-Host "Moved queued post into $post"
    } else {
        $prompt = @"
Write today's EarthPlatter blog post. Date: $Date. Follow CLAUDE.md and originals/content-plan/README.md exactly.

Plan row: $row

- Title: $title
- File: $post (served at /blog/$yyyy/$mm/$slug)
- Category: $category
- Target keyword: $keyword

Steps:
1. Read CLAUDE.md, originals/content-plan/README.md, blog/index.html and the newest post in blog/ as the template (same head, header, footer, styles, analytics lines, root-relative paths).
2. Write the post: 800-1,500 words that answer a real buyer question, not a copy of another post. Canonical and og:url $url, BreadcrumbList Home > Blog > post, Article datePublished $Date. Link to the right /products#category and to /contact. Link to 1-3 related existing posts.
3. Add its card at the top of its month in blog/index.html (new month section above the others if needed), with the category and date.
4. Add it to sitemap.xml with lastmod $Date and set the /blog lastmod to $Date.
Rules: supplier, never manufacturer/factory/distributor/"we make"; name is EarthPlatter; straws and cutlery are paper; no invented numbers, certifications, test results, customers or reviews; check and cite any composting time, ban or rule with WebSearch.
If the row says "(check date)" and you cannot confirm the date, or you cannot write the post properly, change NO files and reply with one line starting SKIP: and the reason.
Do not run git and do not deploy; the script does that.
"@
        Write-Host 'Running Claude Code...'
        $prompt | claude -p --permission-mode dontAsk --allowedTools Read Edit Write Glob Grep WebSearch WebFetch
        if ($LASTEXITCODE -ne 0) { Stop-Run "claude exited with $LASTEXITCODE" }
        if (-not (Test-Path $post)) { Stop-Run 'Claude did not write the post (SKIP or failure, see above)' }
    }

    # 3b. Card at the top of its month in blog/index.html, and the sitemap entry (skipped if present)
    $html = Get-Content $post -Raw -Encoding UTF8
    $utf8 = New-Object System.Text.UTF8Encoding $false
    $listPath = Join-Path $repo 'blog\index.html'
    $list = [IO.File]::ReadAllText($listPath, $utf8)
    if ($list -notmatch [regex]::Escape("href=`"/blog/$yyyy/$mm/$slug`"")) {
        $inv = [Globalization.CultureInfo]::InvariantCulture
        $cardFile = "originals\blog-queue\$yyyy\$mm\$slug.card.html"   # a card written ahead wins
        if (Test-Path $cardFile) {
            $card = ([IO.File]::ReadAllText((Join-Path $repo $cardFile), $utf8)).TrimEnd() -replace "`r`n", "`n"
            Remove-Item $cardFile
        } else {
        $h1 = [regex]::Match($html, '<h1[^>]*>(.*?)</h1>', 'Singleline').Groups[1].Value.Trim()
        $desc = [regex]::Match($html, '<meta name="description" content="([^"]*)"').Groups[1].Value
        if (-not $h1 -or -not $desc) { Stop-Run 'post has no <h1> or meta description for its card' }
        $card = @(
            "          <li><a class=`"card`" href=`"/blog/$yyyy/$mm/$slug`">",
            "            <span class=`"meta`"><span class=`"tag`">$category</span><time datetime=`"$Date`">$($d.ToString('d MMM yyyy', $inv))</time></span>",
            "            <h3>$h1</h3>",
            "            <p>$desc</p>",
            "          </a></li>") -join "`n"
        }
        $monthHead = "id=`"m-$yyyy-$mm`">"
        if ($list.Contains($monthHead)) {
            $at = $list.IndexOf('<ul class="grid">', $list.IndexOf($monthHead)) + '<ul class="grid">'.Length
            $list = $list.Insert($at, "`n$card")
        } else {
            $section = @(
                "<section class=`"month`" aria-labelledby=`"m-$yyyy-$mm`">",
                "        <h2 class=`"month-head`" id=`"m-$yyyy-$mm`">$($d.ToString('MMMM yyyy', $inv))</h2>",
                "        <ul class=`"grid`">", $card, "        </ul>", "      </section>", "", "      ") -join "`n"
            $at = $list.IndexOf('<section class="month"')
            if ($at -lt 0) { Stop-Run 'no month section found in blog/index.html' }
            $list = $list.Insert($at, $section)
        }
        [IO.File]::WriteAllText($listPath, $list, $utf8)
        Write-Host 'Added card to blog/index.html'
    }
    $mapPath = Join-Path $repo 'sitemap.xml'
    $map = [IO.File]::ReadAllText($mapPath, $utf8)
    if (-not $map.Contains("<loc>$url</loc>")) {
        $at = $map.IndexOf('  <url><loc>https://earthplatter.com/privacy</loc>')
        if ($at -lt 0) { Stop-Run 'privacy line not found in sitemap.xml' }
        $map = $map.Insert($at, "  <url><loc>$url</loc><lastmod>$Date</lastmod></url>`n")
        $map = [regex]::Replace($map, '(<loc>https://earthplatter.com/blog</loc><lastmod>)[0-9-]+', "`${1}$Date")
        [IO.File]::WriteAllText($mapPath, $map, $utf8)
        Write-Host 'Added post to sitemap.xml'
    }

    # 4. Checks before anything goes live
    $problems = @()
    if ($html -notmatch [regex]::Escape("rel=`"canonical`" href=`"$url`"")) { $problems += 'canonical' }
    if ($html -notmatch [regex]::Escape("og:url`" content=`"$url`"")) { $problems += 'og:url' }
    if ($html -notmatch "`"datePublished`":\s*`"$Date") { $problems += 'datePublished' }
    if ($html -notmatch 'BreadcrumbList') { $problems += 'BreadcrumbList' }
    if ($html -notmatch 'G-5B1P791977') { $problems += 'analytics' }
    if ($html -match '(?i)bioneuris|manufacturer|our factory|distributor') { $problems += 'banned word' }
    if ($html -match '(href|src)="(assets|blog)/') { $problems += 'relative path' }
    if ((Get-Content blog\index.html -Raw) -notmatch [regex]::Escape("/blog/$yyyy/$mm/$slug")) { $problems += 'blog list card' }
    if ((Get-Content sitemap.xml -Raw) -notmatch [regex]::Escape($url)) { $problems += 'sitemap' }
    if ($problems.Count) { Stop-Run ("checks failed: " + ($problems -join ', ') + ". Fix by hand, then rerun.") }
    Write-Host 'Checks passed.'

    if ($NoDeploy) { Write-Host 'NoDeploy: stopping before commit.'; Stop-Transcript | Out-Null; exit 0 }

    # 5. Commit only the blog files, push, pull on the server
    git add -- blog sitemap.xml
    git diff --cached --quiet
    if ($LASTEXITCODE -ne 0) {
        git commit -m "Blog: $title" -m "Daily post for $Date from the content plan."
        if ($LASTEXITCODE -ne 0) { Stop-Run 'git commit failed' }
    } else { Write-Host 'Nothing new to commit.' }
    git push origin main
    if ($LASTEXITCODE -ne 0) { Stop-Run 'git push failed' }
    ssh -o BatchMode=yes vizibix.in@ssh.gb.stackcp.com "cd ~/public_html/earthplatter && git pull --ff-only"
    if ($LASTEXITCODE -ne 0) { Stop-Run 'server git pull failed' }

    # 6. Live check
    $status = (Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 30).StatusCode
    Write-Host "Live: $url -> $status"
    Write-Host '== Done =='
    Stop-Transcript | Out-Null
    exit 0
} catch {
    Stop-Run $_.Exception.Message
}
