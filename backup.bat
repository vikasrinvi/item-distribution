@echo off
cd /d "%~dp0"
if "%XAMPP%"=="" set "XAMPP=C:\xampp"
"%XAMPP%\php\php.exe" artisan cloth:backup
pause
