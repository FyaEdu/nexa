# Jalankan perintah "tools" NEXA ke database Supabase. Password diketik tersembunyi dan tidak disimpan.
# Contoh: powershell -ExecutionPolicy Bypass -File tools\online.ps1 -DbHost aws-1-ap-southeast-1.pooler.supabase.com -User postgres.xxxx migrate impor
[CmdletBinding(PositionalBinding = $false)]
param(
  [Parameter(Mandatory)][string]$DbHost,
  [Parameter(Mandatory)][string]$User,
  [string]$PhpDir = 'C:\wamp64\bin\php\php7.4.33',
  [Parameter(ValueFromRemainingArguments)][string[]]$Commands = @('migrate')
)
$secure = Read-Host 'Password database Supabase' -AsSecureString
$plain = (New-Object Net.NetworkCredential('', $secure)).Password
$env:DATABASE_URL = 'postgresql://' + $User + ':' + [uri]::EscapeDataString($plain) + '@' + $DbHost + ':5432/postgres'
$code = 0
try {
  foreach ($c in $Commands) {
    Write-Host "== $c"
    # PHP 7.4: libpq milik PHP 7.3 di Windows tidak mendukung login SCRAM
    & "$PhpDir\php.exe" -n -d "extension_dir=$PhpDir\ext" -d extension=pdo_pgsql -d extension=sqlite3 -d extension=mbstring -d extension=openssl "$PSScriptRoot\..\backend\index.php" tools $c
    $code = $LASTEXITCODE
    if ($code -ne 0) { Write-Host "Berhenti: '$c' gagal."; break }
  }
} finally {
  Remove-Item Env:DATABASE_URL
}
exit $code
