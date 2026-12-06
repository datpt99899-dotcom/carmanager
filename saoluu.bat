@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Sao luu du lieu Thu Do Car
rem Dung: saoluu.bat            (sao luu ngay, giu 14 ban gan nhat)
rem       saoluu.bat --silent   (chay ngam cho Windows Task Scheduler, khong pause)
set "PHP="
if exist "d:\php\php\php.exe" set "PHP=d:\php\php\php.exe"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP (
  echo [LOI] Khong tim thay PHP. Hay chay chay.bat truoc.
  if /I not "%~1"=="--silent" pause
  exit /b 1
)
"%PHP%" tools\backup.php --keep=14
set "EC=%ERRORLEVEL%"
if /I not "%~1"=="--silent" (
  echo.
  pause
)
exit /b %EC%
