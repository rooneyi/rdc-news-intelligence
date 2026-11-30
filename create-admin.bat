@echo off
rem Cree un compte d'administration (ou change son mot de passe avec --reset).
rem L'application doit tourner (start-windows.bat). Le mot de passe est demande sans s'afficher.
cd /d "%~dp0infra"
docker compose exec api php bin/console doctrine:migrations:migrate -n
set /p EMAIL=Adresse e-mail du compte : 
docker compose exec api php bin/console app:user:create %EMAIL% %*
pause
