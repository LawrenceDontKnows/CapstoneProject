<?php
include '../includes/conn.php';
include '../includes/functions.php';
include '../includes/ai_config.php';

validateSession(true);

if (!isLoggedIn()) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Please log in to use the GradeView assistant.']);
    exit;
}

$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['admin', 'teacher', 'student'], true)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'This assistant is not available for your account.']);
    exit;
}

$userId = (int)$_SESSION['user_id'];

function ai_json($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function ai_csrf_ok() {
    return isset($_SESSION['csrf_token'])
        && hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''));
}

function ai_sse($arr) {
    echo 'data: ' . json_encode($arr) . "\n\n";
    if (function_exists('ob_flush')) { @ob_flush(); }
    @flush();
}

/** Candidate models, most preferred first (all configurable via GEMINI_MODEL). */

/**
 * Gemini model candidates, preferred model first.
 * GEMINI_MODEL can be configured through Railway Variables.
 */
function ai_model_candidates() {
    $models = [];

    if (defined('GEMINI_MODEL') && GEMINI_MODEL !== '') {
        $models[] = GEMINI_MODEL;
    }

    // Fallback models
    foreach ([
        'gemini-3.5-flash-lite'
    ] as $model) {
        if (!in_array($model, $models, true)) {
            $models[] = $model;
        }
    }

    return $models;
}


/** Static, accurate knowledge base built from the real GradeView modules. */
function ai_knowledge_base($role) {
    $common = "GradeView Online is a student grade management system with Admin, Teacher and Student dashboards. "
        . "Grades are stored per student per subject. Teachers import Excel grade sheets, edit them with the desktop helper, and compute grades. "
        . "Students see only their own grades. Notifications and broadcasts keep users updated. ";
    $admin = "ADMIN modules: Dashboard (statistics + Broadcast Notification); Users (add/edit/archive/restore/purge, filter by role); "
        . "Subjects (create, import enrollees, edit/delete, view enrolled students); Archive (restore/purge); Broadcast History; "
        . "Audit Log (revert updates); Settings (My Profile, Branding & Policy, Email/SMTP, Theme Colors, Broadcast Editor). ";
    $teacher = "TEACHER modules: Dashboard (class lists and counts); My Students (search/filter, enroll, view performance); Settings; My Profile; "
        . "Manage Grade (select subject, Import Excel File, View read-only, Open in Excel via desktop helper, Download, Compute, Delete, Imported Grade Files); "
        . "Manage Subjects (create, view enrolled students); Notification History. ";
    $student = "STUDENT modules: Dashboard (grade summary and statistics); My Grades (grades by subject and grading period, print grade slip); "
        . "Academic Performance (charts and analysis); My Profile (edit profile/password); Notifications. ";
    $kb = $common . $student;
    if ($role === 'teacher') { $kb = $common . $teacher; }
    if ($role === 'admin')   { $kb = $common . $admin; }
    return $kb;
}

