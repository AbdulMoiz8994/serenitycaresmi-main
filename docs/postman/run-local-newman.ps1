$ErrorActionPreference = 'Continue'
Set-Location (Resolve-Path "$PSScriptRoot\..\..")

Write-Host "== cleanup previous ==" -ForegroundColor Yellow
php storage/app/_postman_cleanup_local.php

Write-Host "== bootstrap disposable data ==" -ForegroundColor Yellow
php storage/app/_postman_bootstrap_local.php
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$envFile = "docs/postman/environments/Serenitycaresmi_Local_Runtime.postman_environment.json"
$wd = "docs/postman"
$collections = @(
    "docs/postman/01_Auth.postman_collection.json",
    "docs/postman/02_Sigma_Import_API.postman_collection.json",
    "docs/postman/03_Payroll_Import_API.postman_collection.json",
    "docs/postman/04_Agent_API.postman_collection.json",
    "docs/postman/05_Mobile_Caregiver_API.postman_collection.json"
)

$summary = @()
foreach ($c in $collections) {
    $name = Split-Path $c -Leaf
    Write-Host "`n======== RUNNING $name ========" -ForegroundColor Cyan
    npx --yes newman run $c -e $envFile --working-dir $wd --disable-unicode
    if ($LASTEXITCODE -eq 0) {
        $summary += [pscustomobject]@{ collection = $name; result = 'PASS' }
    } else {
        $summary += [pscustomobject]@{ collection = $name; result = "FAIL($LASTEXITCODE)" }
    }
}

Write-Host "`n== cleanup disposable data ==" -ForegroundColor Yellow
php storage/app/_postman_cleanup_local.php

Write-Host "`n========== NEWMAN SUMMARY ==========" -ForegroundColor Green
$summary | Format-Table -AutoSize
$summary | ConvertTo-Json | Set-Content storage/app/_postman_newman_summary.json
$failed = @($summary | Where-Object { $_.result -ne 'PASS' }).Count
Write-Host "FAILED_COLLECTIONS=$failed"
exit $failed
