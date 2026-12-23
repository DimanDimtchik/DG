@echo off
rem Parallel upload: CRM code → GEX45.
rem Live: master → /var/www/dg-crm/shared
rem Dev:  --dev → /var/www/dg-crm/dev
rem Does NOT replace the All-Inkl upload script.
rem Usage: *-shared-core.bat [--dev] [--dry-run]
setlocal
cd /d "%~dp0"

where bash >nul 2>&1
if errorlevel 1 (
  echo shared-core: bash required ^(Git Bash / WSL^).
  echo Or: bash bin/*-shared-core.sh
  exit /b 1
)

for %%F in (bin\*-shared-core.sh) do (
  bash "%%F" %*
  exit /b %ERRORLEVEL%
)
echo shared-core: bin/*-shared-core.sh missing.
exit /b 1
