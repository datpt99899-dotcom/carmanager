@echo off
setlocal EnableExtensions
cd /d "%~dp0"
rem Tat MySQL/MariaDB do chay.bat khoi dong (web thi dong cua so chay.bat hoac Ctrl+C).
set "DB_PORT=3307"
if exist "runtime\dbport.txt" set /p DB_PORT=<"runtime\dbport.txt"
if exist "runtime\mariadb\bin\mysqladmin.exe" (
  "runtime\mariadb\bin\mysqladmin.exe" -h127.0.0.1 -P%DB_PORT% -uroot shutdown
  goto :done
)
if exist "C:\xampp\mysql\bin\mysqladmin.exe" (
  "C:\xampp\mysql\bin\mysqladmin.exe" -h127.0.0.1 -P%DB_PORT% -uroot shutdown
)
:done
echo Da gui lenh tat co so du lieu.
pause
