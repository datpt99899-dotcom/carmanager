@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Thu Do Car Manager
rem ============================================================
rem  CHAY 1 LENH:  chay.bat            (mo http://127.0.0.1:8000)
rem                chay.bat 8080       (doi cong web)
rem  Lan dau tu dong tai PHP + MariaDB portable vao thu muc runtime
rem  (neu may chua co). Co XAMPP thi dung luon MySQL cua XAMPP.
rem ============================================================
set "PORT=8000"
if not "%~1"=="" set "PORT=%~1"
set "PHP="
set "PS=powershell -NoProfile -ExecutionPolicy Bypass -File"

rem ---------- 1. Tim XAMPP va PHP ----------
set "XAMPP="
%PS% "%CD%\tools\windows_find_xampp.ps1"
if exist "runtime\xampp.txt" set /p XAMPP=<"runtime\xampp.txt"
if defined XAMPP if exist "%XAMPP%\php\php.exe" set "PHP=%XAMPP%\php\php.exe"
if not defined PHP if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP goto :getphp
call :checkphp "%PHP%"
if errorlevel 1 goto :badphp
goto :phpok

:badphp
echo [!] PHP tim thay nhung qua cu hoac thieu pdo_mysql/mbstring: %PHP%
set "PHP="
if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if defined PHP call :checkphp "%PHP%"
if defined PHP if not errorlevel 1 goto :phpok
set "PHP="
:getphp
echo [1/4] Chua co PHP phu hop - tu dong tai PHP portable vao thu muc runtime ...
%PS% "%CD%\tools\windows_setup.ps1" -What php
if errorlevel 1 goto :fail
set "PHP=%CD%\runtime\php\php.exe"

:phpok
echo [1/4] PHP: %PHP%
if defined XAMPP echo        XAMPP: %XAMPP%

rem ---------- 2. Co so du lieu ----------
echo [2/4] Kiem tra / khoi dong MySQL-MariaDB ...
if defined XAMPP goto :dbx
%PS% "%CD%\tools\windows_db.ps1" -PhpExe "%PHP%"
goto :dbdone
:dbx
%PS% "%CD%\tools\windows_db.ps1" -PhpExe "%PHP%" -XamppRoot "%XAMPP%"
:dbdone
if errorlevel 1 goto :fail
set "DB_HOST=127.0.0.1"
if not exist "config\local.php" if exist "runtime\dbport.txt" set /p DB_PORT=<"runtime\dbport.txt"
echo        Cong CSDL: %DB_PORT%

rem ---------- 3. Tao/cap nhat bang, tai khoan admin ----------
echo [3/4] Cap nhat co so du lieu ...
"%PHP%" tools\migrate.php
if errorlevel 1 goto :fail
if not exist "runtime" mkdir "runtime"
"%PHP%" tools\install.php > "runtime\install_last.txt" 2>&1
type "runtime\install_last.txt"
del /q "runtime\install_last.txt" >nul 2>&1

rem ---------- 4. Chay web ----------
echo.
echo [4/4] Dang chay tai http://127.0.0.1:%PORT%/   (dong cua so nay hoac nhan Ctrl+C de dung web)
start "" "http://127.0.0.1:%PORT%/"
"%PHP%" -S 127.0.0.1:%PORT% -t "%CD%" "%CD%\router.php"
goto :eof

:checkphp
"%~1" -r "exit((PHP_VERSION_ID>=80000 && extension_loaded('pdo_mysql') && extension_loaded('mbstring'))?0:1);" >nul 2>&1
exit /b %errorlevel%

:fail
echo.
echo [LOI] Khong chay duoc. Xem thong bao phia tren, hoac doc HUONG_DAN_CMD.md
echo Neu bao Access denied: tao file config\local.php voi dung port/user/pass cua MySQL ban dang dung.
pause
exit /b 1
