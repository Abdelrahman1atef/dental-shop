@echo off
REM The Windows launcher.
REM
REM scripts/start-local.sh is the tested twin: a CI job
REM (.github/workflows/local-start.yml) runs it on Linux and only passes when the API,
REM the admin app and the storefront all answer. The steps here and in
REM scripts/start-local.ps1 are kept in step with that script, step for step. If the
REM two ever disagree, the .sh is the one that has been proven.
setlocal
title Dental Shop - private local preview
powershell.exe -NoLogo -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\start-local.ps1" %*
set "RESULT=%ERRORLEVEL%"
if not "%RESULT%"=="0" (
    echo.
    echo Local preview did not complete successfully. See the message above.
    pause
)
exit /b %RESULT%
