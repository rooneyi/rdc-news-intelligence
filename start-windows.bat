@echo off
rem Lance RDC News Intelligence en local avec Docker (base, API, site).
rem Double-cliquer ce fichier. Journal : start-windows.log
setlocal
cd /d "%~dp0"
set "LOG=%~dp0start-windows.log"
echo === Demarrage %date% %time% === > "%LOG%"

where docker >nul 2>&1
if errorlevel 1 (
  echo MANQUANT: docker >> "%LOG%"
  echo.
  echo Docker n'est pas installe. Installez Docker Desktop, redemarrez, puis relancez ce fichier.
  echo.
  pause
  exit /b 1
)

docker info >nul 2>&1
if errorlevel 1 (
  echo Docker Desktop n'est pas demarre : je le lance, patientez...
  echo DOCKER ARRETE, tentative de demarrage >> "%LOG%"
  if exist "%LOCALAPPDATA%\Programs\DockerDesktop\Docker Desktop.exe" (start "" "%LOCALAPPDATA%\Programs\DockerDesktop\Docker Desktop.exe")
  if exist "%ProgramFiles%\Docker\Docker\Docker Desktop.exe" (start "" "%ProgramFiles%\Docker\Docker\Docker Desktop.exe")
  for /l %%i in (1,1,60) do (
    timeout /t 3 /nobreak >nul
    docker info >nul 2>&1 && goto docker_ok
  )
  echo.
  echo Docker ne repond toujours pas. Ouvrez Docker Desktop, attendez qu'il soit pret, puis relancez.
  echo DOCKER INJOIGNABLE >> "%LOG%"
  pause
  exit /b 1
)
:docker_ok

echo Construction et demarrage des conteneurs...
echo La premiere fois : 20 a 40 minutes (PyTorch, modele d'embeddings, Mistral ~4 Go).
cd /d "%~dp0infra"
docker compose up -d --build >> "%LOG%" 2>&1
if errorlevel 1 (
  echo ECHEC docker compose >> "%LOG%"
  echo.
  echo Le demarrage a echoue. Details dans start-windows.log
  pause
  exit /b 1
)

echo Attente du site sur http://127.0.0.1:3001 ...
for /l %%i in (1,1,100) do (
  timeout /t 3 /nobreak >nul
  curl -s -o nul http://127.0.0.1:3001 && goto web_ok
)
echo Le site met du temps a demarrer. Suivez-le avec : docker compose -f infra\docker-compose.yml logs -f web
echo SITE PAS ENCORE PRET >> "%LOG%"
goto end

:web_ok
echo OK site pret >> "%LOG%"
start "" http://127.0.0.1:3001

:end
docker compose ps >> "%LOG%" 2>&1
echo.
echo Application lancee : http://127.0.0.1:3001  (API : http://127.0.0.1:8080)
echo La collecte tourne toute seule toutes les 30 minutes (conteneur crawler).
echo Le service IA peut mettre quelques minutes de plus a etre pret (telechargement de Mistral).
echo Pour l'arreter : stop-windows.bat
echo.
pause
