@echo off
chcp 65001 >nul
setlocal EnableExtensions

set "ROOT=%~dp0"
set "HOST=127.0.0.1"
set "PORT=8000"
set "PHP_EXE="

where php >nul 2>&1
if %errorlevel%==0 (
    for /f "delims=" %%P in ('where php 2^>nul') do (
        if not defined PHP_EXE set "PHP_EXE=%%P"
    )
)

if not defined PHP_EXE (
    for %%C in (
        "C:\OSPanel\modules\PHP-8.4\php.exe"
        "C:\OSPanel\modules\PHP-8.3\php.exe"
        "C:\OSPanel\modules\PHP-8.2\php.exe"
        "C:\php\php.exe"
        "C:\xampp\php\php.exe"
    ) do (
        if not defined PHP_EXE if exist %%~C set "PHP_EXE=%%~C"
    )
)

if not defined PHP_EXE (
    echo [Ошибка] Не найден php.exe. Добавьте PHP 8+ в PATH или установите PHP в OSPanel.
    pause
    exit /b 1
)

for %%I in ("%PHP_EXE%") do set "PHP_DIR=%%~dpI"
set "PATH=%PHP_DIR%;%PATH%"

set "PHP_ARGS="
set "NEED_EXT_DIR="

"%PHP_EXE%" -m 2>nul | findstr /I /X "pdo_pgsql" >nul
if errorlevel 1 (
    set "PHP_ARGS=%PHP_ARGS% -d extension=pdo_pgsql"
    set "NEED_EXT_DIR=1"
)
"%PHP_EXE%" -m 2>nul | findstr /I /X "mbstring" >nul
if errorlevel 1 (
    set "PHP_ARGS=%PHP_ARGS% -d extension=mbstring"
    set "NEED_EXT_DIR=1"
)
"%PHP_EXE%" -m 2>nul | findstr /I /X "openssl" >nul
if errorlevel 1 (
    set "PHP_ARGS=%PHP_ARGS% -d extension=openssl"
    set "NEED_EXT_DIR=1"
)

if defined NEED_EXT_DIR (
    if exist "%PHP_DIR%ext" (
        set PHP_ARGS=-d "extension_dir=%PHP_DIR%ext"%PHP_ARGS%
    )
)

if not exist "%ROOT%server\.env" (
    if exist "%ROOT%server\.env.example" (
        copy /Y "%ROOT%server\.env.example" "%ROOT%server\.env" >nul
        echo [Внимание] Создан файл server\.env из шаблона.
        echo Укажите пароль PostgreSQL в параметре DB_PASS внутри server\.env и перезапустите start.bat.
        echo.
    )
) else (
    findstr /C:"DB_PASS=your_postgres_password" "%ROOT%server\.env" >nul
    if errorlevel 1 (
        echo [БД] Проверка и инициализация PostgreSQL...
        "%PHP_EXE%" %PHP_ARGS% "%ROOT%server\database\init.php"
        if errorlevel 1 (
            echo [Внимание] Не удалось инициализировать БД. Проверьте запущен ли PostgreSQL и настройки в server\.env.
        )
        echo.
    ) else (
        echo [Внимание] В server\.env всё ещё указан шаблонный DB_PASS=your_postgres_password.
        echo Укажите реальный пароль PostgreSQL в server\.env для работы API.
        echo.
    )
)

echo ==================================================
echo   MovieSnack запущен: http://%HOST%:%PORT%/
echo   PHP: %PHP_EXE%
echo   Для остановки нажмите Ctrl+C
echo ==================================================
echo.

if /I not "%~1"=="--no-browser" (
    start "" /b cmd /c "timeout /t 1 /nobreak >nul & start "" http://%HOST%:%PORT%/"
)

"%PHP_EXE%" %PHP_ARGS% -S %HOST%:%PORT% "%ROOT%server\router.php"
if errorlevel 1 (
    echo.
    echo [Ошибка] Сервер завершился с кодом %errorlevel%.
    pause
    exit /b %errorlevel%
)
