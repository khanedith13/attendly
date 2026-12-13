@echo off
setlocal
set "ROOT=%~dp0"

:: Start Laravel backend ONCE
start "Attendly Backend" /min cmd.exe /d /k "cd /d ""%ROOT%backend"" && php artisan serve"

:: Start Vite frontend ONCE
start "Attendly Frontend" /min cmd.exe /d /k "cd /d ""%ROOT%frontend"" && npm run dev"

:: Open VS Code at Attendly folder
start "" code --new-window "%ROOT%"

:: Open Chrome profile picker only
start "" chrome.exe --show-profile-picker

exit /b
