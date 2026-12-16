@echo off
setlocal EnableExtensions
title TrafficCheck - Cai dat va chay tu dong
cd /d "%~dp0"
set "SRC=%~dp0"
if "%SRC:~-1%"=="\" set "SRC=%SRC:~0,-1%"

echo ==========================================================
echo    TRAFFICCHECK - CAI DAT VA CHAY TU DONG
echo ==========================================================
echo.

rem ------------------------------------------------------------
rem  1. Tim thu muc XAMPP
rem ------------------------------------------------------------
set "XAMPP="
if exist "%SRC%\..\..\xampp-control.exe" for %%I in ("%SRC%\..\..") do set "XAMPP=%%~fI"
if defined XAMPP goto :found_xampp
for %%D in (C D E F G H I J K L) do if not defined XAMPP if exist "%%D:\xampp\xampp-control.exe" set "XAMPP=%%D:\xampp"
if defined XAMPP goto :found_xampp
echo [!] Khong tu tim thay XAMPP.
set /p "XAMPP=    Nhap duong dan thu muc XAMPP, vi du D:\xampp : "
set "XAMPP=%XAMPP:"=%"
if exist "%XAMPP%\mysql\bin\mysql.exe" goto :found_xampp
echo [X] Duong dan khong dung. Hay cai XAMPP hoac dung XAMPP Portable roi chay lai.
goto :fail

:found_xampp
echo [OK] Tim thay XAMPP: %XAMPP%
set "MYSQLBIN=%XAMPP%\mysql\bin"
set "TARGET=%XAMPP%\htdocs\trafficcheck"
set "HTTPD_CONF=%XAMPP%\apache\conf\httpd.conf"
set "SSL_CONF=%XAMPP%\apache\conf\extra\httpd-ssl.conf"

rem ------------------------------------------------------------
rem  2. Chep code vao htdocs\trafficcheck (ten thu muc phai dung)
rem ------------------------------------------------------------
if /i "%SRC%"=="%TARGET%" goto :code_ready
echo [..] Dang chep project vao %TARGET%
robocopy "%SRC%" "%TARGET%" /E /NFL /NDL /NJH /NJS /NP /XD .git >nul
if errorlevel 8 goto :copy_fail
echo [OK] Da chep xong.
goto :code_ready
:copy_fail
echo [X] Chep file that bai. Thu chay lai bang chuot phai - Run as administrator.
goto :fail
:code_ready

rem ------------------------------------------------------------
rem  3. Bat MySQL
rem ------------------------------------------------------------
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | find /i "mysqld.exe" >nul
if not errorlevel 1 goto :mysql_running
netstat -ano -p tcp | findstr /c:":3306 " | findstr /c:"LISTENING" >nul
if not errorlevel 1 goto :mysql_other
echo [..] Dang bat MySQL...
if exist "%XAMPP%\mysql_start.bat" goto :mysql_start_bat
start "XAMPP MySQL - KHONG tat cua so nay" /min /d "%XAMPP%" "%MYSQLBIN%\mysqld.exe" --defaults-file="%MYSQLBIN%\my.ini" --standalone
goto :mysql_wait
:mysql_start_bat
start "XAMPP MySQL - KHONG tat cua so nay" /min cmd /c ""%XAMPP%\mysql_start.bat""
goto :mysql_wait
:mysql_running
echo [OK] MySQL da chay san.
goto :mysql_wait
:mysql_other
echo [!] Cong 3306 dang co mot MySQL khac chay - script se dung luon MySQL do.

:mysql_wait
set /a N=0
:mysql_loop
"%MYSQLBIN%\mysqladmin.exe" -u root --connect-timeout=2 ping >nul 2>&1
if not errorlevel 1 goto :mysql_ok
set /a N+=1
if %N% geq 30 goto :mysql_fail
timeout /t 1 /nobreak >nul
goto :mysql_loop
:mysql_fail
echo [X] MySQL khong khoi dong duoc sau 30 giay.
echo     Mo XAMPP Control Panel, bam Start o dong MySQL va bam Logs de xem loi.
goto :fail
:mysql_ok
echo [OK] MySQL san sang.

