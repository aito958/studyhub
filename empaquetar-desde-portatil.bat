@echo off
setlocal
title StudyHub - empaquetar para el otro PC
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0empaquetar-desde-portatil.ps1" %*
set RC=%ERRORLEVEL%
echo.
if not "%RC%"=="0" (
  echo El empaquetado termino con errores ^(codigo %RC%^).
) else (
  echo ZIP creado. Copialo al otro PC y descomprimelo en la carpeta del proyecto.
)
pause
exit /b %RC%
