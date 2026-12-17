# Backup-and-restore drill (docs/runbooks/backup-restore.md), PowerShell version of backup-drill.sh.
# Dumps the database, restores it into a scratch database, compares row counts for every table,
# then drops the scratch database. Exits 1 if any table differs.
$ErrorActionPreference = 'Stop'

$container = if ($env:MYSQL_CONTAINER) { $env:MYSQL_CONTAINER } else { 'autocanvas-mysql' }
$db = if ($env:MYSQL_DATABASE) { $env:MYSQL_DATABASE } else { 'autocanvas' }
$user = if ($env:MYSQL_USER) { $env:MYSQL_USER } else { 'root' }
$password = if ($env:MYSQL_PASSWORD) { $env:MYSQL_PASSWORD } else { 'root_local_only' }
$scratch = "${db}_restore_drill"
$outDir = if ($env:BACKUP_DIR) { $env:BACKUP_DIR } else { Join-Path $PSScriptRoot '..\.backups' }
$stamp = (Get-Date).ToUniversalTime().ToString('yyyyMMddTHHmmssZ')
New-Item -ItemType Directory -Force $outDir | Out-Null
$dump = Join-Path $outDir "$db-$stamp.sql"

function Invoke-Sql([string]$sql, [string]$database = '') {
    $dockerArgs = @('exec', '-e', "MYSQL_PWD=$password", $container, 'mysql', "-u$user", '-N', '-e', $sql)
    if ($database) { $dockerArgs += $database }
    & docker @dockerArgs
}

Write-Host "1/4 Dumping $db to $dump"
& docker exec -e "MYSQL_PWD=$password" $container sh -c "mysqldump -u$user --single-transaction --routines --triggers --no-tablespaces $db > /tmp/drill.sql"
& docker cp "${container}:/tmp/drill.sql" $dump | Out-Null

Write-Host "2/4 Restoring into $scratch"
Invoke-Sql "DROP DATABASE IF EXISTS ``$scratch``; CREATE DATABASE ``$scratch``;" | Out-Null
& docker exec -e "MYSQL_PWD=$password" $container sh -c "mysql -u$user $scratch < /tmp/drill.sql"

Write-Host '3/4 Comparing row counts'
function Get-Counts([string]$schema) {
    $tables = Invoke-Sql "SELECT table_name FROM information_schema.tables WHERE table_schema='$schema' AND table_type='BASE TABLE' ORDER BY table_name"
    foreach ($t in $tables) {
        $countSql = 'SELECT COUNT(*) FROM `' + $schema + '`.`' + $t + '`'
        $n = Invoke-Sql $countSql
        "$t $n"
    }
}
$diff = Compare-Object (Get-Counts $db) (Get-Counts $scratch)

Write-Host "4/4 Dropping $scratch"
Invoke-Sql "DROP DATABASE ``$scratch``;" | Out-Null
& docker exec $container rm -f /tmp/drill.sql

if ($diff) {
    Write-Error "FAIL: row counts differ between $db and its restore:`n$($diff | Out-String)"
    exit 1
}
Write-Host "PASS: the restore matches the source (dump kept at $dump)."