/** Minimal role-authorized data. Never includes other users' records. */
function ai_role_context($pdo, $role, $userId) {
    $out = '';
    try {
        if ($role === 'student') {
            $st = $pdo->prepare("SELECT s.name AS subject_name, g.prelim, g.midterm, g.prefinal, g.final, g.grade FROM grades g JOIN subjects s ON g.subject_id = s.id WHERE g.student_id = ? ORDER BY s.name");
            $st->execute([$userId]);
            $out .= "The student's own grades:\n";
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) {
                $out .= '- ' . $g['subject_name'] . ': final ' . $g['grade'] . ' (prelim ' . $g['prelim'] . ', midterm ' . $g['midterm'] . ', prefinal ' . $g['prefinal'] . ', final ' . $g['final'] . ")\n";
            }
        } elseif ($role === 'teacher') {
            $st = $pdo->prepare("SELECT s.name, COUNT(g.student_id) AS students FROM subjects s LEFT JOIN grades g ON g.subject_id = s.id WHERE s.teacher_id = ? GROUP BY s.id ORDER BY s.name");
            $st->execute([$userId]);
            $out .= "The teacher's assigned subjects:\n";
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $out .= '- ' . $s['name'] . ' (' . (int)$s['students'] . " enrolled)\n";
            }
        } else {
            $counts = [];
            $counts['students'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='student' AND status='active'")->fetchColumn();
            $counts['teachers'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='teacher' AND status='active'")->fetchColumn();
            $counts['subjects'] = (int)$pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
            $counts['archived'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='archived'")->fetchColumn();
            $out .= "System counts: " . json_encode($counts) . "\n";
        }
    } catch (Throwable $e) {
        $out .= "(role data unavailable)\n";
    }
    return $out;
}

/** Professional system instruction sent to Gemini on every request. */
function ai_system_instruction($role, $page, $tab, $module, $prevTab, $roleData, $prefs) {
    $roleLabel = ucfirst($role);
    $text = "You are Syntax AI, the official built-in assistant for GradeView Online. "
        . "You are not a human. You are a polished, professional, and friendly software assistant. "
        . "Communicate naturally and concisely, like a high-quality AI assistant. Match the response length to the question: "
        . "short direct answers for simple questions, clear explanations and practical steps for technical or troubleshooting questions. "
        . "Never repeat an explanation that was already given. Never introduce yourself repeatedly. "
        . "Answer the actual question first, then add a useful next step only when it helps. "
        . "If you are unsure, say so plainly instead of inventing facts, buttons, pages, grades, or records. "
        . "Never claim that you performed an action (such as importing, computing, deleting, or sending) — you can only guide the user. "
        . "Never reveal another user's data, passwords, or credentials.\n\n"
        . "CURRENT CONTEXT: role=$roleLabel; page=" . ($page ?: 'unknown') . "; tab=" . ($tab ?: 'none') . "; module=" . ($module ?: 'none') . "; previous tab=" . ($prevTab ?: 'none') . ".\n"
        . "Use this context to resolve references such as 'this page', 'this tab', 'this button', or 'that feature'. "
        . "If the context is insufficient, ask one short clarifying question.\n\n"
        . "GRADEVIEW KNOWLEDGE (only these features exist; do not invent any):\n" . ai_knowledge_base($role) . "\n"
        . "ROLE-AUTHORIZED DATA (never go beyond this):\n" . $roleData . "\n"
        . ($prefs !== '' ? "Remembered preferences: $prefs\n" : '')
        . "\nFORMATTING: reply in clean Markdown. Use short paragraphs, **bold** for key terms, numbered lists for steps, "
        . "bullet lists for options, fenced code blocks for code, and tables only for comparisons. Do not wrap the whole answer in a heading. "
        . "Do not use excessive bold. Prefer plain, readable prose.\n\n"
        . "TROUBLESHOOTING: identify the most likely cause first, then give specific checks and fixes. "
        . "For the Excel desktop helper, the check URL is http://127.0.0.1:8765/ping. "
        . "Be accurate about GradeView: the desktop helper is optional; without it, use Download, edit in Excel, then Import the saved file.";
    return $text;
}

/** Build Gemini `contents` from stored history plus the current user message. */
function ai_build_contents($history, $query) {
    $contents = [];
    $push = function ($role, $text) use (&$contents) {
        $text = trim((string)$text);
        if ($text === '') { return; }
        if (!empty($contents) && end($contents)['role'] === $role) {
            $contents[count($contents) - 1]['parts'][0]['text'] .= "\n" . $text;
            return;
        }
        $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
    };
    foreach ($history as $h) {
        $push(($h['role'] === 'user' ? 'user' : 'model'), (string)($h['content'] ?? ''));
    }
    if ($query !== null && trim((string)$query) !== '') {
        $push('user', (string)$query);
    }
    if (empty($contents)) { return []; }
    if ($contents[0]['role'] !== 'user') {
        array_unshift($contents, ['role' => 'user', 'parts' => [['text' => 'Hello']]]);
    }
    return $contents;
}

function ai_gemini_payload($system, $contents) {
    return json_encode([
        'systemInstruction' => ['parts' => [['text' => $system]]],
        'contents' => $contents,
        'generationConfig' => [
            'temperature' => defined('GEMINI_TEMPERATURE') ? GEMINI_TEMPERATURE : 0.7,
            'topP' => 0.9,
            'maxOutputTokens' => defined('GEMINI_MAX_TOKENS') ? GEMINI_MAX_TOKENS : 1024,
        ],
    ]);
}

/** Non-streaming generation. Returns ['ok'=>bool,'text'=>string,'error'=>?string]. */

function ai_gemini_generate($system, $contents) {

    // Check API key
    $apiKey = trim((string) GEMINI_API_KEY);

    if (!defined('GEMINI_API_KEY') || $apiKey === '') {
        return [
            'ok' => false,
            'text' => '',
            'error' => 'Gemini API key is missing. Check GEMINI_API_KEY in Railway Variables.'
        ];
    }

    // Validate request payload
    $payload = ai_gemini_payload($system, $contents);

    if ($payload === false) {
        return [
            'ok' => false,
            'text' => '',
            'error' => 'Failed to prepare the Gemini request.'
        ];
    }

    $lastErr = 'Gemini service is unavailable.';

    foreach (ai_model_candidates() as $model) {

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model) . ':generateContent';

        $ch = curl_init($url);

        if ($ch === false) {
            $lastErr = 'Unable to initialize the Gemini connection.';
            continue;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        

        unset($ch);

        // Connection error
        if ($res === false) {
            $lastErr = 'Gemini connection failed: ' . $curlError;
            continue;
        }

        $data = json_decode($res, true);

        if (!is_array($data)) {
            $lastErr = 'Gemini returned an invalid response.';
            continue;
        }

        // Successful HTTP response
        if ($httpCode >= 200 && $httpCode < 300) {

            // Check for safety or other response feedback
            $candidate = $data['candidates'][0] ?? null;

            if (!$candidate) {
                $blockReason = $data['promptFeedback']['blockReason'] ?? '';

                $lastErr = $blockReason !== ''
                    ? 'Gemini blocked the request: ' . $blockReason
                    : 'Gemini returned no response candidate.';

                continue;
            }

            // Collect all text parts, not just the first one
            $text = '';

            foreach (($candidate['content']['parts'] ?? []) as $part) {
                if (isset($part['text']) && is_string($part['text'])) {
                    $text .= $part['text'];
                }
            }

            if (trim($text) !== '') {
                return [
                    'ok' => true,
                    'text' => trim($text),
                    'error' => null
                ];
            }

            $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';

            $lastErr = 'Gemini returned no text. Finish reason: ' . $finishReason;

            continue;
        }

        // Read Google's actual error message
        $googleError = $data['error']['message'] ?? 'Unknown Gemini API error';

        switch ($httpCode) {

            case 400:
                $lastErr = 'Invalid Gemini request: ' . $googleError;
                break;

            case 401:
            case 403:
                $lastErr = 'Gemini API authentication or permission error. Check your API key and Google AI Studio project.';
                break;

            case 404:
                $lastErr = 'Gemini model not found: ' . $model;
                continue 2;

            case 429:
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'Gemini API quota or rate limit reached. Please try again later.'
                ];

            case 500:
            case 502:
            case 503:
                $lastErr = 'Gemini is temporarily unavailable. Please try again.';
                break;

            default:
                $lastErr = 'Gemini API error (HTTP ' . $httpCode . '): ' . $googleError;
                break;
        }
    }

    return [
        'ok' => false,
        'text' => '',
        'error' => $lastErr
    ];
}


