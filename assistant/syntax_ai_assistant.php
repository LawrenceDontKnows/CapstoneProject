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

/** Static, accurate knowledge base built from the real GradeView modules. */
function ai_knowledge_base($role) {
    $common = "GradeView Online is a student grade management system with Admin, Teacher and Student dashboards. "
        . "Grades are stored per student per subject. Teachers import Excel grade sheets, edit them, and compute grades. "
        . "Students see only their own grades. Notifications and broadcasts keep users updated. ";

    $admin = "ADMIN modules: Dashboard (system statistics + Broadcast Notification); Users (add/edit/archive/restore/purge users, filter by role); "
        . "Subjects (create subjects, import enrollees, edit/delete, view enrolled students); Archive (archived users, restore/purge); "
        . "Broadcast History (past announcements); Audit Log (system changes, revert updates); Settings (My Profile, Branding & Policy, Email/SMTP, Theme Colors, Broadcast Editor). ";
    $teacher = "TEACHER modules: Dashboard (class lists and counts); My Students (search/filter, enroll students, view performance); Settings; My Profile; "
        . "Manage Grade (select subject, Import Excel File, View read-only, Open in Excel via desktop helper, Download, Compute, Delete; Imported Grade Files table); "
        . "Manage Subjects (create subjects, view enrolled students); Notification History. ";
    $student = "STUDENT modules: Dashboard (grade summary, statistics); My Grades (grades by subject, grading periods, print grade slip); "
        . "Academic Performance (charts and analysis); My Profile (edit profile and password); Notifications. ";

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
            $st = $pdo->prepare("SELECT g.subject_id, s.name AS subject_name, g.prelim, g.midterm, g.prefinal, g.final, g.grade, g.remarks FROM grades g JOIN subjects s ON g.subject_id = s.id WHERE g.student_id = ? ORDER BY s.name");
            $st->execute([$userId]);
            $out .= "Student's own grades:\n";
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $g) {
                $out .= '- ' . $g['subject_name'] . ': final ' . $g['grade'] . ' (prelim ' . $g['prelim'] . ', midterm ' . $g['midterm'] . ', prefinal ' . $g['prefinal'] . ', final ' . $g['final'] . ')\n';
            }
        } elseif ($role === 'teacher') {
            $st = $pdo->prepare("SELECT s.name, COUNT(g.student_id) AS students FROM subjects s LEFT JOIN grades g ON g.subject_id = s.id WHERE s.teacher_id = ? GROUP BY s.id ORDER BY s.name");
            $st->execute([$userId]);
            $out .= "Teacher's assigned subjects:\n";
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

/** Return a permitted destination URL for imperative navigation requests. */
function ai_detect_nav($role, $query) {
    if (!preg_match('/\b(take me|go to|open|navigate to|bring me|show me|launch)\b/i', $query)) {
        return null;
    }
    $maps = [
        'student' => [
            'my grades' => 'students.php?tab=grades',
            'grades' => 'students.php?tab=grades',
            'performance' => 'students.php?tab=performance',
            'profile' => 'students.php?tab=profile',
            'dashboard' => 'students.php?tab=dashboard',
            'notification' => 'notifications.php',
        ],
        'teacher' => [
            'manage grade' => 'teacher.php?tab=manage-grades',
            'manage subject' => 'teacher.php?tab=manage-subjects',
            'my students' => 'teacher.php?tab=students',
            'students' => 'teacher.php?tab=students',
            'notification' => 'teacher.php?tab=history',
            'profile' => 'teacher.php?tab=profile',
            'settings' => 'teacher.php?tab=settings',
            'dashboard' => 'teacher.php?tab=dashboard',
        ],
        'admin' => [
            'user' => 'admin.php?tab=users',
            'subject' => 'admin.php?tab=subjects',
            'archive' => 'admin.php?tab=archive',
            'broadcast' => 'admin.php?tab=broadcast-history',
            'audit' => 'admin.php?tab=audit',
            'settings' => 'admin.php?tab=settings',
            'dashboard' => 'admin.php?tab=dashboard',
        ],
    ];
    foreach (($maps[$role] ?? []) as $needle => $url) {
        if (stripos($query, $needle) !== false) { return $url; }
    }
    return null;
}

function ai_call_gemini($prompt) {
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') { return ''; }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY;
    $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $res = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res && $http === 200) {
        $data = json_decode($res, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return is_string($text) ? trim($text) : '';
    }
    return '';
}

function ai_call_pollinations($prompt) {
    $url = 'https://text.pollinations.ai/' . rawurlencode($prompt);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $res = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return ($res && $http === 200 && trim($res) !== '') ? trim($res) : '';
}

function ai_local_answer($role, $query, $context) {
    $q = strtolower($query);
    $name = trim((string)($_SESSION['first_name'] ?? ''));
    if (preg_match('/\b(what can you do|help|capabilit|who are you|syntax)\b/', $q)) {
        return "I am <strong>Syntax AI</strong>, the built-in GradeView Online assistant. I can explain features, guide you step by step, and answer questions about your current page. I can also remember our conversation while you move around the app. Ask me things like <em>\"How do I import grades?\"</em> or <em>\"Where can I see my grades?\"</em>";
    }
    if ($role === 'student') {
        if (preg_match('/\b(grade|status|average|performance|standing)\b/', $q)) {
            return "Your grades are in <strong>My Grades</strong>. Open it from the Student Dashboard sidebar; grades are grouped by subject and update automatically after your teacher computes them. For charts and trends, open <strong>Academic Performance</strong>.";
        }
        if (preg_match('/\b(notif|announce)\b/', $q)) {
            return "Open <strong>Notifications</strong> from the sidebar to read announcements and grade updates. Unread items are highlighted.";
        }
    } elseif ($role === 'teacher') {
        if (preg_match('/\b(import|excel|upload|compute|grade)\b/', $q)) {
            return "Go to <strong>Manage Grade</strong>: select a subject, click <strong>Import Excel File</strong>, then use <strong>Open</strong> (desktop helper) or <strong>Download</strong> to edit, and click <strong>Compute</strong> to save the official grades. Only students enrolled in that subject are updated.";
        }
    } else {
        if (preg_match('/\b(user|student|teacher|account)\b/', $q)) {
            return "Use <strong>Users</strong> to add, edit, archive, restore, or purge accounts. Use <strong>Subjects</strong> to create subjects and import enrollees.";
        }
    }
    return "I can help with that. Based on your current page, tell me what you would like to do and I will guide you step by step. If I am not sure, I will say so instead of guessing.";
}

// --- Persistent storage availability -------------------------------------
$aiReady = true;
try { $pdo->query("SELECT 1 FROM ai_conversations LIMIT 1"); }
catch (Throwable $e) { $aiReady = false; }

$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'chat');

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
        $prevPage = substr((string)($_POST['prev_page'] ?? ''), 0, 120);
        $prevTab = substr((string)($_POST['prev_tab'] ?? ''), 0, 120);
        $st = $pdo->prepare("UPDATE ai_conversations SET prev_page = current_page, prev_tab = current_tab, current_page = ?, current_tab = ?, current_module = ? WHERE id = ? AND user_id = ?");
        $st->execute([$page, $tab, $module, $cid, $userId]);
    }
    ai_json(['ok' => true]);
}

