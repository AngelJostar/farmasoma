param()
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$runtimeFile = Join-Path $projectRoot 'storage\app\private\whatsapp-runtime.json'
$routerPath = Join-Path $projectRoot 'webhook-server.php'
$cloudflarePath = Join-Path $projectRoot '.local-tools\cloudflared.exe'
$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if ($phpCommand) { $phpPath = $phpCommand.Source } else {
    $laragonPhpRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot '..\..\bin\php'))
    $phpPath = Get-ChildItem -LiteralPath $laragonPhpRoot -Recurse -Filter php.exe | Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (-not $phpPath -or -not (Test-Path -LiteralPath $cloudflarePath)) { throw 'Se necesitan PHP de Laragon y .local-tools\cloudflared.exe.' }
$runtime = if (Test-Path -LiteralPath $runtimeFile) { Get-Content -LiteralPath $runtimeFile -Raw | ConvertFrom-Json } else { $null }

$listener = Get-NetTCPConnection -LocalPort 4174 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if ($listener) {
    $gatewayProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $($listener.OwningProcess)"
    if ($gatewayProcess.Name -ne 'php.exe' -or -not $gatewayProcess.CommandLine.Contains($routerPath)) { throw 'El puerto 4174 pertenece a otro proceso. No se modifico ese proceso.' }
    $gatewayProcessId = $listener.OwningProcess
} else {
    $gatewayProcess = Start-Process -FilePath $phpPath -ArgumentList '-d','display_errors=0','-d','expose_php=0','-d','max_input_time=15','-d','max_execution_time=20','-S','127.0.0.1:4174',$routerPath -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $projectRoot 'storage\logs\webhook-output.log') -RedirectStandardError (Join-Path $projectRoot 'storage\logs\webhook-server.log') -PassThru
    $gatewayProcessId = $gatewayProcess.Id
}

$tunnelProcess = if ($runtime -and $runtime.tunnel_pid) { Get-CimInstance Win32_Process -Filter "ProcessId = $($runtime.tunnel_pid)" } else { $null }
$reuse = $tunnelProcess -and $tunnelProcess.Name -eq 'cloudflared.exe' -and $tunnelProcess.ExecutablePath -eq $cloudflarePath -and $tunnelProcess.CommandLine.Contains('http://127.0.0.1:4174') -and $runtime.url -match '^https://[a-z0-9-]+\.trycloudflare\.com$'
if ($reuse) {
    $publicUrl = $runtime.url
    $tunnelProcessId = $runtime.tunnel_pid
} else {
    $tunnelLog = Join-Path $projectRoot 'storage\logs\cloudflared.log'
    $tunnelProcess = Start-Process -FilePath $cloudflarePath -ArgumentList 'tunnel','--no-autoupdate','--url','http://127.0.0.1:4174' -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $projectRoot 'storage\logs\cloudflared-output.log') -RedirectStandardError $tunnelLog -PassThru
    $tunnelProcessId = $tunnelProcess.Id
    $publicUrl = $null
    foreach ($attempt in 1..45) {
        Start-Sleep -Seconds 1
        if (Test-Path -LiteralPath $tunnelLog) {
            $tunnelText = Get-Content -LiteralPath $tunnelLog -Raw
            if ($tunnelText -match 'https://[a-z0-9-]+\.trycloudflare\.com') { $publicUrl = $Matches[0]; break }
        }
        if ($tunnelProcess.HasExited) { throw 'Cloudflare no pudo iniciar el tunel. Revisa storage/logs/cloudflared.log.' }
    }
    if (-not $publicUrl) { throw 'No se recibio una URL del tunel. Revisa storage/logs/cloudflared.log.' }
}

$utf8 = New-Object System.Text.UTF8Encoding($false)
$envFile = Join-Path $projectRoot '.env'
$environment = [IO.File]::ReadAllText($envFile)
if ([regex]::IsMatch($environment,'(?m)^PUBLIC_BASE_URL=')) { $environment = [regex]::Replace($environment,'(?m)^PUBLIC_BASE_URL=.*$',('PUBLIC_BASE_URL='+$publicUrl)) } else { $environment += "`nPUBLIC_BASE_URL=$publicUrl`n" }
[IO.File]::WriteAllText($envFile,$environment,$utf8)
& $phpPath (Join-Path $projectRoot 'artisan') config:clear | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'No se pudo actualizar la configuracion de Laravel.' }
$tokenMatch = [regex]::Match($environment,'(?m)^WHATSAPP_VERIFY_TOKEN=(.*)$')
if (-not $tokenMatch.Success) { throw 'No se encontro el token de verificacion.' }
$verifyToken = $tokenMatch.Groups[1].Value.Trim().Trim('"').Trim("'")
$privateDetails = "FARMASOMA - CONEXION WHATSAPP LARAVEL`r`n`r`nURL de devolucion de llamada:`r`n$publicUrl/api/webhooks/whatsapp`r`n`r`nToken de verificacion (el mismo de la version anterior):`r`n$verifyToken`r`n`r`nGuardar en la app de Meta existente. Confirmar messages suscrito.`r`nNo compartir este archivo ni publicarlo.`r`nLa URL temporal deja de funcionar al detener el tunel.`r`n"
[IO.File]::WriteAllText((Join-Path $projectRoot '.env.webhook.txt'),$privateDetails,$utf8)
@{ gateway_pid=$gatewayProcessId; tunnel_pid=$tunnelProcessId; url=$publicUrl; started_at=[DateTime]::UtcNow.ToString('o') } | ConvertTo-Json | ForEach-Object { [IO.File]::WriteAllText($runtimeFile,$_,$utf8) }
Write-Output ('WEBHOOK_URL='+$publicUrl+'/api/webhooks/whatsapp')
Write-Output 'Credenciales conservadas. Detalles privados en .env.webhook.txt.'
if ($reuse) { Write-Output 'Se conservo el tunel que ya estaba activo.' } else { Write-Output 'Nuevo tunel temporal: actualiza esta URL en Meta.' }

& (Join-Path $PSScriptRoot 'start-conversation-agent.ps1')
