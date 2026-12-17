# Restore on Windows. Usage: .\scripts\restore.ps1 backups\file.dump showcase_restored
param([Parameter(Mandatory)][string]$File, [string]$Target = "showcase_restored", [string]$User = "postgres")
dropdb -U $User --if-exists $Target
createdb -U $User $Target
pg_restore -U $User -d $Target --no-owner $File
psql -U $User -d $Target -c "SELECT 'users' t, count(*) FROM users UNION ALL SELECT 'projects', count(*) FROM projects;"
