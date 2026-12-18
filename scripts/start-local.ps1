# The Windows twin of scripts/start-local.sh, which is the tested one: CI runs the .sh
# on Linux and only passes when the API, the admin app and the storefront answer. Keep
# this file in step with that script, step for step.
#
# One step has no Linux twin, and it is deliberate: the owner catalog storage migration
# near the end of this file lifts catalogued files out of earlier preview snapshots, so
# it only means anything on a machine that already has those snapshots. The .sh says
# that it is skipping it rather than pretending to do it.
#
param([switch]$SkipMobile, [switch]$ResetDatabase, [switch]$ResetOwner)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$state = Join-Path $root 'output\owner-preview'
foreach ($name in @('CATALOG_PRIVATE_ROOT','CATALOG_STORAGE_PROFILE','CATALOG_SYNTHETIC_SCANNER','CATALOG_SYNTHETIC_SCANNER_OUTCOME')) {
    Remove-Item -Path "Env:$name" -ErrorAction SilentlyContinue
}
$pathHasher = [System.Security.Cryptography.SHA256]::Create()
try {
    $pathHash = [BitConverter]::ToString($pathHasher.ComputeHash([Text.Encoding]::UTF8.GetBytes($root.ToLowerInvariant()))).Replace('-', '').Substring(0, 12).ToLowerInvariant()
} finally { $pathHasher.Dispose() }
$project = "dental-shop-owner-preview-$pathHash"
$firebaseProject = 'demo-dental-owner-preview'
$ports = @(3309, 8000, 5174, 5175, 5176)
$authPort = 0
$hubPort = 0
$loggerPort = 0
$children = New-Object 'System.Collections.Generic.List[System.Diagnostics.Process]'
$adb = $null
$device = $null
$reverseAdded = New-Object 'System.Collections.Generic.List[string]'
$dbStarted = $false
$emulatorReady = $false
$mutex = [System.Threading.Mutex]::new($false, 'Local\DentalShopOwnerPreview')
$ownerUsername = $null
$locked = $false
$exitCode = 0

