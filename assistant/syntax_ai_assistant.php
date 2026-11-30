<?php
include '../includes/conn.php';
include '../includes/functions.php';
include '../includes/ai_config.php';

validateSession();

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
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'text' => '', 'error' => 'The AI service is not configured. Set GEMINI_API_KEY on the server.'];
    }
    $payload = ai_gemini_payload($system, $contents);
    $lastErr = 'The AI service is unavailable.';
    foreach (ai_model_candidates() as $model) {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . GEMINI_API_KEY;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        $res = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($res && $http === 200) {
            $data = json_decode($res, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if (is_string($text) && trim($text) !== '') { return ['ok' => true, 'text' => trim($text), 'error' => null]; }
            $lastErr = 'The AI service returned an empty response.';
        } else {
            $j = $res ? json_decode($res, true) : null;
            $msg = $j['error']['message'] ?? ($curlErr !== '' ? $curlErr : "HTTP $http");
            if (in_array($http, [400, 401, 403, 404], true)) {
                $lastErr = $http === 401 || $http === 403
                    ? 'The AI service rejected the API key. Check GEMINI_API_KEY.'
                    : 'The configured AI model is not available for this API key.';
                continue;
            }
            if ($http === 429) { return ['ok' => false, 'text' => '', 'error' => 'The AI service is receiving too many requests. Please try again in a moment.']; }
            $lastErr = 'The AI service failed: ' . $msg;
        }
    }
    return ['ok' => false, 'text' => '', 'error' => $lastErr];
}

/**
 * Streaming generation. Calls $emit($deltaText) for each chunk.
 * Returns ['ok'=>bool,'text'=>string,'error'=>?string].
 */
function ai_gemini_stream($system, $contents, $emit) {
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'text' => '', 'error' => 'The AI service is not configured. Set GEMINI_API_KEY on the server.'];
    }
    $payload = ai_gemini_payload($system, $contents);
    $lastErr = 'The AI service is unavailable.';
    foreach (ai_model_candidates() as $model) {
        $full = '';
        $emitted = false;
        $streamErr = '';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':streamGenerateContent?alt=sse&key=' . GEMINI_API_KEY;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$full, &$emitted, &$streamErr, $emit) {
            if (connection_aborted()) { return -1; }
            foreach (preg_split('/\r?\n/', $chunk) as $line) {
                if (strpos($line, 'data:') !== 0) { continue; }
                $j = json_decode(trim(substr($line, 5)), true);
                if (!is_array($j)) { continue; }
                if (isset($j['error'])) { $streamErr = $j['error']['message'] ?? 'AI error'; continue; }
                $t = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
                if (is_string($t) && $t !== '') {
                    $full .= $t;
                    if (!$emitted) { $emitted = true; }
                    $emit($t);
                }
            }
            return strlen($chunk);
        });
        curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if (connection_aborted()) { return ['ok' => false, 'text' => $full, 'error' => 'aborted']; }
        if ($http === 200 && trim($full) !== '') { return ['ok' => true, 'text' => $full, 'error' => null]; }
        if (!$emitted && in_array($http, [400, 401, 403, 404], true)) {
            $lastErr = ($http === 401 || $http === 403)
                ? 'The AI service rejected the API key. Check GEMINI_API_KEY.'
                : 'The configured AI model is not available for this API key.';
            continue;
        }
        if ($http === 429) { return ['ok' => false, 'text' => $full, 'error' => 'The AI service is receiving too many requests. Please try again in a moment.']; }
        $lastErr = $streamErr !== '' ? $streamErr : ($curlErr !== '' ? $curlErr : "HTTP $http");
        if ($emitted) { return ['ok' => false, 'text' => $full, 'error' => $lastErr]; }
    }
    return ['ok' => false, 'text' => '', 'error' => $lastErr];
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
    curl_close($ch);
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
    $hs = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 20");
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
        $hs = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 20");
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

// SSE headers
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
@ini_set('zlib.output_compression', '0');
set_time_limit(0);
while (ob_get_level() > 0) { ob_end_flush(); }
ob_implicit_flush(true);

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

if ($cid > 0 && trim((string)$res['text']) !== '') {
    try {
        $ins = $pdo->prepare("INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'assistant', ?)");
        $ins->execute([$cid, $res['text']]);
    } catch (Throwable $e) { /* keep the stream usable */ }
}

ai_sse(['done' => true, 'conversation_id' => $cid, 'saved' => $cid > 0]);