# Creates the local database and user for T'TO and writes .env (git-ignored).
# Run it yourself in a terminal from the repository root:  powershell -ExecutionPolicy Bypass -File scripts\setup-local-db.ps1
# You type a MariaDB admin account (default root) and its password into the prompts; the password isn't shown, stored or printed.
# If root has no password, just press Enter at the password prompt.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$client = 'C:\Program Files\MariaDB 11.8\bin\mariadb.exe'
if (-not (Test-Path $client)) { throw "MariaDB client not found at $client" }

$adminUser = Read-Host 'MariaDB admin account [root]'
if ([string]::IsNullOrWhiteSpace($adminUser)) { $adminUser = 'root' }
if ($adminUser -notmatch '^[A-Za-z0-9_.-]+$') { throw 'Account names may contain letters, digits, _ . - only.' }
$sec = Read-Host -AsSecureString "Password for $adminUser (press Enter if none)"
$rootPw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))

# Random password for the app user (letters and digits only, 32 characters)
$chars = [char[]]'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
$bytes = New-Object byte[] 32; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$appPw = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })

# Another one for invitations (REFERRAL_KEY)
[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$referralKey = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })

$sql = @"
CREATE DATABASE IF NOT EXISTS tto_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'tto_local'@'localhost' IDENTIFIED BY '$appPw';
CREATE USER IF NOT EXISTS 'tto_local'@'127.0.0.1' IDENTIFIED BY '$appPw';
ALTER USER 'tto_local'@'localhost' IDENTIFIED BY '$appPw';
ALTER USER 'tto_local'@'127.0.0.1' IDENTIFIED BY '$appPw';
GRANT ALL PRIVILEGES ON tto_local.* TO 'tto_local'@'localhost';
GRANT ALL PRIVILEGES ON tto_local.* TO 'tto_local'@'127.0.0.1';
CREATE DATABASE IF NOT EXISTS tto_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON tto_test.* TO 'tto_local'@'localhost';
GRANT ALL PRIVILEGES ON tto_test.* TO 'tto_local'@'127.0.0.1';
FLUSH PRIVILEGES;
"@

# Pass the root password through a temporary option file readable only by you, then delete it.
$opt = Join-Path $env:TEMP ("tto-my-" + [guid]::NewGuid().ToString('N') + '.cnf')
Set-Content -Path $opt -Value "[client]`nuser=$adminUser`npassword=$rootPw`nhost=127.0.0.1`nport=3306" -Encoding ascii
try {
    $sql | & $client "--defaults-extra-file=$opt"
    if ($LASTEXITCODE -ne 0) { throw "MariaDB returned exit code $LASTEXITCODE" }
} finally {
    Remove-Item $opt -Force -ErrorAction SilentlyContinue
    $rootPw = $null
}

$env = Get-Content (Join-Path $root '.env.example') -Raw
$env = $env -replace '(?m)^DB_PASS=.*$', "DB_PASS=$appPw"
$env = $env -replace '(?m)^REFERRAL_KEY=.*$', "REFERRAL_KEY=$referralKey"
Set-Content -Path (Join-Path $root '.env') -Value $env -Encoding ascii
Write-Host "Done: databases tto_local and tto_test, user tto_local, settings written to .env (git-ignored)."
