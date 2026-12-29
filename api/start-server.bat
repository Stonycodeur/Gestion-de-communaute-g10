@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>nul
if errorlevel 1 (
  echo PHP introuvable. Ajoutez PHP au PATH ou lancez ce script depuis le terminal PHP de WampServer.
  pause
  exit /b 1
)
echo G10 API demarree sur http://127.0.0.1:8000
echo Gardez cette fenetre ouverte.
php -S 127.0.0.1:8000 -t public public/index.php
pause