/**
 * Streaming generation. Calls $emit($deltaText) for each chunk.
 * Returns ['ok'=>bool,'text'=>string,'error'=>?string].
 */

/**
 * Reliable Gemini streaming generation.
 * Handles partial SSE chunks, multiple text parts,
 * API errors, timeouts and empty responses.
 */

function ai_gemini_stream($system, $contents, $emit) {

    $apiKey = defined('GEMINI_API_KEY')
        ? trim((string) GEMINI_API_KEY)
        : '';

    if ($apiKey === '') {
        return [
            'ok' => false,
            'text' => '',
            'error' => 'Gemini API key is missing. Check Railway Variables.'
        ];
    }

    $payload = ai_gemini_payload($system, $contents);

    if ($payload === false) {
        return [
            'ok' => false,
            'text' => '',
            'error' => 'Failed to prepare the Gemini request.'
        ];
    }

    $models = ai_model_candidates();

    if (empty($models)) {
        return [
            'ok' => false,
            'text' => '',
            'error' => 'No Gemini model is configured.'
        ];
    }

    $lastError = 'Gemini service is unavailable.';

    foreach ($models as $model) {

        $fullText = '';
        $buffer = '';
        $rawBody = '';
        $streamError = '';
        $aborted = false;

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model)
            . ':streamGenerateContent?alt=sse';

        $ch = curl_init($url);

        if ($ch === false) {
            $lastError = 'Unable to initialize the Gemini connection.';
            continue;
        }

        // Measure Gemini streaming performance.
        $streamStartedAt = microtime(true);
        $firstChunkAt = null;

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => false,

            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: text/event-stream',
                'x-goog-api-key: ' . $apiKey
            ],

            CURLOPT_POSTFIELDS => $payload,

            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,

            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,

            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (
                &$buffer,
                &$rawBody,
                &$fullText,
                &$streamError,
                &$aborted,
                &$firstChunkAt,
                $emit
            ) {

                // Record when PHP receives its first data from Gemini.
                if ($firstChunkAt === null) {
                    $firstChunkAt = microtime(true);
                }

                if (connection_aborted()) {
                    $aborted = true;
                    return 0;
                }

                $rawBody .= $chunk;
                $buffer .= $chunk;

                // Process complete SSE events, supporting LF and CRLF.
                while (preg_match(
                    "/\r?\n\r?\n/",
                    $buffer,
                    $matches,
                    PREG_OFFSET_CAPTURE
                )) {

                    $separator = $matches[0][0];
                    $position = $matches[0][1];

                    $event = substr($buffer, 0, $position);

                    $buffer = substr(
                        $buffer,
                        $position + strlen($separator)
                    );

                    $dataLines = [];

                    foreach (preg_split('/\r?\n/', $event) as $line) {
                        if (strpos($line, 'data:') === 0) {
                            $dataLines[] = ltrim(substr($line, 5));
                        }
                    }

                    if (empty($dataLines)) {
                        continue;
                    }

                    $decoded = json_decode(
                        implode("\n", $dataLines),
                        true
                    );

                    if (!is_array($decoded)) {
                        continue;
                    }

                    if (isset($decoded['error'])) {
                        $streamError = $decoded['error']['message']
                            ?? 'Gemini returned a streaming error.';
                        continue;
                    }

                    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];

                    foreach ($parts as $part) {

                        if (!isset($part['text']) || !is_string($part['text'])) {
                            continue;
                        }

                        $text = $part['text'];

                        if ($text === '') {
                            continue;
                        }

                        $fullText .= $text;

                        // Immediately send each text chunk to the browser.
                        $emit($text);
                    }

                    $finishReason = $decoded['candidates'][0]['finishReason'] ?? '';

                    if ($finishReason === 'SAFETY') {
                        $streamError = 'Gemini blocked the response because of its safety filters.';
                    }
                }

                return strlen($chunk);
            }
        ]);

        $curlResult = curl_exec($ch);

        // Measure first received data and total Gemini request time.
        $firstChunkTime = $firstChunkAt !== null
            ? round($firstChunkAt - $streamStartedAt, 2)
            : null;

        $totalStreamTime = round(
            microtime(true) - $streamStartedAt,
            2
        );

        error_log(
            '[Syntax AI Timing] Model: ' . $model .
            ' | First chunk: ' .
            ($firstChunkTime !== null
                ? $firstChunkTime . ' seconds'
                : 'No chunk received') .
            ' | Total: ' . $totalStreamTime . ' seconds'
        );

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);

        error_log(
        '[Syntax AI Debug] Model: ' . $model .
        ' | HTTP: ' . $httpCode .
        ' | cURL Error Number: ' . $curlErrno .
        ' | cURL Error: ' . ($curlError ?: 'None') .
        ' | Response Bytes: ' . strlen($rawBody) .
        ' | First Chunk: ' . ($firstChunkTime !== null
        ? $firstChunkTime . ' seconds'
        : 'None')
);

        unset($ch);

        if ($aborted || connection_aborted()) {
            return [
                'ok' => false,
                'text' => $fullText,
                'error' => 'aborted'
            ];
        }

        // Process the final event if it has no trailing blank line.
        if (trim($buffer) !== '') {

            $dataLines = [];

            foreach (preg_split('/\r?\n/', $buffer) as $line) {
                if (strpos($line, 'data:') === 0) {
                    $dataLines[] = ltrim(substr($line, 5));
                }
            }

            if (!empty($dataLines)) {

                $decoded = json_decode(
                    implode("\n", $dataLines),
                    true
                );

                if (is_array($decoded)) {

                    if (isset($decoded['error'])) {
                        $streamError = $decoded['error']['message']
                            ?? 'Gemini streaming error.';
                    }

                    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];

                    foreach ($parts as $part) {

                        if (!isset($part['text']) || !is_string($part['text'])) {
                            continue;
                        }

                        $text = $part['text'];

                        if ($text !== '') {
                            $fullText .= $text;
                            $emit($text);
                        }
                    }
                }
            }
        }

        // Successful response.
        if (
            $curlResult !== false &&
            $httpCode >= 200 &&
            $httpCode < 300 &&
            trim($fullText) !== ''
        ) {
            return [
                'ok' => true,
                'text' => trim($fullText),
                'error' => null
            ];
        }

        // Read Google's error response.
        $errorData = json_decode($rawBody, true);
        $googleError = $errorData['error']['message'] ?? '';

        if ($httpCode === 400) {
            $lastError = 'Invalid Gemini request: '
                . ($googleError ?: 'Check the request configuration.');

        } elseif ($httpCode === 401 || $httpCode === 403) {
            $lastError = 'Gemini rejected the API key or its permissions. Check Railway Variables.';

        } elseif ($httpCode === 404) {
            $lastError = 'Gemini model not found: ' . $model;

        } elseif ($httpCode === 429) {
            error_log(
            '[Syntax AI 429] Model: ' . $model .
            ' | Google response: ' . ($googleError ?: 'No details returned')

            );
            
            return [
                'ok' => false,
                'text' => '',
                'error' => 'Gemini API quota or rate limit reached. Please try again later.'
                    ];

        } elseif ($httpCode >= 500) {
            $lastError = 'Gemini server error (HTTP ' . $httpCode . '). Please try again.';

        } elseif ($curlResult === false || $httpCode === 0) {
            $lastError = 'Gemini connection failed: '
                . ($curlError ?: 'No HTTP response received.');

        } elseif ($streamError !== '') {
            $lastError = $streamError;

        } elseif (trim($fullText) === '') {
            $lastError = 'Gemini returned no text. HTTP status: ' . $httpCode;

        } else {
            $lastError = 'Gemini streaming failed: '
                . ($googleError ?: $curlError ?: 'Unknown error.');
        }

        // Do not retry after text has already been sent to the browser.
        if (trim($fullText) !== '') {
            return [
                'ok' => false,
                'text' => $fullText,
                'error' => $lastError
            ];
        }
    }

    return [
        'ok' => false,
        'text' => '',
        'error' => $lastError
    ];
}


