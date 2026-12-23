# Backup-and-restore drill (docs/runbooks/backup-restore.md), PowerShell version of backup-drill.sh.
# Dumps the database, restores it into a scratch database, compares row counts for every table,
# then drops the scratch database. Exits 1 if any table differs.
#
# Uses the mysql and mysqldump clients on PATH (Laragon puts them there). Defaults target the local
# Laragon MySQL with the app user, which may create and drop autocanvas* scratch databases. For
# staging, set MYSQL_HOST, MYSQL_PORT, MYSQL_USER, MYSQL_PASSWORD and MYSQL_DATABASE.
$ErrorActionPreference = 'Stop'

$mysqlHost = if ($env:MYSQL_HOST) { $env:MYSQL_HOST } else { '127.0.0.1' }
$port = if ($env:MYSQL_PORT) { $env:MYSQL_PORT } else { '3306' }
$db = if ($env:MYSQL_DATABASE) { $env:MYSQL_DATABASE } else { 'autocanvas' }
$user = if ($env:MYSQL_USER) { $env:MYSQL_USER } else { 'autocanvas' }
$password = if ($env:MYSQL_PASSWORD) { $env:MYSQL_PASSWORD } else { 'autocanvas_local_only' }
$scratch = "${db}_restore_drill"
$outDir = if ($env:BACKUP_DIR) { $env:BACKUP_DIR } else { Join-Path $PSScriptRoot '..\.backups' }
$stamp = (Get-Date).ToUniversalTime().ToString('yyyyMMddTHHmmssZ')
New-Item -ItemType Directory -Force $outDir | Out-Null
$dump = (Join-Path (Resolve-Path $outDir) "$db-$stamp.sql") -replace '\\', '/'
$connection = @("-h$mysqlHost", "-P$port", "-u$user")

# MYSQL_PWD keeps the password off the command line; restored at the end.
$previousPwd = $env:MYSQL_PWD
$env:MYSQL_PWD = $password

function Invoke-Sql([string]$sql, [string]$database = '') {
    $sqlArgs = $connection + @('-N', '-e', $sql)
    if ($database) { $sqlArgs += $database }
    $out = & mysql @sqlArgs
    if ($LASTEXITCODE -ne 0) { throw "mysql failed: $sql" }
    $out
}

try {
    Write-Host "1/4 Dumping $db to $dump"
    # --result-file, not a pipe: PowerShell 5.1 re-encodes piped native output.
    & mysqldump @connection --single-transaction --routines --triggers --no-tablespaces "--result-file=$dump" $db
    if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed.' }

    Write-Host "2/4 Restoring into $scratch"
    Invoke-Sql "DROP DATABASE IF EXISTS ``$scratch``; CREATE DATABASE ``$scratch``;" | Out-Null
    Invoke-Sql "source $dump" $scratch | Out-Null

    Write-Host '3/4 Comparing row counts'
    # Any table that can't be counted aborts the drill, so an empty result can't "match".
    function Get-Counts([string]$schema) {
        $tables = @(Invoke-Sql "SELECT table_name FROM information_schema.tables WHERE table_schema='$schema' AND table_type='BASE TABLE' ORDER BY table_name")
        if ($tables.Count -eq 0) { throw "No tables found in $schema." }
        foreach ($t in $tables) {
            $countSql = 'SELECT COUNT(*) FROM `' + $schema + '`.`' + $t.Trim() + '`'
            $n = "$(Invoke-Sql $countSql)".Trim()
            if ($n -notmatch '^\d+$') { throw "Could not count $schema.$t." }
            "$($t.Trim()) $n"
        }
    }
    $sourceCounts = @(Get-Counts $db)
    $diff = Compare-Object $sourceCounts (Get-Counts $scratch)

    Write-Host "4/4 Dropping $scratch"
    Invoke-Sql "DROP DATABASE ``$scratch``;" | Out-Null
}
finally {
    $env:MYSQL_PWD = $previousPwd
}

if ($diff) {
    Write-Error "FAIL: row counts differ between $db and its restore:`n$($diff | Out-String)"
    exit 1
}
Write-Host "PASS: all $($sourceCounts.Count) tables match the source (dump kept at $dump)."
