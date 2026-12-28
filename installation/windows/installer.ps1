<#
    Le Pain Doré : installation d'un poste Windows, mode en ligne.

    Crée les raccourcis « Le Pain Doré » (bureau, menu Démarrer, et au choix ouverture de session) qui ouvrent
    l'application dans une fenêtre dédiée de Microsoft Edge (ou Google Chrome), avec un profil propre à
    l'application. Sans droits administrateur : l'installation vaut pour l'utilisateur Windows connecté.

    Paramètres (facultatifs, sinon les questions sont posées) :
      -Adresse            adresse de l'application (par défaut https://paindore.horygin.com)
      -ImpressionDirecte  Oui | Non  ticket imprimé sans fenêtre, sur l'imprimante par défaut (postes de caisse)
      -Demarrage          Oui | Non  ouvrir l'application à l'ouverture de session
      -SansLancement      ne pas ouvrir l'application à la fin
#>
[CmdletBinding()]
param(
    [string]$Adresse = 'https://paindore.horygin.com',
    [ValidateSet('Demander', 'Oui', 'Non')][string]$ImpressionDirecte = 'Demander',
    [ValidateSet('Demander', 'Oui', 'Non')][string]$Demarrage = 'Demander',
    [switch]$SansLancement
)

$ErrorActionPreference = 'Stop'
$NomApp = 'Le Pain Doré'
$Dossier = Join-Path $env:LOCALAPPDATA 'PainDore'
$Profil = Join-Path $Dossier 'Navigateur'
$Journal = Join-Path $Dossier 'installation.log'
$Source = $PSScriptRoot

New-Item -ItemType Directory -Force -Path $Dossier | Out-Null