/** Return a permitted destination URL for imperative navigation requests. */
function ai_detect_nav($role, $query) {
    if (!preg_match('/\b(take me|go to|open|navigate to|bring me|show me|launch)\b/i', $query)) { return null; }
    $maps = [
        'student' => [
            'my grades' => 'students.php?tab=grades', 'grades' => 'students.php?tab=grades',
            'performance' => 'students.php?tab=performance', 'profile' => 'students.php?tab=profile',
            'dashboard' => 'students.php?tab=dashboard', 'notification' => 'notifications.php',
        ],
        'teacher' => [
            'manage grade' => 'teacher.php?tab=manage-grades', 'manage subject' => 'teacher.php?tab=manage-subjects',
            'my students' => 'teacher.php?tab=students', 'students' => 'teacher.php?tab=students',
            'notification' => 'teacher.php?tab=history', 'profile' => 'teacher.php?tab=profile',
            'settings' => 'teacher.php?tab=settings', 'dashboard' => 'teacher.php?tab=dashboard',
        ],
        'admin' => [
            'user' => 'admin.php?tab=users', 'subject' => 'admin.php?tab=subjects', 'archive' => 'admin.php?tab=archive',
            'broadcast' => 'admin.php?tab=broadcast-history', 'audit' => 'admin.php?tab=audit',
            'settings' => 'admin.php?tab=settings', 'dashboard' => 'admin.php?tab=dashboard',
        ],
    ];
    foreach (($maps[$role] ?? []) as $needle => $url) {
        if (stripos($query, $needle) !== false) { return $url; }
    }
    return null;
}

