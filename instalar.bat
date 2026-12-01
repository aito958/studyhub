@echo off
setlocal
title StudyHub - instalador
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0instalar.ps1" %*
set RC=%ERRORLEVEL%
echo.
if not "%RC%"=="0" (
  echo El instalador termino con errores ^(codigo %RC%^).
) else (
  echo Instalacion completada.
)
pause
exit /b %RC%