function Ecrire([string]$Texte, [string]$Couleur = 'Gray') {
    Write-Host $Texte -ForegroundColor $Couleur
    Add-Content -Path $Journal -Value ("{0}  {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Texte) -Encoding UTF8
}

function Demander([string]$Question, [bool]$Defaut) {
    $choix = if ($Defaut) { 'O' } else { 'N' }
    while ($true) {
        $reponse = (Read-Host "$Question [O/N] (Entrée = $choix)").Trim().ToLower()
        if ($reponse -eq '') { return $Defaut }
        if ($reponse -in @('o', 'oui', 'y')) { return $true }
        if ($reponse -in @('n', 'non')) { return $false }
        Write-Host '  Répondre O (oui) ou N (non).' -ForegroundColor Yellow
    }
}

function Choix([string]$Valeur, [string]$Question, [bool]$Defaut) {
    if ($Valeur -eq 'Oui') { return $true }
    if ($Valeur -eq 'Non') { return $false }
    return Demander $Question $Defaut
}

function Trouver-Navigateur {
    $candidats = @(
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe",
        "$env:LOCALAPPDATA\Microsoft\Edge\Application\msedge.exe"
    )
    foreach ($exe in @('msedge.exe', 'chrome.exe')) {
        foreach ($racine in @('HKLM:', 'HKCU:')) {
            $cle = "$racine\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\$exe"
            if (Test-Path $cle) {
                $chemin = (Get-ItemProperty -Path $cle).'(default)'
                if ($chemin) { $candidats += $chemin.Trim('"') }
            }
        }
    }
    $candidats += @(
        "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
        "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe",
        "$env:LOCALAPPDATA\Google\Chrome\Application\chrome.exe"
    )
    foreach ($c in $candidats) {
        if ($c -and (Test-Path -LiteralPath $c)) { return (Resolve-Path -LiteralPath $c).Path }
    }
    return $null
}

function Tester-Adresse([string]$Url) {
    [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor 3072   # TLS 1.2
    try {
        $r = Invoke-WebRequest -Uri "$Url/up" -UseBasicParsing -TimeoutSec 20
        if ($r.StatusCode -eq 200) {
            Ecrire "  OK : $Url répond, certificat HTTPS valide." 'Green'
            return
        }
        Ecrire "  ATTENTION : $Url répond avec le code $($r.StatusCode)." 'Yellow'
    } catch {
        $e = $_.Exception
        $texte = $e.Message
        if ($e.InnerException) { $texte += ' ' + $e.InnerException.Message }
        if (($e -is [System.Net.WebException] -and $e.Status -eq [System.Net.WebExceptionStatus]::TrustFailure) -or
            $texte -match 'certifica|SSL|TLS|approbation|trust') {
            Ecrire "  ATTENTION : le certificat HTTPS de $Url n'est pas reconnu." 'Yellow'
            Ecrire '  Le navigateur affichera une alerte de sécurité, et l''application ne pourra pas garder' 'Yellow'
            Ecrire '  les pages pour le hors connexion. Activer Let''s Encrypt dans N0C, puis relancer l''installation.' 'Yellow'
        } else {
            Ecrire "  ATTENTION : $Url ne répond pas ($texte)." 'Yellow'
            Ecrire '  Vérifier la connexion Internet du poste. L''installation continue : les raccourcis' 'Yellow'
            Ecrire '  fonctionneront dès que l''adresse sera joignable.' 'Yellow'
        }
    }
}

function Creer-Raccourci([string]$Chemin, [string]$Cible, [string]$Arguments, [string]$Icone, [string]$Description) {
    $shell = New-Object -ComObject WScript.Shell
    $lien = $shell.CreateShortcut($Chemin)
    $lien.TargetPath = $Cible
    $lien.Arguments = $Arguments
    $lien.WorkingDirectory = $Dossier
    $lien.IconLocation = "$Icone,0"
    $lien.Description = $Description
    $lien.Save()
    Ecrire "  Raccourci : $Chemin"
}

function Fermer-Application {
    $ouverts = @(Get-CimInstance Win32_Process -Filter "Name='msedge.exe' OR Name='chrome.exe'" |
        Where-Object { $_.CommandLine -and $_.CommandLine.Contains($Profil) })
    if ($ouverts.Count -gt 0) {
        Ecrire "  Fermeture de la fenêtre $NomApp déjà ouverte (ses réglages changent)."
        $ouverts | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
        Start-Sleep -Seconds 2
    }
}

try {
    Write-Host ''
    Ecrire "=== Installation de $NomApp (mode en ligne) ===" 'Cyan'
    Write-Host ''

    # 1. Fichiers du paquet : retirer la marque « téléchargé d'Internet ».
    Get-ChildItem -Path $Source -File | Unblock-File -ErrorAction SilentlyContinue

    # 2. Adresse
    $Adresse = $Adresse.Trim().TrimEnd('/')
    if ($Adresse -notmatch '^https?://[^/\s]+') { throw "Adresse invalide : $Adresse" }
    if ($Adresse -notmatch '^https://') {
        Ecrire "  ATTENTION : $Adresse n'est pas en HTTPS : pas de hors connexion, connexion non chiffrée." 'Yellow'
    }
    Ecrire "1. Adresse de l'application : $Adresse"
    Tester-Adresse $Adresse

    # 3. Navigateur
    $Navigateur = Trouver-Navigateur
    if (-not $Navigateur) {
        throw 'Ni Microsoft Edge ni Google Chrome n''est installé sur ce poste. Installer l''un des deux, puis relancer.'
    }
    Ecrire "2. Navigateur : $Navigateur"

    # 4. Choix
    Write-Host ''
    Write-Host 'Impression directe : le ticket part aussitôt sur l''imprimante PAR DÉFAUT de Windows,' -ForegroundColor White
    Write-Host 'sans fenêtre d''impression. À choisir pour un poste de caisse avec imprimante de tickets 80 mm.' -ForegroundColor White
    $impression = Choix $ImpressionDirecte 'Activer l''impression directe sur ce poste ?' $false
    $auDemarrage = Choix $Demarrage 'Ouvrir Le Pain Doré à l''ouverture de session Windows ?' $true
    $texteImpression = if ($impression) { 'oui' } else { 'non' }
    $texteDemarrage = if ($auDemarrage) { 'oui' } else { 'non' }
    Ecrire "3. Impression directe : $texteImpression ; ouverture à la connexion : $texteDemarrage"

    # 5. Fichiers de l'application
    Fermer-Application
    New-Item -ItemType Directory -Force -Path $Profil | Out-Null
    $Icone = Join-Path $Dossier 'pain-dore.ico'
    Copy-Item -Path (Join-Path $Source 'pain-dore.ico') -Destination $Icone -Force
    Copy-Item -Path (Join-Path $Source 'desinstaller.ps1') -Destination (Join-Path $Dossier 'desinstaller.ps1') -Force
    @{ adresse = $Adresse; navigateur = $Navigateur; impression_directe = $impression; demarrage = $auDemarrage;
       installe_le = (Get-Date -Format 's'); version_paquet = '1.0' } |
        ConvertTo-Json | Set-Content -Path (Join-Path $Dossier 'installation.json') -Encoding UTF8
    Ecrire "4. Dossier de l'application : $Dossier"

    # 6. Raccourcis
    $arguments = @("--app=$Adresse/", "--user-data-dir=`"$Profil`"", '--no-first-run', '--no-default-browser-check')
    if ($impression) { $arguments += '--kiosk-printing' }
    $ligne = $arguments -join ' '
    $nom = "$NomApp.lnk"
    Ecrire '5. Raccourcis'
    Creer-Raccourci (Join-Path ([Environment]::GetFolderPath('Desktop')) $nom) $Navigateur $ligne $Icone 'Gestion de la boulangerie'
    $menu = Join-Path ([Environment]::GetFolderPath('Programs')) $NomApp
    New-Item -ItemType Directory -Force -Path $menu | Out-Null
    Creer-Raccourci (Join-Path $menu $nom) $Navigateur $ligne $Icone 'Gestion de la boulangerie'
    $powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    Creer-Raccourci (Join-Path $menu "Désinstaller $NomApp.lnk") $powershell `
        ("-NoProfile -ExecutionPolicy Bypass -File `"{0}`"" -f (Join-Path $Dossier 'desinstaller.ps1')) $Icone "Retirer $NomApp de ce poste"
    $auLancement = Join-Path ([Environment]::GetFolderPath('Startup')) $nom
    if ($auDemarrage) {
        Creer-Raccourci $auLancement $Navigateur $ligne $Icone 'Gestion de la boulangerie'
    } elseif (Test-Path -LiteralPath $auLancement) {
        Remove-Item -LiteralPath $auLancement -Force
        Ecrire "  Retiré de l'ouverture de session."
    }

    Write-Host ''
    Ecrire "Installation terminée." 'Green'
    if ($impression) {
        Write-Host ''
        Write-Host 'Pour l''impression directe : l''imprimante de tickets doit être l''imprimante PAR DÉFAUT,' -ForegroundColor White
        Write-Host 'et « Laisser Windows gérer mon imprimante par défaut » doit être désactivé (voir LISEZ-MOI.txt).' -ForegroundColor White
    }
    if (-not $SansLancement) {
        Start-Process -FilePath $Navigateur -ArgumentList $arguments
        Ecrire "Ouverture de $NomApp."
    }
    exit 0
} catch {
    Write-Host ''
    Ecrire "ÉCHEC : $($_.Exception.Message)" 'Red'
    Ecrire "Journal : $Journal" 'Red'
    exit 1
}
