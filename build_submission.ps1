$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $root
$zipName = 'TaskManager_PHP_MySQL_Ilyasli_Nilufar.zip'
$excluded = @('.git', '.idea', '.vscode', 'node_modules', 'vendor', 'playwright-report', 'test-results', $zipName)
if (Test-Path $zipName) { Remove-Item $zipName -Force }
$temp = Join-Path ([System.IO.Path]::GetTempPath()) ('todolist_' + [guid]::NewGuid())
New-Item -ItemType Directory -Path $temp | Out-Null
Get-ChildItem -Force | Where-Object { $_.Name -notin $excluded } | Copy-Item -Destination $temp -Recurse -Force
$localConfig = Join-Path $temp 'config\database.php'
if (Test-Path $localConfig) { Remove-Item $localConfig -Force }
$staging = Join-Path ([System.IO.Path]::GetTempPath()) ('submission_' + [guid]::NewGuid() + '.zip')
Compress-Archive -Path (Join-Path $temp '*') -DestinationPath $staging -Force
Move-Item $staging (Join-Path $root $zipName)
Remove-Item $temp -Recurse -Force
Write-Host "Created $zipName"
