@echo off
rem Drag a backup .zip file onto this file to restore it.
cd /d "%~dp0"
if "%XAMPP%"=="" set "XAMPP=C:\xampp"
if "%~1"=="" (
  echo Drag a backup .zip file onto restore.bat.
) else (
  "%XAMPP%\php\php.exe" artisan cloth:restore "%~1"
)
pause
