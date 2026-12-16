@echo off
setlocal EnableExtensions
title TrafficCheck - Day code len GitHub
cd /d "%~dp0"
set "GHUSER=proochicken"
set "REPO=trafficcheck"

echo ==========================================================
echo    DAY TRAFFICCHECK LEN GITHUB  github.com/%GHUSER%/%REPO%
echo ==========================================================
echo.

where git >nul 2>&1
if not errorlevel 1 goto :git_ok
echo [X] May chua cai Git. Tai tai https://git-scm.com/download/win
echo     cai xong thi chay lai file nay.
goto :fail
:git_ok

rem ---- (Tuy chon) Xuat lai database.sql tu database hien tai ----
set "DUMP=%~dp0..\..\mysql\bin\mysqldump.exe"
if not exist "%DUMP%" goto :skip_dump
echo Ban co muon xuat lai database.sql tu du lieu HIEN TAI trong phpMyAdmin khong?
echo   N = giu nguyen file database.sql goc, co chu thich va ngay thang tu cap nhat.
echo   Y = lay dung du lieu ban dang co, file cu duoc luu thanh database.sql.bak
choice /c NY /n /m "Chon [N/Y]: "
if errorlevel 2 goto :do_dump
goto :skip_dump
:do_dump
copy /y database.sql database.sql.bak >nul
"%DUMP%" -u root --databases trafficcheck --add-drop-database --default-character-set=utf8mb4 --skip-dump-date > database.sql
if errorlevel 1 goto :dump_fail
echo [OK] Da xuat lai database.sql
goto :skip_dump
:dump_fail
echo [X] Xuat database that bai, khoi phuc file cu. Hay bat MySQL trong XAMPP truoc.
copy /y database.sql.bak database.sql >nul
:skip_dump
echo.

rem ---- Khoi tao git va commit ----
if exist ".git" goto :repo_ok
git init >nul
git symbolic-ref HEAD refs/heads/main
:repo_ok
git config user.name >nul 2>&1 || git config user.name "%GHUSER%"
git config user.email >nul 2>&1 || git config user.email "%GHUSER%@users.noreply.github.com"
git add -A
git commit -q -m "TrafficCheck: code, database.sql, setup.bat, README" >nul 2>&1
git log --oneline -1
if errorlevel 1 goto :commit_fail

rem ---- Tao repo tren GitHub neu chua co ----
git remote get-url origin >nul 2>&1
if not errorlevel 1 goto :push
where gh >nul 2>&1
if errorlevel 1 goto :manual_repo
gh auth status >nul 2>&1
if errorlevel 1 goto :manual_repo
gh repo view %GHUSER%/%REPO% >nul 2>&1 || gh repo create %GHUSER%/%REPO% --public --description "Tra cuu phuong tien vi pham giao thong - PHP, MySQL, Bootstrap, AJAX"
git remote add origin https://github.com/%GHUSER%/%REPO%.git
goto :push

:manual_repo
echo Trinh duyet se mo trang tao repo moi tren GitHub:
echo   - Repository name: %REPO%
echo   - Chon Public de mai tai ve khong can dang nhap
echo   - KHONG tick "Add a README file", .gitignore hay license
echo   - Bam "Create repository"
start "" "https://github.com/new?name=%REPO%&visibility=public"
echo.
echo Tao repo xong thi quay lai day va
pause
git remote add origin https://github.com/%GHUSER%/%REPO%.git

:push
echo.
echo [..] Dang day code len GitHub - neu hien cua so dang nhap thi dang nhap GitHub.
git push -u origin main
if errorlevel 1 goto :push_fail
echo.
echo ==========================================================
echo    XONG! https://github.com/%GHUSER%/%REPO%
echo ==========================================================
start "" "https://github.com/%GHUSER%/%REPO%"
pause
exit /b 0

:commit_fail
echo [X] Commit that bai - xem loi o tren.
goto :fail
:push_fail
echo [X] Push that bai. Nguyen nhan hay gap:
echo     - Repo tren GitHub khong rong: xoa repo, tao lai KHONG kem README.
echo     - Chua dang nhap / sai tai khoan GitHub.
:fail
echo.
pause
exit /b 1
