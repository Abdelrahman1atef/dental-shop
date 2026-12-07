@echo off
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