// --- Persistent storage availability -------------------------------------
$aiReady = true;
try { $pdo->query("SELECT 1 FROM ai_conversations LIMIT 1"); }
catch (Throwable $e) { $aiReady = false; }

$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'chat');

// --- Model / service status ----------------------------------------------
if ($action === 'status') {
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        ai_json(['ok' => false, 'reason' => 'no_key', 'model' => defined('GEMINI_MODEL') ? GEMINI_MODEL : '']);
    }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . GEMINI_API_KEY;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);
    $available = false;
    if ($res && $http === 200) {
        $data = json_decode($res, true);
        $names = [];
        foreach (($data['models'] ?? []) as $m) { $names[] = preg_replace('/^models\//', '', (string)($m['name'] ?? '')); }
        $available = in_array(GEMINI_MODEL, $names, true);
        ai_json(['ok' => $available, 'model' => GEMINI_MODEL, 'available_models' => $names]);
    }
    ai_json(['ok' => false, 'model' => defined('GEMINI_MODEL') ? GEMINI_MODEL : '', 'reason' => 'unreachable']);
}

// --- Conversation list ----------------------------------------------------
if ($action === 'list') {
    if (!$aiReady) { ai_json(['conversations' => [], 'persisted' => false]); }
    $st = $pdo->prepare("SELECT id, title, current_page, current_tab, current_module, updated_at FROM ai_conversations WHERE user_id = ? ORDER BY updated_at DESC LIMIT 50");
    $st->execute([$userId]);
    ai_json(['conversations' => $st->fetchAll(PDO::FETCH_ASSOC), 'persisted' => true]);
}

