@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Khoi phuc du lieu Thu Do Car
set "PHP="
if exist "d:\php\php\php.exe" set "PHP=d:\php\php\php.exe"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP (
  echo [LOI] Khong tim thay PHP.
  pause
  exit /b 1
)
"%PHP%" tools\restore.php
echo.
set /p "TARGET=Nhap ten ban sao luu muon khoi phuc (hoac de trong de huy): "
if "%TARGET%"=="" goto :eof
"%PHP%" tools\restore.php "%TARGET%" --yes
if errorlevel 1 (
  echo [LOI] Khoi phuc that bai.
  pause
  exit /b 1
)
echo.
"%PHP%" tools\kiemtra_du_lieu.php
echo.
pause
