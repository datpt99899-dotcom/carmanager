@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Kiem tra du lieu Thu Do Car
rem Dung:  kiemtra.bat          (chi bao cao)
rem        kiemtra.bat --fix    (tu sua gia tri trang thai/vai tro nhan ra duoc)
set "PHP="
if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP goto :nophp
set "DB_HOST=127.0.0.1"
if not exist "config\local.php" if exist "runtime\dbport.txt" set /p DB_PORT=<"runtime\dbport.txt"
"%PHP%" tools\kiemtra_du_lieu.php %*
echo.
pause
goto :eof
:nophp
echo Khong tim thay PHP. Hay chay chay.bat truoc de cai dat.
pause
