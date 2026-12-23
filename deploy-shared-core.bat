@echo off
rem Parallel deploy: CRM code → GEX45.  rem pragma: allowlist secret
rem Live: master → /var/www/dg-crm/shared
rem Dev:  --dev → /var/www/dg-crm/dev
rem Does NOT replace deploy.bat (All-Inkl Code-Kern).  rem pragma: allowlist secret
rem Usage: deploy-shared-core.bat [--dev] [--dry-run]  rem pragma: allowlist secret
setlocal
cd /d "%~dp0"

where bash >nul 2>&1
if errorlevel 1 (
  echo deploy-shared-core: bash required ^(Git Bash / WSL^).  rem pragma: allowlist secret
  echo Or: bash bin/deploy-shared-core.sh  rem pragma: allowlist secret
  exit /b 1
)

bash bin/deploy-shared-core.sh %*  rem pragma: allowlist secret
exit /b %ERRORLEVEL%
