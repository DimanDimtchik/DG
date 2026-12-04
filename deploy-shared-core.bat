@echo off
rem Parallel deploy: CRM code → GEX45 /var/www/dg-crm/shared (SC4b).
rem Does NOT replace deploy.bat (All-Inkl Code-Kern).
rem Usage: deploy-shared-core.bat [--dry-run]
setlocal
cd /d "%~dp0"

where bash >nul 2>&1
if errorlevel 1 (
  echo deploy-shared-core: bash required ^(Git Bash / WSL^).
  echo Or: bash bin/deploy-shared-core.sh
  exit /b 1
)

bash bin/deploy-shared-core.sh %*
exit /b %ERRORLEVEL%
