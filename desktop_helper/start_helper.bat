@echo off
REM GradeView Desktop Sync Helper launcher
REM Double-click this file to start the helper. Keep it running (system tray)
REM while you use GradeView's "Open" button.

cd /d "%~dp0"

echo Starting GradeView Desktop Helper...
echo The helper listens on http://127.0.0.1:8765
echo Keep this window open while you use GradeView.
echo.

where py >nul 2>nul
if %errorlevel%==0 (
    py -3 gradeview_helper.py
    goto done
)

where python >nul 2>nul
if %errorlevel%==0 (
    python gradeview_helper.py
    goto done
)

echo Python was not found on this PC.
echo Install Python 3 from https://www.python.org/downloads/ and run this again.
goto done

:done
echo.
echo Helper stopped (or failed to start). Press any key to close.
pause