@echo off
chcp 65001 >nul
cd /d "%~dp0"
"%~dp0..\..\php\php.exe" tools\install.php
set "rc=%errorlevel%"
if not "%1"=="--cli" pause
exit /b %rc%
