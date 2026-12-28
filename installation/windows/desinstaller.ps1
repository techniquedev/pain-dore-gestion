<#
    Le Pain Doré : retire l'application de ce poste Windows (raccourcis, et au choix sa session et son cache).
    Ne touche ni aux données de l'application en ligne, ni au navigateur personnel.
#>
$ErrorActionPreference = 'Stop'
$NomApp = 'Le Pain Doré'
$Dossier = Join-Path $env:LOCALAPPDATA 'PainDore'
$Profil = Join-Path $Dossier 'Navigateur'

try {
    Write-Host ''
    Write-Host "=== Désinstallation de $NomApp ===" -ForegroundColor Cyan

    $ouverts = @(Get-CimInstance Win32_Process -Filter "Name='msedge.exe' OR Name='chrome.exe'" |
        Where-Object { $_.CommandLine -and $_.CommandLine.Contains($Profil) })
    if ($ouverts.Count -gt 0) {
        Write-Host "Fermeture de la fenêtre $NomApp."
        $ouverts | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
        Start-Sleep -Seconds 2
    }

    $raccourcis = @(
        (Join-Path ([Environment]::GetFolderPath('Desktop')) "$NomApp.lnk"),
        (Join-Path ([Environment]::GetFolderPath('Startup')) "$NomApp.lnk")
    )
    foreach ($r in $raccourcis) {
        if (Test-Path -LiteralPath $r) { Remove-Item -LiteralPath $r -Force; Write-Host "Retiré : $r" }
    }
    $menu = Join-Path ([Environment]::GetFolderPath('Programs')) $NomApp
    if (Test-Path -LiteralPath $menu) { Remove-Item -LiteralPath $menu -Recurse -Force; Write-Host "Retiré : $menu" }

    if (Test-Path -LiteralPath $Dossier) {
        $reponse = (Read-Host 'Effacer aussi la session et le cache de l''application sur ce poste ? [O/N] (Entrée = O)').Trim().ToLower()
        if ($reponse -in @('', 'o', 'oui', 'y')) {
            Remove-Item -LiteralPath $Dossier -Recurse -Force -ErrorAction SilentlyContinue
            Write-Host "Retiré : $Dossier"
        }
    }

    Write-Host ''
    Write-Host 'Désinstallation terminée.' -ForegroundColor Green
} catch {
    Write-Host "ÉCHEC : $($_.Exception.Message)" -ForegroundColor Red
}
Write-Host ''
Read-Host 'Appuyer sur Entrée pour fermer'
