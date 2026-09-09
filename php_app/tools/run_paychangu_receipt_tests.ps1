# Guarded operator launcher for receipt-ingestion fixtures. No production or provider access.
$ErrorActionPreference = 'Stop'
$exitCode = 0
$activeStage = 'launcher setup'
$passwordPointer = [IntPtr]::Zero
$securePassword = $null

try {
    Write-Output 'Uthenga PayChangu receipt test launcher D2.4D.1E v2'
    $toolDirectory = Split-Path -Parent $MyInvocation.MyCommand.Path
    $repositoryRoot = (Resolve-Path -LiteralPath (Join-Path $toolDirectory '..\..')).Path
    $phpBinary = if ([string]::IsNullOrWhiteSpace($env:UTHENGA_TEST_PHP_BINARY)) {
        'C:\xampp\php\php.exe'
    } else {
        $env:UTHENGA_TEST_PHP_BINARY
    }
    if (-not (Test-Path -LiteralPath $phpBinary -PathType Leaf)) {
        throw 'Configured PHP binary is unavailable.'
    }

    $env:UTHENGA_ENV = 'test'
    $env:UTHENGA_TEST_DB_HOST = '127.0.0.1'
    $env:UTHENGA_TEST_DB_PORT = '3306'
    $env:UTHENGA_TEST_DB_NAME = 'uthenga_financial_test'
    $env:UTHENGA_TEST_DB_USER = 'uthenga_test_user'

    $securePassword = Read-Host 'Enter test database password' -AsSecureString
    $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
    $env:UTHENGA_TEST_DB_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)

    $stages = @(
        @{ Name = 'preflight'; Path = (Join-Path $repositoryRoot 'php_app\tools\financial_test_preflight.php') },
        # The reset tool itself inventories first, then accepts RESET from this
        # same operator console. Do not bypass that confirmation here.
        @{ Name = 'reset'; Path = (Join-Path $repositoryRoot 'php_app\tools\financial_test_reset.php') },
        @{ Name = 'bootstrap'; Path = (Join-Path $repositoryRoot 'php_app\tools\financial_test_bootstrap.php') },
        @{ Name = 'receipt scenarios'; Path = (Join-Path $repositoryRoot 'php_app\tools\paychangu_receipt_ingestion_scenarios.php') }
    )
    foreach ($stage in $stages) {
        $activeStage = $stage.Name
        if (-not (Test-Path -LiteralPath $stage.Path -PathType Leaf)) {
            throw 'Required guarded test script is unavailable.'
        }
        if ($stage.ContainsKey('Arguments')) { & $phpBinary $stage.Path @($stage.Arguments) }
        else { & $phpBinary $stage.Path }
        if ($LASTEXITCODE -ne 0) {
            $exitCode = [int]$LASTEXITCODE
            Write-Output "FAIL $activeStage (exit $exitCode)"
            break
        }
        Write-Output "PASS $activeStage"
    }
}
catch {
    if ($exitCode -eq 0) { $exitCode = 1 }
    Write-Output "FAIL $activeStage (exit $exitCode)"
}
finally {
    if ($passwordPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    }
    if ($null -ne $securePassword) {
        $securePassword.Dispose()
    }
    Remove-Item Env:UTHENGA_TEST_DB_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:UTHENGA_TEST_DB_HOST -ErrorAction SilentlyContinue
    Remove-Item Env:UTHENGA_TEST_DB_PORT -ErrorAction SilentlyContinue
    Remove-Item Env:UTHENGA_TEST_DB_NAME -ErrorAction SilentlyContinue
    Remove-Item Env:UTHENGA_TEST_DB_USER -ErrorAction SilentlyContinue
    Remove-Item Env:UTHENGA_ENV -ErrorAction SilentlyContinue
}

exit $exitCode
