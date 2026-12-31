@echo off
rem Loads the free AI model for the assistant. Run it once, with internet. Install Ollama first: https://ollama.com/download
setlocal
set "MODEL=%~1"
if "%MODEL%"=="" set "MODEL=qwen3:4b-instruct-2507-q4_K_M"
set "OLLAMA=ollama"
where ollama >nul 2>nul
if errorlevel 1 set "OLLAMA=%LOCALAPPDATA%\Programs\Ollama\ollama.exe"
"%OLLAMA%" --version >nul 2>nul
if errorlevel 1 (
  echo Ollama was not found. Install it from https://ollama.com/download and run this again.
  pause
  exit /b 1
)
echo Loading the model %MODEL%. This is about 2.5 GB and happens only once.
"%OLLAMA%" pull %MODEL%
if errorlevel 1 (
  echo The model could not be loaded. Check the internet connection and that Ollama is running, then try again.
  pause
  exit /b 1
)
echo.
echo DONE. Open Sevarth and press "Ask AI". The first answer takes longer, because the model is started.
pause
