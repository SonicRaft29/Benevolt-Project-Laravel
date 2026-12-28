@echo off
setlocal
node "%~dp0actualiser.mjs" --local
if errorlevel 1 (
    echo Echec de la mise a jour. Verifiez la connexion et les outils du projet.
    pause
    exit /b 1
)
echo Donnees pretes. Dans Benevolt_Local, cliquez sur Accueil puis Actualiser.
pause