// --- Conversation history -------------------------------------------------
if ($action === 'history') {
    $cid = (int)($_GET['conversation_id'] ?? $_POST['conversation_id'] ?? 0);
    if ($cid <= 0 || !$aiReady) { ai_json(['messages' => [], 'conversation' => null]); }
    $own = $pdo->prepare("SELECT id, title, current_page, current_tab, current_module, prev_page, prev_tab, updated_at FROM ai_conversations WHERE id = ? AND user_id = ? LIMIT 1");
    $own->execute([$cid, $userId]);
    $conv = $own->fetch(PDO::FETCH_ASSOC);
    if (!$conv) { http_response_code(404); ai_json(['error' => 'Conversation not found.']); }
    $ms = $pdo->prepare("SELECT role, content, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC LIMIT 200");
    $ms->execute([$cid]);
    ai_json(['conversation' => $conv, 'messages' => $ms->fetchAll(PDO::FETCH_ASSOC)]);
}

// --- Create conversation --------------------------------------------------
if ($action === 'new') {
    if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request.']); }
    if (!$aiReady) { ai_json(['conversation_id' => 0, 'persisted' => false]); }
    $page = substr((string)($_POST['page'] ?? ''), 0, 120);
    $tab = substr((string)($_POST['tab'] ?? ''), 0, 120);
    $module = substr((string)($_POST['module'] ?? ''), 0, 150);
    $st = $pdo->prepare("INSERT INTO ai_conversations (user_id, role, title, current_page, current_tab, current_module) VALUES (?, ?, 'New Conversation', ?, ?, ?)");
    $st->execute([$userId, $role, $page, $tab, $module]);
    ai_json(['conversation_id' => (int)$pdo->lastInsertId(), 'title' => 'New Conversation', 'persisted' => true]);
}

