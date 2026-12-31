@echo off
rem Run this once after copying the folder, and again after every update.
setlocal
cd /d "%~dp0"
if "%XAMPP%"=="" set "XAMPP=C:\xampp"
set "PHP=%XAMPP%\php\php.exe"
if not exist "%PHP%" (
  echo XAMPP was not found in %XAMPP%. Install XAMPP with PHP 8.1 first.
  pause
  exit /b 1
)
"%PHP%" deploy\setup.php "%XAMPP%"
if errorlevel 2 (
  set CLOTH_SECOND_RUN=1
  "%PHP%" deploy\setup.php "%XAMPP%"
)
if errorlevel 1 (
  pause
  exit /b 1
)
(
  echo [InternetShortcut]
  echo URL=http://localhost:8080
) > "%USERPROFILE%\Desktop\Sevarth.url"
if exist "%USERPROFILE%\Desktop\Cloth Distribution.url" del "%USERPROFILE%\Desktop\Cloth Distribution.url"
echo.
echo Now restart Apache in the XAMPP Control Panel.
echo Then open "Sevarth" on the desktop.
echo First sign in:  username admin   password admin123
pause
