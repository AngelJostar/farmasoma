param()
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$artisanPath = Join-Path $projectRoot 'artisan'
$runtimePath = Join-Path $projectRoot 'storage\app\private\conversation-agent-runtime.json'
$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if ($phpCommand) { $phpPath = $phpCommand.Source } else {
    $laragonPhpRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot '..\..\bin\php'))
    $phpPath = Get-ChildItem -LiteralPath $laragonPhpRoot -Recurse -Filter php.exe | Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if (-not $phpPath) { throw 'No se encontro PHP de Laragon.' }
$existing = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object {
    $_.CommandLine -and $_.CommandLine.Contains($artisanPath) -and
    $_.CommandLine.Contains('queue:work database') -and $_.CommandLine.Contains('--queue=ai-replies')
} | Select-Object -First 1
if ($existing) {
    Write-Output 'El agente de conversaciones ya esta en ejecucion.'
    exit 0
}
$worker = Start-Process -FilePath $phpPath -ArgumentList '-d','display_errors=0','-d','expose_php=0',('"'+$artisanPath+'"'),'queue:work','database','--queue=ai-replies','--sleep=2','--tries=1','--timeout=75','--no-interaction' -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $projectRoot 'storage\logs\conversation-agent-output.log') -RedirectStandardError (Join-Path $projectRoot 'storage\logs\conversation-agent-error.log') -PassThru
Start-Sleep -Seconds 1
$worker.Refresh()
if ($worker.HasExited) { throw 'No se pudo iniciar el agente. Revisa el registro privado del servidor.' }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$runtime = @{ pid=$worker.Id; started_at=[DateTime]::UtcNow.ToString('o'); queue='ai-replies' } | ConvertTo-Json
[IO.File]::WriteAllText($runtimePath, $runtime, $utf8)
Write-Output 'Agente de conversaciones iniciado para los mensajes nuevos en modo automatico.'