rem ------------------------------------------------------------
rem  4. Kiem tra mat khau root cua MySQL
rem ------------------------------------------------------------
"%MYSQLBIN%\mysql.exe" -u root -e "SELECT 1" >nul 2>&1
if not errorlevel 1 goto :pw_ok
echo.
echo [!] Tai khoan root cua MySQL tren may nay CO mat khau.
set "DBPW="
set /p "DBPW=    Nhap mat khau root cua MySQL: "
set "MYSQL_PWD=%DBPW%"
"%MYSQLBIN%\mysql.exe" -u root -e "SELECT 1" >nul 2>&1
if errorlevel 1 goto :pw_fail
echo [..] Ghi mat khau vao config.php
set "CFG=%TARGET%\config.php"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$q=[string][char]39; $f=$env:CFG; $c=[IO.File]::ReadAllText($f); $p=$env:DBPW.Replace('\','\\').Replace($q,'\'+$q); $old='$db_pass = '+$q+$q+';'; $new='$db_pass = '+$q+$p+$q+';'; $c=$c.Replace($old,$new); [IO.File]::WriteAllText($f,$c,(New-Object Text.UTF8Encoding $false))"
echo [OK] Da cap nhat config.php
goto :pw_ok
:pw_fail
echo [X] Sai mat khau MySQL.
goto :fail
:pw_ok

rem ------------------------------------------------------------
rem  5. Tao database tu database.sql
rem ------------------------------------------------------------
"%MYSQLBIN%\mysql.exe" -u root -e "USE trafficcheck" >nul 2>&1
if errorlevel 1 goto :do_import
echo.
echo [?] Database trafficcheck da co san tren may nay.
choice /c YN /n /m "    Import lai tu database.sql? Du lieu cu se bi xoa. [Y/N]: "
if errorlevel 2 goto :import_done
:do_import
echo [..] Dang import database.sql ...
"%MYSQLBIN%\mysql.exe" -u root --default-character-set=utf8mb4 < "%TARGET%\database.sql"
if errorlevel 1 goto :import_fail
echo [OK] Da tao database trafficcheck va du lieu mau.
goto :import_done
:import_fail
echo [X] Import database that bai - xem thong bao loi o tren.
goto :fail
:import_done

rem ------------------------------------------------------------
rem  6. Bat Apache (tu doi sang cong 8080 neu cong 80 bi chiem)
rem ------------------------------------------------------------
set "PORT=80"
for /f "tokens=2" %%P in ('findstr /r /b /c:"Listen [0-9]" "%HTTPD_CONF%"') do set "PORT=%%P"
tasklist /FI "IMAGENAME eq httpd.exe" 2>nul | find /i "httpd.exe" >nul
if not errorlevel 1 goto :apache_running

if not "%PORT%"=="80" goto :check_443
netstat -ano -p tcp | findstr /c:":80 " | findstr /c:"LISTENING" >nul
if errorlevel 1 goto :check_443
echo [!] Cong 80 dang bi chuong trinh khac chiem - chuyen Apache sang cong 8080.
powershell -NoProfile -ExecutionPolicy Bypass -Command "$f=$env:HTTPD_CONF; Copy-Item $f ($f+'.bak') -Force; $c=[IO.File]::ReadAllText($f); $c=[regex]::Replace($c,'(?m)^Listen 80(?=\r?$)','Listen 8080'); $c=[regex]::Replace($c,'(?m)^ServerName localhost:80(?=\r?$)','ServerName localhost:8080'); [IO.File]::WriteAllText($f,$c)"
set "PORT=8080"

:check_443
if not exist "%SSL_CONF%" goto :start_apache
findstr /r /b /c:"Listen 443" "%SSL_CONF%" >nul
if errorlevel 1 goto :start_apache
netstat -ano -p tcp | findstr /c:":443 " | findstr /c:"LISTENING" >nul
if errorlevel 1 goto :start_apache
echo [!] Cong 443 dang bi chiem - chuyen HTTPS cua Apache sang cong 4433.
powershell -NoProfile -ExecutionPolicy Bypass -Command "$f=$env:SSL_CONF; Copy-Item $f ($f+'.bak') -Force; $c=[IO.File]::ReadAllText($f); $c=[regex]::Replace($c,'(?m)^Listen 443(?=\r?$)','Listen 4433'); $c=$c.Replace('_default_:443','_default_:4433').Replace('example.com:443','example.com:4433'); [IO.File]::WriteAllText($f,$c)"

:start_apache
echo [..] Dang bat Apache...
if exist "%XAMPP%\apache_start.bat" goto :apache_start_bat
start "XAMPP Apache - KHONG tat cua so nay" /min /d "%XAMPP%" "%XAMPP%\apache\bin\httpd.exe"
goto :apache_wait
:apache_start_bat
start "XAMPP Apache - KHONG tat cua so nay" /min cmd /c ""%XAMPP%\apache_start.bat""
goto :apache_wait
:apache_running
echo [OK] Apache da chay san.

:apache_wait
set /a N=0
:apache_loop
netstat -ano -p tcp | findstr /c:":%PORT% " | findstr /c:"LISTENING" >nul
if not errorlevel 1 goto :apache_check
set /a N+=1
if %N% geq 20 goto :apache_fail
timeout /t 1 /nobreak >nul
goto :apache_loop
:apache_check
timeout /t 1 /nobreak >nul
tasklist /FI "IMAGENAME eq httpd.exe" 2>nul | find /i "httpd.exe" >nul
if errorlevel 1 goto :apache_fail
echo [OK] Apache san sang o cong %PORT%.
goto :done
:apache_fail
echo [X] Apache khong khoi dong duoc.
echo     Mo XAMPP Control Panel, bam Start o dong Apache va bam Logs de xem loi.
goto :fail

rem ------------------------------------------------------------
rem  7. Mo trinh duyet
rem ------------------------------------------------------------
:done
set "URL=http://localhost/trafficcheck/"
if not "%PORT%"=="80" set "URL=http://localhost:%PORT%/trafficcheck/"
echo.
echo ==========================================================
echo    XONG! Web dang chay tai: %URL%
echo.
echo    Tai khoan can bo : admin / admin123   hoac   canbo / canbo123
echo    Bien so thu      : 51A-123.45   59B1-234.56   30H-678.90
echo.
echo    Dung dong cac cua so XAMPP dang thu nho duoi Taskbar
echo    trong suot buoi bao cao.
echo ==========================================================
start "" "%URL%"
echo.
pause
exit /b 0

:fail
echo.
echo Cai dat CHUA xong. Xem muc "Xu ly loi" trong README.md
echo hoac lam theo muc "Lam thu cong".
echo.
pause
exit /b 1
