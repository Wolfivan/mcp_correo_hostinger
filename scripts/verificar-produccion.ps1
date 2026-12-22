<#
.SYNOPSIS
  Puertas de calidad y seguridad que deben pasar antes de fusionar en main.

.DESCRIPTION
  Corre en el PC de desarrollo (Windows + Docker Desktop), desde la raíz del repo:
      powershell -ExecutionPolicy Bypass -File scripts\verificar-produccion.ps1

  Usa la instancia de SonarQube que ya existe (VittalMind). NO levanta otra.
  El token de Sonar se lee en el momento desde el archivo de credenciales de
  VittalMind y nunca se copia a este repositorio.

  Deja un informe en reportes\<fecha>\ y termina con código 1 si algo bloquea.
#>
[CmdletBinding()]
param(
  [string]$SonarEnvPath = $(if ($env:SONAR_ENV_PATH) { $env:SONAR_ENV_PATH } else { (Join-Path $env:USERPROFILE "Documents\GitHub\VittalMind\.env.sonar") }),
  [string]$SonarUrl     = "http://localhost:9000",
  [string]$SonarNetwork = "vittalmind_default",
  [string]$ProjectKey   = "mcp-correo-hostinger",
  [switch]$SinZap
)

$ErrorActionPreference = "Stop"
$repo    = (Get-Location).Path
$fecha   = Get-Date -Format "yyyy-MM-dd_HHmmss"
$reporte = Join-Path $repo "reportes\$fecha"
New-Item -ItemType Directory -Force -Path $reporte | Out-Null
$resultados = [ordered]@{}

function Paso($nombre, [scriptblock]$accion, [bool]$bloquea = $true) {
  Write-Host "`n=== $nombre ===" -ForegroundColor Cyan
  $log = Join-Path $reporte (($nombre -replace '[^\w]+', '_') + ".log")
  $global:LASTEXITCODE = 0
  $exito = $true
  # Docker escribe su progreso por stderr; con "Stop", PowerShell 5.1 lo tomaría como error y cortaría el script.
  $ErrorActionPreference = "Continue"
  try { & $accion *>&1 | ForEach-Object { "$_" } | Tee-Object -FilePath $log | Out-Host }
  catch { $exito = $false; "ERROR: $_" | Tee-Object -FilePath $log -Append | Out-Host }
  $ok = ($exito -and $LASTEXITCODE -eq 0)
  $estado = if ($ok) { "OK" } elseif ($bloquea) { "FALLA" } else { "AVISO" }
  $resultados[$nombre] = $estado
  Write-Host "--> $estado" -ForegroundColor $(if ($ok) { "Green" } elseif ($bloquea) { "Red" } else { "Yellow" })
  $global:LASTEXITCODE = 0
}

