# Backup on Windows (PowerShell). Usage: .\scripts\backup.ps1 -DbName showcase_dev
param([string]$DbName = "showcase_dev", [string]$User = "postgres")
New-Item -ItemType Directory -Force -Path backups | Out-Null
$file = "backups\${DbName}_$(Get-Date -Format yyyyMMdd_HHmmss).dump"
pg_dump -U $User -h 127.0.0.1 -Fc -f $file $DbName
# Stop if pg_dump failed, so we never report a backup that does not exist
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $file)) { Write-Error "Backup FAILED"; exit 1 }
Write-Host "Backup saved: $file ($([math]::Round((Get-Item $file).Length / 1KB)) KB)"