// --- Chat ----------------------------------------------------------------
if (!ai_csrf_ok()) { http_response_code(403); ai_json(['error' => 'Invalid request. Refresh the page and try again.']); }

$query = trim((string)($_POST['query'] ?? ''));
if ($query === '') { ai_json(['error' => 'Please type a message.'], 400); }

// Long-term preference: "remember that ..."
if (preg_match('/^remember that\s+(.+)$/is', $query, $m)) {
    $pref = trim($m[1]);
    if ($aiReady) {
        $st = $pdo->prepare("INSERT INTO ai_user_preferences (user_id, preferences) VALUES (?, ?) ON DUPLICATE KEY UPDATE preferences = VALUES(preferences)");
        $st->execute([$userId, $pref]);
    }
    ai_json(['recommendation' => 'Got it. I will remember that for our future conversations.', 'conversation_id' => 0, 'persisted' => $aiReady]);
}

$page = substr((string)($_POST['page'] ?? ''), 0, 120);
$tab = substr((string)($_POST['tab'] ?? ''), 0, 120);
$module = substr((string)($_POST['module'] ?? ''), 0, 150);
$prevPage = substr((string)($_POST['prev_page'] ?? ''), 0, 120);
$prevTab = substr((string)($_POST['prev_tab'] ?? ''), 0, 120);

