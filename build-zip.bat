@echo off
rem Packs the files Kimai needs into McpBundle.zip, next to this script.
setlocal
cd /d "%~dp0"

set "ZIP=McpBundle.zip"
if exist "%ZIP%" del "%ZIP%"

rem Windows' own tar.exe: Compress-Archive may write backslash paths that break on Linux.
"%SystemRoot%\System32\tar.exe" -a -c -f "%ZIP%" ^
    Controller DependencyInjection EventSubscriber Mcp Resolver Resources Search Security Tools ^
    McpBundle.php composer.json LICENSE README.md

if errorlevel 1 (
    echo Failed to create %ZIP%.
    if exist "%ZIP%" del "%ZIP%"
    exit /b 1
)

echo Created %CD%\%ZIP%
echo Upload it with install.sh to plugins/McpBundle on the Kimai server, then run there: sudo bash install.sh
