@echo off
rem Le Pain Dore : desinstallation du poste (double-cliquer ce fichier).
chcp 65001 >nul
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0desinstaller.ps1"
