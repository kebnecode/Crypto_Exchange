@echo off
echo ========================================
echo Crypto Exchange Setup Script
echo ========================================
echo.

echo [1] Checking if Composer exists...
composer --version >nul 2>&1
if %errorlevel% equ 0 (
    echo Composer found!
    goto :install_deps
)

echo [2] Composer not found. Downloading Composer...
echo.

REM Download Composer installer
powershell -Command "Invoke-WebRequest -Uri 'https://getcomposer.org/installer' -OutFile 'composer-setup.php'"

echo [3] Installing Composer...
php composer-setup.php

echo [4] Cleaning up...
del composer-setup.php

REM Move composer to project directory
if exist composer.phar (
    move composer.phar composer.bat
    echo Created composer.bat
)

:install_deps
echo.
echo [5] Installing PHP dependencies...
echo.

if exist composer.phar (
    php composer.phar install
) else (
    composer install
)

echo.
echo [6] Checking if vendor directory was created...
if exist vendor (
    echo SUCCESS: vendor directory created!
    echo.
    echo Your crypto exchange is ready to run!
    echo.
    echo Make sure:
    echo 1. MySQL is running in XAMPP
    echo 2. Database 'crypto_exchange' is created
    echo 3. Import database/schema.sql in phpMyAdmin
    echo 4. Import database/schema_updates.sql
    echo.
    echo Then access: http://localhost:8000
) else (
    echo ERROR: vendor directory was not created.
    echo Please check your PHP/Composer installation.
)

echo.
pause
