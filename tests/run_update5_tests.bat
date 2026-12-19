@echo off
rem Runs the self test and saves the result to tests\test-result.txt
cd /d "%~dp0.."
set PHPEXE=php
where php >nul 2>nul
if errorlevel 1 set PHPEXE=C:\xampp2\php\php.exe
if not exist "%PHPEXE%" if /i not "%PHPEXE%"=="php" (
  echo PHP not found. Edit this file and set PHPEXE to your php.exe path.
  pause
  exit /b 1
)
"%PHPEXE%" tests\update5_selftest.php
echo.
echo ------------------------------------------------------------
echo Upload this file: %cd%\tests\test-result.txt
echo ------------------------------------------------------------
pause
