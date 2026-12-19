@echo off
rem Runs the OpenID Connect self test and saves tests\oidc-test-result.txt
cd /d "%~dp0.."
set PHPEXE=php
where php >nul 2>nul
if errorlevel 1 set PHPEXE=C:\xampp2\php\php.exe
"%PHPEXE%" tests\oidc_selftest.php %*
echo.
echo ------------------------------------------------------------
echo Upload this file: %cd%\tests\oidc-test-result.txt
echo (add --discover to also contact the identity provider once OIDC_ISSUER is set)
echo ------------------------------------------------------------
pause
