@echo off
cd /d "%~dp0"
where php >nul 2>nul || (echo PHP introuvable : ajoutez PHP au PATH ou ouvrez le terminal PHP de WampServer. & pause & exit /b 1)
if not exist node_modules (call npm install)
call php api\database\migrate.php
call npm run dev
