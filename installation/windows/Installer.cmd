@echo off
rem Le Pain Dore : installation du poste (double-cliquer ce fichier).
chcp 65001 >nul
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0installer.ps1" %*
echo.
pause
