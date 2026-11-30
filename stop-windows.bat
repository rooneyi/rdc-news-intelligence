@echo off
rem Arrete les conteneurs de RDC News Intelligence (les donnees sont conservees).
cd /d "%~dp0infra"
docker compose stop
pause