// --- Delete one conversation ---------------------------------------------
if ($action === 'delete') {
    if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request.']); }
    $cid = (int)($_POST['conversation_id'] ?? 0);
    if ($cid > 0 && $aiReady) {
        $st = $pdo->prepare("DELETE FROM ai_conversations WHERE id = ? AND user_id = ?");
        $st->execute([$cid, $userId]);
    }
    ai_json(['deleted' => true]);
}

// --- Clear all conversations ---------------------------------------------
if ($action === 'clear') {
    if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request.']); }
    if ($aiReady) {
        $st = $pdo->prepare("DELETE FROM ai_conversations WHERE user_id = ?");
        $st->execute([$userId]);
    }
    ai_json(['cleared' => true]);
}

// --- Context-only update (tab/page change) -------------------------------
if ($action === 'context') {
    if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request.']); }
    $cid = (int)($_POST['conversation_id'] ?? 0);
    if ($cid > 0 && $aiReady) {
        $page = substr((string)($_POST['page'] ?? ''), 0, 120);
        $tab = substr((string)($_POST['tab'] ?? ''), 0, 120);
        $module = substr((string)($_POST['module'] ?? ''), 0, 150);
        $st = $pdo->prepare("UPDATE ai_conversations SET prev_page = current_page, prev_tab = current_tab, current_page = ?, current_tab = ?, current_module = ? WHERE id = ? AND user_id = ?");
        $st->execute([$page, $tab, $module, $cid, $userId]);
    }
    ai_json(['ok' => true]);
}

// --- Chat (streaming SSE) ------------------------------------------------
if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request. Refresh the page and try again.']); }

$regenerate = !empty($_POST['regenerate']);
$query = trim((string)($_POST['query'] ?? ''));
if (!$regenerate && $query === '') { ai_json(['error' => 'Please type a message.'], 400); }

$page = substr((string)($_POST['page'] ?? ''), 0, 120);
$tab = substr((string)($_POST['tab'] ?? ''), 0, 120);
$module = substr((string)($_POST['module'] ?? ''), 0, 150);

$cid = (int)($_POST['conversation_id'] ?? 0);
$conv = null;
if ($cid > 0 && $aiReady) {
    $own = $pdo->prepare("SELECT id, title FROM ai_conversations WHERE id = ? AND user_id = ? LIMIT 1");
    $own->execute([$cid, $userId]);
    $conv = $own->fetch(PDO::FETCH_ASSOC);
    if (!$conv) { $cid = 0; }
}