# 1. Pruebas (PHPUnit) -------------------------------------------------------
if (Test-Path "$repo\composer.json") {
  Paso "1 Pruebas PHPUnit" {
    docker run --rm -v "${repo}:/app" -w /app composer:2 install --no-interaction --prefer-dist
    if ($LASTEXITCODE -ne 0) { return }
    docker build -q -t mcp-correo-pruebas docker/pruebas
    if ($LASTEXITCODE -ne 0) { return }
    # Se monta en /repo, la misma ruta que usa el escáner de Sonar, para que encuentre la cobertura.
    docker run --rm --user root -v "${repo}:/repo" -w /repo mcp-correo-pruebas `
      vendor/bin/phpunit --log-junit reportes/cobertura/junit.xml --coverage-clover reportes/cobertura/clover.xml
  }
  Paso "1b Estilo PSR-12" {
    docker run --rm -v "${repo}:/repo:ro" -w /repo mcp-correo-pruebas phpcs -n -q
  }
  Paso "1c PHPStan nivel 6" {
    docker run --rm -v "${repo}:/repo:ro" -w /repo mcp-correo-pruebas phpstan analyse --no-progress --memory-limit=1G
  }
} else { $resultados["1 Pruebas PHPUnit"] = "SIN CODIGO AUN" }

# 2. Secretos en todo el historial (Gitleaks) ---------------------------------
Paso "2 Secretos Gitleaks" {
  docker run --rm -v "${repo}:/repo:ro" zricethezav/gitleaks:v8.28.0 `
    detect --source=/repo --config=/repo/.gitleaks.toml --redact --exit-code 1
}

# 3. SAST con reglas OWASP Top 10 (Semgrep) -----------------------------------
Paso "3 SAST Semgrep OWASP" {
  docker run --rm -e SEMGREP_SEND_METRICS=off -v "${repo}:/repo:ro" semgrep/semgrep:latest `
    semgrep scan --metrics=off --config=p/php --config=p/owasp-top-ten --config=p/secrets `
    --severity=ERROR --error --exclude=vendor --exclude=reportes /repo
}

# 4. Dependencias vulnerables (OSV + Trivy) -----------------------------------
if (Test-Path "$repo\composer.lock") {
  Paso "4a Dependencias OSV" {
    docker run --rm -v "${repo}:/repo:ro" ghcr.io/google/osv-scanner:v2.2.3 scan source --lockfile=/repo/composer.lock
  } $false
}
Paso "4b Dependencias y configuracion Trivy" {
  docker run --rm -v "${repo}:/repo:ro" -v trivy-cache:/root/.cache/trivy aquasec/trivy:0.66.0 `
    fs --scanners vuln,secret,misconfig --exit-code 1 --severity CRITICAL,HIGH --skip-dirs "**/vendor" /repo
}

# 5. SonarQube (instancia existente de VittalMind) ----------------------------
Paso "5 SonarQube Quality Gate" {
  $estado = (Invoke-RestMethod "$SonarUrl/api/system/status").status
  if ($estado -ne "UP") { Write-Host "Sonar no está UP ($estado). Levántalo desde el repo de VittalMind."; $global:LASTEXITCODE = 1; return }
  if (-not (Test-Path $SonarEnvPath)) { Write-Host "No encuentro $SonarEnvPath"; $global:LASTEXITCODE = 1; return }
  $token = ((Get-Content $SonarEnvPath | Where-Object { $_ -match '^\s*SONAR_TOKEN\s*=' }) -split '=', 2)[1].Trim()
  $h = @{ Authorization = "Basic " + [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("${token}:")) }
  if (-not (Invoke-RestMethod "$SonarUrl/api/authentication/validate" -Headers $h).valid) {
    Write-Host "El token de Sonar no es válido. Ver docs\sonar-compartido-otro-proyecto.md de VittalMind."; $global:LASTEXITCODE = 1; return
  }
  docker run --rm --network $SonarNetwork -e SONAR_HOST_URL=http://sonarqube:9000 -e SONAR_TOKEN=$token `
    -v "${repo}:/repo" -w /repo sonarsource/sonar-scanner-cli:11 `
    "-Dsonar.projectBaseDir=/repo" "-Dsonar.working.directory=/tmp/scannerwork" "-Dsonar.qualitygate.wait=true"
  # Sin comillas, PowerShell parte los -D; si el análisis no corre, el Quality Gate que responde Sonar es el anterior.
  if ($LASTEXITCODE -ne 0) { Write-Host "El análisis de Sonar no terminó bien."; return }
  $gate = (Invoke-RestMethod "$SonarUrl/api/qualitygates/project_status?projectKey=$ProjectKey" -Headers $h).projectStatus.status
  Write-Host "Quality Gate: $gate"
  if ($gate -ne "OK") { $global:LASTEXITCODE = 1 } else { $global:LASTEXITCODE = 0 }
}

# 6. Prueba dinámica real con OWASP ZAP ---------------------------------------
# Levanta el conector en contenedores de prueba (con buzón de prueba, nunca el real).
if (-not $SinZap -and (Test-Path "$repo\docker-compose.pruebas.yml")) {
  Paso "6 DAST OWASP ZAP" {
    docker compose -f docker-compose.pruebas.yml up -d --build
    $codigo = $LASTEXITCODE
    if ($codigo -eq 0) {
      $variables = docker compose -f docker-compose.pruebas.yml exec -T conector php /pruebas/sembrar.php
      $codigo = $LASTEXITCODE
    }
    if ($codigo -eq 0) {
      # ZAP no reemplaza variables en todas las secciones del plan, así que se rellena aquí.
      $plan = [IO.File]::ReadAllText("$repo\docker\pruebas\zap.yaml")
      $variables | Where-Object { $_ -match '^ZAP_[A-Z]+=' } | ForEach-Object {
        $clave, $valor = $_ -split '=', 2
        $plan = $plan.Replace('${' + $clave + '}', $valor)
      }
      [IO.File]::WriteAllText("$reporte\plan.yaml", $plan)
      docker run --rm --network mcp-correo-pruebas -v "${reporte}:/zap/wrk:rw" `
        ghcr.io/zaproxy/zaproxy:stable `
        zap.sh -cmd -autorun /zap/wrk/plan.yaml | Tee-Object -Variable salidaZap
      $codigo = $LASTEXITCODE
      # Si una petición de partida no dio lo esperado, ZAP escaneó sin sesión o sin token: no vale.
      if ($salidaZap -match "Difference in response code") { $codigo = 1 }
    }
    if ($codigo -eq 0 -and -not (Test-Path "$reporte\zap.json")) { Write-Host "ZAP no dejó informe."; $codigo = 1 }
    if ($codigo -eq 0) {
      # Se revisa el informe directamente: el código de salida de ZAP puede ser 0 aunque haya un hallazgo medio.
      $graves = @(([IO.File]::ReadAllText("$reporte\zap.json") | ConvertFrom-Json).site.alerts | Where-Object { [int]$_.riskcode -ge 2 })
      $graves | ForEach-Object { Write-Host "ZAP: $($_.riskdesc) $($_.alert)" }
      if ($graves.Count -gt 0) { $codigo = 1 }
    }
    docker compose -f docker-compose.pruebas.yml down
    $global:LASTEXITCODE = $codigo
  }
} else { $resultados["6 DAST OWASP ZAP"] = "PENDIENTE (sin docker-compose.pruebas.yml)" }

# Resumen ---------------------------------------------------------------------
Write-Host "`n=== Resumen ($reporte) ===" -ForegroundColor Cyan
$resultados.GetEnumerator() | ForEach-Object { "{0,-40} {1}" -f $_.Key, $_.Value } | Tee-Object -FilePath (Join-Path $reporte "resumen.txt")
if ($resultados.Values -contains "FALLA") { Write-Host "NO se puede fusionar en main." -ForegroundColor Red; exit 1 }
Write-Host "Todas las puertas bloqueantes pasaron." -ForegroundColor Green
exit 0