function Require-Tool([string]$Name) {
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        throw "Required tool not found on PATH: $Name. See docs/development/GETTING_STARTED.md."
    }
}
function Test-DockerEngine {
    # The engine, not the client. `docker --version` and `docker context` both answer with the engine down, so a
    # launcher that only asks those gets all the way to compose and then fails with a pipe path and an exit code.
    # That is what the owner saw: "failed to connect to the docker API at
    # npipe:////./pipe/dockerDesktopLinuxEngine ... The system cannot find the file specified". Name the cause and
    # the fix, and keep the two cases apart, because "not installed" and "installed but not answering" need
    # different fixes and the client's message looks the same to a person.
    # Windows PowerShell turns a native command's redirected stderr into error records, and this script runs with
    # $ErrorActionPreference = 'Stop', so the capture is taken with the preference relaxed for exactly this call.
    $previous = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $output = (& docker.exe info --format '{{.ServerVersion}}' 2>&1 | Out-String)
        $status = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
    }
    # The healthy case is the engine's own answer, not an exit code that may never have been set: a version line in
    # the output is the engine replying, and only its absence decides what to say. A preflight that refuses on a
    # healthy engine is worse than the raw error it replaced.
    if ($output -match '(?m)^\d+\.\d+') { return }
    $lowered = $output.ToLowerInvariant()
    $exited = if ($null -ne $status) { " (docker info exited with code $status)" } else { '' }
    if ($lowered -match 'npipe|dockerdesktoplinuxengine|cannot find the file') {
        throw 'Docker Desktop is not running. Start it, wait until it says Engine running, then run this again.'
    }
    if ($lowered -match 'wsl') {
        throw "Docker's WSL2 backend is down. Run wsl --shutdown, start Docker Desktop, wait for Engine running, then run this again."
    }
    throw "Docker is installed but its engine is not answering$exited. Start Docker Desktop and wait for Engine running, then run this again."
}
function Run([string]$Program, [string[]]$Arguments) {
    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Program exited with code $LASTEXITCODE." }
}
function Run-Captured([string]$Label, [string]$Program, [string[]]$Arguments) {
    # Keeps the full tool output so a failure names the real error instead of a bare exit code.
    $log = Join-Path $state "logs\$Label.log"
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $log) | Out-Null
    & $Program @Arguments 2>&1 | Tee-Object -FilePath $log | Out-Host
    if ($LASTEXITCODE -ne 0) {
        $tail = @(Get-Content -LiteralPath $log -Tail 30) -join [Environment]::NewLine
        throw "$Label failed: $Program exited with code $LASTEXITCODE.$([Environment]::NewLine)$tail"
    }
}
function Test-Port([int]$Port) {
    $tcp = New-Object System.Net.Sockets.TcpClient
    try {
        $pending = $tcp.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $pending.AsyncWaitHandle.WaitOne(500)) { return $false }
        $tcp.EndConnect($pending)
        return $true
    } catch { return $false } finally { $tcp.Dispose() }
}
function Find-FreeLoopbackPort([int]$First, [int]$Last) {
    for ($candidate = $First; $candidate -le $Last; $candidate++) {
        $listener = $null
        try {
            $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $candidate)
            $listener.ExclusiveAddressUse = $true
            $listener.Start()
            return $candidate
        } catch [System.Net.Sockets.SocketException] {
            # Another service owns this port; try the next one without touching it.
        } finally {
            if ($listener) { $listener.Stop() }
        }
    }
    throw "No free loopback port in range $First-$Last. Existing services were not stopped."
}
function Start-ServiceWindow([string]$Name, [string]$Directory, [string]$Command) {
    Write-Host "Starting $Name..."
    # All command strings below are fixed; the working directory is passed separately.
    $p = Start-Process -FilePath $env:ComSpec -ArgumentList @('/d', '/c', $Command) -WorkingDirectory $Directory -PassThru
    $children.Add($p)
    return $p
}
function Wait-Service([System.Diagnostics.Process]$Process, [int]$Port, [string]$Url = '') {
    for ($i = 0; $i -lt 90; $i++) {
        $Process.Refresh()
        if ($Process.HasExited) { throw "Service on port $Port exited before readiness. Check its console." }
        if (Test-Port $Port) {
            if ($Url -eq '') { return }
            try {
                $response = Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 3
                if ($response.StatusCode -eq 200) { return }
            } catch { }
        }
        Start-Sleep -Seconds 1
    }
    throw "Service on port $Port did not become ready. Check its console."
}
function Install-Once([string]$Directory, [string]$Marker, [string]$Program, [string[]]$Arguments) {
    if (Test-Path (Join-Path $Directory $Marker)) { return }
    Push-Location $Directory
    try {
        Run $Program $Arguments
        New-Item -ItemType File -Path $Marker -Force | Out-Null
    } finally { Pop-Location }
}
function Find-Adb {
    $cmd = Get-Command adb.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    foreach ($sdk in @($env:ANDROID_HOME, $env:ANDROID_SDK_ROOT, (Join-Path $env:LOCALAPPDATA 'Android\Sdk'))) {
        if ($sdk) {
            $candidate = Join-Path $sdk 'platform-tools\adb.exe'
            if (Test-Path $candidate) { return $candidate }
        }
    }
    return $null
}

