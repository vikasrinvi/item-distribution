@echo off
rem Sets up the assistant. Run it once, with internet. After that it works without internet.
rem   ai-setup.bat          the Python assistant, then asks about the language model
rem   ai-setup.bat python   only the Python assistant
setlocal
cd /d "%~dp0"
echo.
echo  1. Python assistant
echo  -------------------
set "PY="
for %%V in (3.13 3.12 3.14 3.11 3.10) do if not defined PY (
  py -%%V -c "print(1)" >nul 2>nul && set "PY=py -%%V"
)
if not defined PY (
  python -c "import sys; sys.exit(sys.version_info < (3, 10))" >nul 2>nul && set "PY=python"
)
if not defined PY (
  echo Python 3.10 or newer was not found.
  echo Install it from https://www.python.org/downloads/ and tick "Add python.exe to PATH". Then run this file again.
  goto bad
)
echo Found: %PY%
if not exist "ai\venv\Scripts\python.exe" (
  %PY% -m venv "ai\venv"
  if errorlevel 1 goto broken
)
"ai\venv\Scripts\python.exe" -m pip install --disable-pip-version-check --only-binary=:all: -r "ai\requirements.txt"
if errorlevel 1 goto broken
"ai\venv\Scripts\python.exe" -X utf8 "ai\main.py" --check
if errorlevel 1 goto broken
echo The Python assistant is ready.
if /i "%~1"=="python" goto done

echo.
echo  2. Language model, optional
echo  ---------------------------
echo It helps with questions in unusual words. It is free, runs on this computer
echo and needs about 8 GB of memory and 3 GB of disk space.
choice /c YN /m "Load it now"
if errorlevel 2 goto done
set "MODEL=qwen3:4b-instruct-2507-q4_K_M"
set "OLLAMA=ollama"
where ollama >nul 2>nul
if errorlevel 1 set "OLLAMA=%LOCALAPPDATA%\Programs\Ollama\ollama.exe"
"%OLLAMA%" --version >nul 2>nul
if errorlevel 1 (
  echo Ollama was not found. Install it from https://ollama.com/download and run this file again.
  echo The Python assistant works without it.
  goto done
)
"%OLLAMA%" pull %MODEL%
if errorlevel 1 echo The model could not be loaded. Check the internet connection and that Ollama is running, then run this file again.

:done
echo.
echo DONE. Open Sevarth and press "Ask AI".
pause
exit /b 0

:broken
echo.
echo Something went wrong. Check the internet connection, read the lines above and run this file again.
echo If it goes on, delete the folder ai\venv first.
:bad
pause
exit /b 1
