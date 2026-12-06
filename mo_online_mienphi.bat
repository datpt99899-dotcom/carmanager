@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Thu Do Car Manager — Mo Online HTTPS Mien Phi (Cloudflare Tunnel)
rem ============================================================
rem  MO LINK HTTPS MIEN PHI DE TRUY CAP TU NGOAI DUONG (4G / NHA RIENG)
rem  Yeu cau: chay_showroom.bat (hoac chay.bat) dang mo cong 8000.
rem ============================================================
set "PORT=8000"
if not "%~1"=="" set "PORT=%~1"
set "CF=%CD%\runtime\cloudflared.exe"

if not exist "%CD%\runtime" mkdir "%CD%\runtime"
if not exist "%CF%" (
  echo [1/2] Dang tai Cloudflare Tunnel chinh thuc vao runtime\cloudflared.exe ...
  powershell -NoProfile -ExecutionPolicy Bypass -Command "Invoke-WebRequest -Uri 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe' -OutFile '%CF%'"
  if errorlevel 1 (
    echo [LOI] Khong tai duoc cloudflared. Kiem tra ket noi Internet va thu lai.
    pause
    exit /b 1
  )
)

echo.
echo ============================================================
echo   DANG MO DUONG HAM HTTPS MIEN PHI CHO http://127.0.0.1:%PORT%
echo   Cho 3-5 giay se hien duong dan dang:
echo       https://xxxx-xxxx.trycloudflare.com
echo   Gui dung duong dan do cho Sales / Giam doc truy cap tu xa.
echo   (Giu cua so nay mo khi dang su dung; dong lai se ngat truy cap tu xa)
echo ============================================================
echo.
"%CF%" tunnel --url http://127.0.0.1:%PORT%
pause
