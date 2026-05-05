@echo off
echo Installing PHP dependencies with Composer...
echo.

REM Check if composer is available
composer --version >nul 2>&1
if %errorlevel% neq 0 (
    echo Composer not found in PATH. Please install Composer first.
    echo Visit: https://getcomposer.org/download/
    pause
    exit /b 1
)

echo Running: composer install
composer install

echo.
echo Dependencies installed successfully!
echo You can now access the exchange at: http://localhost:8000
pause