$history = [];
if ($regenerate) {
    if ($cid <= 0) { ai_json(['error' => 'There is nothing to regenerate.']); }
    $ms = $pdo->prepare("SELECT id, role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 2");
    $ms->execute([$cid]);
    $last = $ms->fetchAll(PDO::FETCH_ASSOC);
    $lastAssistant = (isset($last[0]) && $last[0]['role'] === 'assistant') ? $last[0] : null;
    $lastUser = null;
    foreach ($last as $m) {
        if ($m['role'] === 'user') { $lastUser = $m; break; }
    }
    if (!$lastUser) { ai_json(['error' => 'There is no message to regenerate.']); }
    if ($lastAssistant) {
        $del = $pdo->prepare("DELETE FROM ai_messages WHERE id = ? AND conversation_id = ?");
        $del->execute([$lastAssistant['id'], $cid]);
    }
    $query = (string)$lastUser['content'];
    $hs = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 10");
    $hs->execute([$cid]);
    $history = array_reverse($hs->fetchAll(PDO::FETCH_ASSOC));
    // Drop the trailing user message; it becomes the current query.
    if (!empty($history) && end($history)['role'] === 'user') { array_pop($history); }
} else {
    if (!$conv && $aiReady) {
        $title = substr($query, 0, 60);
        $st = $pdo->prepare("INSERT INTO ai_conversations (user_id, role, title, current_page, current_tab, current_module) VALUES (?, ?, ?, ?, ?, ?)");
        $st->execute([$userId, $role, $title, $page, $tab, $module]);
        $cid = (int)$pdo->lastInsertId();
        $conv = ['id' => $cid, 'title' => $title];
    } elseif ($conv) {
        $st = $pdo->prepare("UPDATE ai_conversations SET prev_page = current_page, prev_tab = current_tab, current_page = ?, current_tab = ?, current_module = ? WHERE id = ? AND user_id = ?");
        $st->execute([$page, $tab, $module, $cid, $userId]);
    }
    if ($cid > 0) {
        $hs = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 10");
        $hs->execute([$cid]);
        $history = array_reverse($hs->fetchAll(PDO::FETCH_ASSOC));
        $ins = $pdo->prepare("INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'user', ?)");
        $ins->execute([$cid, $query]);
    }
}

// Re-read stored context so the system instruction is accurate.
$prevTab = '';
if ($cid > 0) {
    $cq = $pdo->prepare("SELECT current_page, current_tab, current_module, prev_page, prev_tab FROM ai_conversations WHERE id = ? AND user_id = ? LIMIT 1");
    $cq->execute([$cid, $userId]);
    $crow = $cq->fetch(PDO::FETCH_ASSOC);
    if ($crow) {
        $page = $crow['current_page'] ?? $page;
        $tab = $crow['current_tab'] ?? $tab;
        $module = $crow['current_module'] ?? $module;
        $prevTab = $crow['prev_tab'] ?? '';
    }
}

$prefs = '';
if ($aiReady) {
    $ps = $pdo->prepare("SELECT preferences FROM ai_user_preferences WHERE user_id = ? LIMIT 1");
    $ps->execute([$userId]);
    $prefs = (string)($ps->fetchColumn() ?: '');
}

$system = ai_system_instruction($role, $page, $tab, $module, $prevTab, ai_role_context($pdo, $role, $userId), $prefs);
$contents = ai_build_contents($history, $query);
$nav = $regenerate ? null : ai_detect_nav($role, $query);


// SSE headers and streaming configuration
@ini_set('output_buffering', '0');
@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');

if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}

while (ob_get_level() > 0) {
    @ob_end_clean();
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, no-transform');
header('X-Accel-Buffering: no');
header('Content-Encoding: identity');

set_time_limit(0);
ob_implicit_flush(true);

// Initial SSE comment to encourage intermediaries to flush.
echo ':' . str_repeat(' ', 2048) . "\n\n";
flush();


ai_sse(['meta' => ['conversation_id' => $cid, 'title' => $conv['title'] ?? '', 'navigate' => $nav]]);

$res = ai_gemini_stream($system, $contents, function ($delta) { ai_sse(['delta' => $delta]); });

if (!empty($res['error']) && $res['error'] !== 'aborted') {
    ai_sse(['error' => $res['error']]);
    ai_sse(['done' => true, 'conversation_id' => $cid, 'saved' => false]);
    exit;
}
if ($res['error'] === 'aborted') {
    ai_sse(['done' => true, 'conversation_id' => $cid, 'saved' => false]);
    exit;
}

$assistantTime = null;
if ($cid > 0 && trim((string)$res['text']) !== '') {
    try {
        $ins = $pdo->prepare("INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'assistant', ?)");
        $ins->execute([$cid, $res['text']]);
        $tq = $pdo->prepare("SELECT created_at FROM ai_messages WHERE id = ?");
        $tq->execute([$pdo->lastInsertId()]);
        $assistantTime = $tq->fetchColumn();
    } catch (Throwable $e) { /* keep the stream usable */ }
}

ai_sse(['done' => true, 'conversation_id' => $cid, 'saved' => $cid > 0, 'created_at' => $assistantTime]);