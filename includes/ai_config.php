<?php
// GradeView Online - Syntax AI Assistant Configuration
// Keep the Gemini API key in Railway Variables, never in source code.
define('GEMINI_MAX_TOKENS', (int)(getenv('GEMINI_MAX_TOKENS') ?: 512));

if (!defined('GEMINI_API_KEY')) {
    define('GEMINI_API_KEY', trim((string) getenv('GEMINI_API_KEY')));
}

if (!defined('GEMINI_MODEL')) {
    define('GEMINI_MODEL', getenv('GEMINI_MODEL') ?: 'gemini-3.8-flash');
}

if (!defined('GEMINI_TEMPERATURE')) {
    define('GEMINI_TEMPERATURE', 0.7);
}

if (!defined('GEMINI_MAX_TOKENS')) {
    define('GEMINI_MAX_TOKENS', 2048);
}