try {
    $locked = $mutex.WaitOne(0)
    if (-not $locked) { throw 'An owner preview launcher is already running. Close it first.' }

    if (-not (Get-Command 'docker.exe' -ErrorAction SilentlyContinue)) {
        throw 'Docker is not installed, or docker.exe is not on PATH. Install Docker Desktop, open a new terminal, then run this again.'
    }
    Test-DockerEngine
    foreach ($tool in @('git.exe','php.exe','composer','node.exe','npm.cmd','firebase')) { Require-Tool $tool }
    # Refuse remote Docker contexts. Owner preview uses 3309; agent tests retain 3308.
    if ($env:DOCKER_HOST) { throw 'Unset DOCKER_HOST and select a local Docker Desktop context before using this launcher.' }
    $context = (& docker.exe context show).Trim()
    if ($LASTEXITCODE -ne 0 -or -not $context) { throw 'Cannot determine Docker context.' }
    $dockerContext = @((& docker.exe context inspect $context | ConvertFrom-Json))[0]
    if ($LASTEXITCODE -ne 0 -or $dockerContext.Endpoints.docker.Host -notmatch '^npipe://') {
        throw 'Docker must use a local Windows named-pipe context; remote Docker hosts are not allowed.'
    }
    foreach ($port in $ports) {
        if (Test-Port $port) { throw "Port $port is already occupied. No existing process or database was stopped. Close the conflicting local service only when safe." }
    }

    # Choose separate Firebase ports; never reuse an agent emulator on 9099.
    # Hub and logging ports are also isolated from the default emulator suite.
    $authPort = Find-FreeLoopbackPort 9199 9299
    $hubPort = Find-FreeLoopbackPort 4500 4549
    $loggerPort = Find-FreeLoopbackPort 4550 4599
    Write-Host "Owner Firebase ports: auth=$authPort, hub=$hubPort, logging=$loggerPort"
    
    # Export committed HEAD into an ignored local directory, not the active agent checkout.
    Push-Location $root
    try {
        $sha = (& git.exe rev-parse HEAD).Trim()
        if ($LASTEXITCODE -ne 0 -or $sha -notmatch '^[0-9a-f]{40}$') { throw 'Cannot identify committed HEAD.' }
        New-Item -ItemType Directory -Path $state -Force | Out-Null
        $snapshot = Join-Path $state $sha
        $archive = Join-Path $state "$sha.zip"
        if (-not (Test-Path (Join-Path $snapshot '.preview-export-complete'))) {
            if (Test-Path $snapshot) { throw "An incomplete preview snapshot exists at $snapshot. Rename it before retrying." }
            Run 'git.exe' @('archive','--format=zip','-o',$archive,$sha)
            Expand-Archive -LiteralPath $archive -DestinationPath $snapshot
            New-Item -ItemType File -Path (Join-Path $snapshot '.preview-export-complete') | Out-Null
            Remove-Item -LiteralPath $archive
        }
    } finally { Pop-Location }
    Write-Host "Preview commit: $sha"
    Write-Host "Isolated files: $snapshot"

    # Remove inherited application/provider overrides from this process only.
    # No real .env files or credentials are copied from the working checkout.
    Get-ChildItem Env: | Where-Object {
        $_.Name -match '^(APP_|DB_|MYSQL_|CACHE_|SESSION_|QUEUE_|MAIL_|BROADCAST_|FILESYSTEM_|LOG_|FIREBASE_|GOOGLE_|CUSTOMER_|ADMIN_IDENTITY_|VITE_|API_PROXY_|AWS_|REDIS_|DENTAL_MYSQL_TEST$)'
    } | ForEach-Object { Remove-Item -LiteralPath ('Env:' + $_.Name) }
    $keyPath = Join-Path $state 'app-key.txt'
    if (-not (Test-Path $keyPath)) {
        $bytes = New-Object byte[] 32
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        Set-Content -LiteralPath $keyPath -Encoding ASCII -NoNewline -Value ('base64:' + [Convert]::ToBase64String($bytes))
    }
    $key = (Get-Content -LiteralPath $keyPath -Raw).Trim()
    if ($key -notmatch '^base64:[A-Za-z0-9+/]{43}=$') { throw 'Invalid local preview key. Do not replace it if preview data exists.' }
    # A separate local DB account protects preview data from the agent's test credentials.
    $dbPasswordPath = Join-Path $state 'db-password.txt'
    if (-not (Test-Path $dbPasswordPath)) {
        $bytes = New-Object byte[] 32
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        Set-Content -LiteralPath $dbPasswordPath -Encoding ASCII -NoNewline -Value ([BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant())
    }
    $databasePassword = (Get-Content -LiteralPath $dbPasswordPath -Raw).Trim()
    if ($databasePassword -notmatch '^[0-9a-f]{64}$') { throw 'Invalid preview DB password. Do not replace it if preview data exists.' }
    $env:DENTAL_PREVIEW_DB_PASSWORD = $databasePassword
    $catalogRoot = Join-Path $state 'catalog-private'
    $settings = [ordered]@{
        APP_NAME='DentalShopPreview'; APP_ENV='testing'; APP_KEY=$key
        APP_DEBUG='false'; APP_URL='http://127.0.0.1:8000'; APP_LOCALE='ar'; APP_FALLBACK_LOCALE='ar'
        DB_CONNECTION='mysql'; DB_HOST='127.0.0.1'; DB_PORT='3309'; DB_DATABASE='dental_shop_test'
        DB_USERNAME='dental_preview'; DB_PASSWORD=$databasePassword; DB_URL=''; DB_SOCKET=''
        CACHE_STORE='file'; SESSION_DRIVER='array'; QUEUE_CONNECTION='database'; MAIL_MAILER='array'
        FILESYSTEM_DISK='local'; LOG_CHANNEL='single'; LOG_LEVEL='info'
        CATALOG_PRIVATE_ROOT=$catalogRoot; CATALOG_STORAGE_PROFILE=$project
        ADMIN_IDENTITY_ENABLED='true'; ADMIN_IDENTITY_OWNER_PREVIEW='true'; ADMIN_IDENTITY_ORIGIN='http://127.0.0.1:5174'
        CUSTOMER_IDENTITY_ENABLED='true'; CUSTOMER_WEB_ORIGIN='http://127.0.0.1:5175'
        # The one-click local sign-in, and only here: both endpoints answer 404 in
        # any environment other than local or testing.
        ADMIN_IDENTITY_DEV_LOGIN='true'; CUSTOMER_IDENTITY_DEV_LOGIN='true'
        CUSTOMER_IDENTITY_SECURE_COOKIES='true'; FIREBASE_PROJECT_ID=$firebaseProject
        FIREBASE_CREDENTIALS=''; FIREBASE_AUTH_EMULATOR_HOST="127.0.0.1:$authPort"
    }
    $backend = Join-Path $snapshot 'backend'
    $admin = Join-Path $snapshot 'admin-web'
    $customer = Join-Path $snapshot 'customer-web'
    $supplier = Join-Path $snapshot 'supplier-web'
    $mobile = Join-Path $snapshot 'customer-mobile'
    foreach ($name in $settings.Keys) { Set-Item -Path ("Env:" + $name) -Value $settings[$name] }
    $settings.GetEnumerator() | ForEach-Object { "$($_.Key)=$($_.Value)" } |
        Set-Content -LiteralPath (Join-Path $backend '.env.testing') -Encoding ASCII
    # The Vite servers inherit these overrides, never live Firebase configuration.
    $env:API_PROXY_TARGET='http://127.0.0.1:8000'
    # No VITE flag turns the admin workspace on any more: it renders for any signed-in
    # admin, and the old VITE_DEV_LOGIN was read by nothing after that change.
    $env:VITE_FIREBASE_API_KEY='demo-api-key'
    $env:VITE_FIREBASE_AUTH_DOMAIN='demo-dental-owner-preview.example.test'
    $env:VITE_FIREBASE_PROJECT_ID=$firebaseProject
    $env:VITE_FIREBASE_APP_ID='1:000000000000:web:synthetic'
    $env:VITE_FIREBASE_AUTH_EMULATOR="http://127.0.0.1:$authPort"

    Install-Once $backend '.preview-composer-ready' 'composer' @('install','--no-interaction','--prefer-dist')
    Install-Once $admin '.preview-npm-ready' 'npm.cmd' @('ci','--no-audit','--no-fund')
    Install-Once $customer '.preview-npm-ready' 'npm.cmd' @('ci','--no-audit','--no-fund')
    Install-Once $supplier '.preview-npm-ready' 'npm.cmd' @('ci','--no-audit','--no-fund')

    $compose = @('--context',$context,'compose','-p',$project,'-f',(Join-Path $snapshot 'compose.owner-preview.yml'))
    # Dedicated Docker project/volume; never touch the regular development or agent test database.
    if ($ResetDatabase) {
        # Only this preview's own volume is removed: its contents are synthetic demo
        # data, and a half-applied migration cannot be repaired in place.
        Write-Host 'Resetting the local preview database (synthetic data only)...'
        Run 'docker.exe' ($compose + @('down','-v','--remove-orphans'))
    }
    $dbStarted = $true
    Run 'docker.exe' ($compose + @('up','-d','--wait','testing'))
    Push-Location $backend
    try {
        Run 'php.exe' @('artisan','config:clear','--env=testing')
        try {
            Run-Captured 'migrate' 'php.exe' @('artisan','migrate','--env=testing','--force','--no-interaction','-v')
        } catch {
            $status = @(& php.exe artisan migrate:status --env=testing 2>&1 | ForEach-Object { "$_" })
            $statusTail = ($status | Select-Object -Last 15) -join [Environment]::NewLine
            $migrationLog = Join-Path $state 'logs\migrate.log'
            $remedy = ''
            if ($_.Exception.Message -match 'already exists') {
                $remedy = "$([Environment]::NewLine)One or more tables this migration creates are already in the preview database, which usually means an earlier attempt stopped before its migration row was written. The preview database holds synthetic demo data only, so it can be recreated: run .\START_LOCAL.bat -ResetDatabase."
            }
            throw "Database migration failed. The failing migration and the driver error are above; migrate:status follows.$remedy$([Environment]::NewLine)Full migration log: $migrationLog$([Environment]::NewLine)$($_.Exception.Message)$([Environment]::NewLine)$statusTail"
        }
        Run 'php.exe' @('artisan','catalog:bind-private-storage','--env=testing','--no-interaction')
        # A fresh preview database holds identity and settings only, so the shop
        # would be empty. Idempotent: a second run adds nothing.
        # The seed draws a placeholder photograph per product with GD, and composer does
        # not require the extension, so without this check the seed stops partway through
        # with a driver error instead of a sentence a person can act on.
        # Only the last line is the answer: 2>&1 also collects startup warnings, and a
        # machine that has GD but prints one would otherwise be told it does not.
        $gd = @(& php.exe -r "echo extension_loaded('gd') ? 'yes' : 'no';" 2>&1) | Where-Object { "$_".Trim() -ne '' } | Select-Object -Last 1
        if ("$gd" -notmatch 'yes') {
            throw "This PHP has no GD extension, and the preview catalogue draws its placeholder product images with it. Add extension=gd to the php.ini that php.exe uses (php --ini names the file), open a new terminal, and run .\START_LOCAL.bat again. Migrations and the seed are idempotent, so rerunning loses nothing."
        }
        Run 'php.exe' @('artisan','catalog:seed-preview','--env=testing','--no-interaction')
        & (Join-Path $PSScriptRoot 'migrate-owner-catalog-storage.ps1') -SnapshotsRoot $state -StableRoot $catalogRoot
        # Check via Laravel/PDO, avoiding Windows native-command SQL quoting and
        # passwords on the mysql command line. The helper is read-only and
        # refuses any profile other than this isolated owner preview.
        & php.exe (Join-Path $snapshot 'scripts/owner-preview-status.php')
        $ownerStatus = $LASTEXITCODE
        if ($ownerStatus -eq 10) {
            Write-Host 'First run: create a synthetic owner account using the existing secure interactive command. Use a NEW local-only password.'
            Run 'php.exe' @('artisan','identity:bootstrap-owner','--env=testing')
            Run 'php.exe' @((Join-Path $snapshot 'scripts/owner-preview-status.php'))
        } elseif ($ownerStatus -ne 0) {
            throw "Cannot inspect synthetic owner provisioning (status $ownerStatus). Existing data was preserved."
        }
        # The count workspace is staff-only: the owner account is refused on every
        # F06 operation, so the preview needs an Inventory maker and a Stock checker.
        & php.exe artisan identity:bootstrap-preview-staff --check --env=testing | Out-Host
        if ($LASTEXITCODE -eq 2) {
            Write-Host 'First run: create the two synthetic preview staff accounts used by the count workspace. Use a NEW local-only password.'
            Run 'php.exe' @('artisan','identity:bootstrap-preview-staff','--env=testing')
        } elseif ($LASTEXITCODE -ne 0) {
            throw "Cannot inspect the synthetic preview staff accounts (status $LASTEXITCODE). Existing data was preserved."
        }
        if ($ResetOwner) {
            # One command replaces the seeded owner in the same environment the
            # preview runs, so nobody has to know which environment or which
            # database the reset needs. The local sign-in needs no password.
            Write-Host 'Resetting the synthetic preview owner...'
            $resetLog = Join-Path $state 'logs\reset-owner.log'
            New-Item -ItemType Directory -Force -Path (Split-Path -Parent $resetLog) | Out-Null
            $resetOutput = @(& php.exe artisan identity:reset-owner --env=testing --unattended 2>&1 | ForEach-Object { "$_" })
            $resetOutput | Tee-Object -FilePath $resetLog | Out-Host
            if ($LASTEXITCODE -ne 0) { throw "Owner reset failed (exit $LASTEXITCODE). The output above names the reason." }
            $resetLine = @($resetOutput | Where-Object { $_ -match 'Sign in as (\S+) with the one-click' }) | Select-Object -First 1
            if (-not $resetLine -or $resetLine -notmatch 'Sign in as (\S+) with the one-click') {
                throw 'Owner reset ran but printed no username. Inspect ' + $resetLog + '.'
            }
            $ownerUsername = $Matches[1]
            Write-Host "Owner reset: sign in as $ownerUsername with the one-click button (no password)." -ForegroundColor Green
        }
    } finally { Pop-Location }

    # A per-snapshot config avoids changing the agent's firebase.json.
    $firebaseConfig = @{
        emulators = @{
            auth = @{ host = '127.0.0.1'; port = $authPort }
            hub = @{ host = '127.0.0.1'; port = $hubPort }
            logging = @{ host = '127.0.0.1'; port = $loggerPort }
            ui = @{ enabled = $false }
        }
    }
    $firebaseConfig | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath (Join-Path $snapshot '.preview-firebase.json') -Encoding ASCII
    # Recheck immediately before startup; do not connect to any newly occupied port.
    foreach ($port in @($authPort,$hubPort,$loggerPort)) {
        if (Test-Port $port) { throw "Selected Firebase port $port became occupied. Restart the launcher to select new ports." }
    }
    $firebaseExport = Join-Path $state 'firebase-auth'
    $firebaseCommand = 'firebase emulators:start --only auth --project demo-dental-owner-preview --config .preview-firebase.json'
    if (Test-Path (Join-Path $firebaseExport 'firebase-export-metadata.json')) {
        $firebaseCommand += ' --import ..\firebase-auth'
    }
    $firebase = Start-ServiceWindow 'Firebase Auth Emulator' $snapshot $firebaseCommand
    Wait-Service $firebase $authPort
    $emulatorReady = $true

    $api = Start-ServiceWindow 'Laravel API' $backend 'php artisan serve --env=testing --host=127.0.0.1 --port=8000 --tries=1 --no-reload'
    Wait-Service $api 8000 'http://127.0.0.1:8000/up'
    $adminProcess = Start-ServiceWindow 'Admin Web' $admin 'npm run dev -- --host 127.0.0.1 --port 5174 --strictPort'
    Wait-Service $adminProcess 5174 'http://127.0.0.1:5174/'
    $customerProcess = Start-ServiceWindow 'Customer Web' $customer 'npm run dev -- --host 127.0.0.1 --port 5175 --strictPort'
    Wait-Service $customerProcess 5175 'http://127.0.0.1:5175/'
    $supplierProcess = Start-ServiceWindow 'Supplier Web' $supplier 'npm run dev -- --host 127.0.0.1 --port 5176 --strictPort'
    Wait-Service $supplierProcess 5176 'http://127.0.0.1:5176/'

    Write-Host ''
    Write-Host 'LOCAL SYNTHETIC PREVIEW - not a release or integration test' -ForegroundColor Green
    Write-Host 'Admin:    http://127.0.0.1:5174'
    Write-Host 'Customer: http://127.0.0.1:5175'
    Write-Host 'Supplier: http://127.0.0.1:5176'
    Write-Host 'API:      http://127.0.0.1:8000/up'
    Write-Host "Firebase: http://127.0.0.1:$authPort (local emulator only)"
    Write-Host 'One-click local sign-in (no password): http://127.0.0.1:8000/api/v1/dev/login'
    if ($ownerUsername) { Write-Host "Owner account: $ownerUsername (created by .\START_LOCAL.bat -ResetOwner)" }
    Start-Process 'http://127.0.0.1:8000/api/v1/dev/login'

    # Attempt a debug run only on a single already-running Android emulator.
    # Never start/modify a physical phone, or expose the API to the LAN.
    if (-not $SkipMobile) {
        try {
            Require-Tool 'flutter'
            $adb = Find-Adb
            if (-not $adb) { throw 'adb.exe not found in PATH or Android SDK.' }
            $devices = @(& $adb devices | ForEach-Object {
                if ($_ -match '^(emulator-[0-9]+)\s+device\s*$') { $Matches[1] }
            })
            if ($LASTEXITCODE -ne 0 -or $devices.Count -ne 1) { throw 'Start exactly one Android emulator, then rerun the launcher for mobile.' }
            $device = $devices[0]
            # Do not replace a pre-existing ADB reverse mapping.
            $existing = @(& $adb -s $device reverse --list)
            if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect ADB reverse mappings.' }
            foreach ($port in @(8000,$authPort)) {
                $mapping = @($existing | Where-Object { $_ -match "\s+tcp:$port\s+" })
                if ($mapping.Count -gt 0) { throw "Android reverse port $port already mapped; leaving it untouched." }
            }
            foreach ($port in @(8000,$authPort)) {
                Run $adb @('-s',$device,'reverse','--no-rebind',"tcp:$port","tcp:$port")
                $reverseAdded.Add("tcp:$port")
            }
            # Keep Flutter's cache and Kotlin paths on the checkout drive.
            $env:PUB_CACHE = Join-Path $state 'pub-cache'
            Install-Once $mobile '.preview-flutter-ready' 'flutter' @('pub','get','--enforce-lockfile')
            $mobileCommand = "flutter run -d $device --debug --dart-define=FIREBASE_AUTH_EMULATOR_HOST=127.0.0.1:$authPort --dart-define=FIREBASE_AUTH_EMULATOR_PROJECT=demo-dental-owner-preview --dart-define=CUSTOMER_API_BASE_URL=http://127.0.0.1:8000/api/v1 --dart-define=CUSTOMER_USE_FAKE_DATA=false"
            $null = Start-ServiceWindow 'Flutter Android debug' $mobile $mobileCommand
            Write-Host 'Android debug launch requested. Native startup and authentication must be verified manually.'
        } catch {
            Write-Warning "Mobile not started: $($_.Exception.Message) Web and API preview remain available."
        }
    }
    Write-Host ''
    Write-Host 'Use synthetic accounts only. Enroll the owner with the existing TOTP flow.'
    Write-Host 'Count workspace: sign in as preview.inventory to make a count and preview.checker to review, adjust and close it.'
    Write-Host 'For customer verification use the Auth Emulator verification link in its console, never real email.'
    Write-Host 'Press ENTER here to stop only this preview and save emulator state.'
    [void](Read-Host)
} catch {
    Write-Host "Preview error: $($_.Exception.Message)" -ForegroundColor Red
    $exitCode = 1
} finally {
    if ($emulatorReady) {
        try {
            Push-Location $snapshot
            try { Run 'firebase' @('emulators:export','..\firebase-auth','--project',$firebaseProject,'--config','.preview-firebase.json','--force') } finally { Pop-Location }
        } catch { Write-Warning 'Could not export Auth Emulator state. Existing SQL data was preserved.' }
    }
    # Stop only processes created by this launcher, never arbitrary port owners.
    for ($i = $children.Count - 1; $i -ge 0; $i--) {
        try {
            $p = $children[$i]
            $p.Refresh()
            if (-not $p.HasExited) { & taskkill.exe /PID $p.Id /T /F | Out-Host }
        } catch { Write-Warning 'A preview process could not be stopped; inspect its console.' }
    }
    if ($adb -and $device) {
        foreach ($mapping in $reverseAdded) {
            try { & $adb -s $device reverse --remove $mapping | Out-Host } catch { }
        }
    }
    if ($dbStarted) {
        try { Run 'docker.exe' ($compose + @('stop','testing')) } catch { Write-Warning 'Preview MySQL could not be stopped. Its volume was not deleted.' }
    }
    if ($locked) { $mutex.ReleaseMutex() }
    $mutex.Dispose()
}
exit $exitCode