$cid = (int)($_POST['conversation_id'] ?? 0);
$conv = null;
if ($cid > 0 && $aiReady) {
    $own = $pdo->prepare("SELECT id, title FROM ai_conversations WHERE id = ? AND user_id = ? LIMIT 1");
    $own->execute([$cid, $userId]);
    $conv = $own->fetch(PDO::FETCH_ASSOC);
    if (!$conv) { $cid = 0; }
}

if (!$conv && $aiReady) {
    $title = substr($query, 0, 60);
    $st = $pdo->prepare("INSERT INTO ai_conversations (user_id, role, title, current_page, current_tab, current_module, prev_page, prev_tab) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $st->execute([$userId, $role, $title, $page, $tab, $module, $prevPage, $prevTab]);
    $cid = (int)$pdo->lastInsertId();
    $conv = ['id' => $cid, 'title' => $title];
} elseif ($conv) {
    $st = $pdo->prepare("UPDATE ai_conversations SET prev_page = current_page, prev_tab = current_tab, current_page = ?, current_tab = ?, current_module = ? WHERE id = ? AND user_id = ?");
    $st->execute([$page, $tab, $module, $cid, $userId]);
}

// Re-read the stored context so "previous page/tab" is accurate.
if ($cid > 0) {
    $cq = $pdo->prepare("SELECT current_page, current_tab, current_module, prev_page, prev_tab FROM ai_conversations WHERE id = ? AND user_id = ? LIMIT 1");
    $cq->execute([$cid, $userId]);
    $crow = $cq->fetch(PDO::FETCH_ASSOC);
    if ($crow) {
        $page = $crow['current_page'] ?? $page;
        $tab = $crow['current_tab'] ?? $tab;
        $module = $crow['current_module'] ?? $module;
        $prevPage = $crow['prev_page'] ?? '';
        $prevTab = $crow['prev_tab'] ?? '';
    }
}

// Recent history for conversational continuity.
$history = [];
if ($cid > 0) {
    $hs = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 14");
    $hs->execute([$cid]);
    $history = array_reverse($hs->fetchAll(PDO::FETCH_ASSOC));
}

$prefs = '';
if ($aiReady) {
    $ps = $pdo->prepare("SELECT preferences FROM ai_user_preferences WHERE user_id = ? LIMIT 1");
    $ps->execute([$userId]);
    $prefs = (string)($ps->fetchColumn() ?: '');
}

$roleData = ai_role_context($pdo, $role, $userId);
$kb = ai_knowledge_base($role);

$historyText = '';
foreach ($history as $h) {
    $historyText .= ($h['role'] === 'user' ? 'User: ' : 'Assistant: ') . $h['content'] . "\n";
}

$prompt = "You are Syntax AI, the built-in assistant for GradeView Online. "
    . "Current user role: $role. Current page: " . ($page ?: 'unknown') . ". Current tab: " . ($tab ?: 'none') . ". Current module: " . ($module ?: 'none') . ". Previous tab: " . ($prevTab ?: 'none') . ".\n"
    . "SYSTEM KNOWLEDGE (only these features actually exist; do not invent features):\n$kb\n"
    . "ROLE-AUTHORIZED DATA (never reveal data outside this):\n$roleData\n"
    . ($prefs !== '' ? "Remembered user preferences: $prefs\n" : '')
    . "CONVERSATION SO FAR:\n$historyText\n"
    . "USER MESSAGE: $query\n\n"
    . "Answer in beginner-friendly language. Use simple HTML (<strong>, <br>, <ul>, <li>, <code>) and numbered steps when helpful. "
    . "Resolve references like 'this page', 'this tab', 'that feature' using the current page/tab above. "
    . "If you do not know something, say so. Never invent grades, records, or features. Never expose other users' data.";

$answer = ai_call_gemini($prompt);
if ($answer === '') { $answer = ai_call_pollinations($prompt); }
if ($answer === '') { $answer = ai_local_answer($role, $query, $roleData); }

$nav = ai_detect_nav($role, $query);

if ($cid > 0) {
    try {
        $ins = $pdo->prepare("INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'user', ?)");
        $ins->execute([$cid, $query]);
        $ins = $pdo->prepare("INSERT INTO ai_messages (conversation_id, role, content) VALUES (?, 'assistant', ?)");
        $ins->execute([$cid, $answer]);
    } catch (Throwable $e) { /* keep responding even if persistence fails */ }
}

ai_json([
    'recommendation' => $answer,
    'conversation_id' => $cid,
    'title' => $conv['title'] ?? '',
    'navigate' => $nav,
    'persisted' => $aiReady,
]);