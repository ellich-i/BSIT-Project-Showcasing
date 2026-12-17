# Backup on Windows (PowerShell). Usage: .\scripts\backup.ps1 -DbName showcase_dev
param([string]$DbName = "showcase_dev", [string]$User = "postgres")
New-Item -ItemType Directory -Force -Path backups | Out-Null
$file = "backups\${DbName}_$(Get-Date -Format yyyyMMdd_HHmmss).dump"
pg_dump -U $User -h 127.0.0.1 -Fc -f $file $DbName
Write-Host "Backup saved: $file"
