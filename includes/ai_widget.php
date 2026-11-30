<?php
// Shared GradeView AI assistant widget. Included by footer.php for logged-in
// Admin / Teacher / Student accounts only.
$gvRole = (string)($_SESSION['role'] ?? 'student');
$gvCsrf = (string)($_SESSION['csrf_token'] ?? '');
$gvSuggestions = [
    'student' => [
        ['Overall Status', 'What is my overall status?'],
        ['My Grades', 'Where can I see my grades?'],
        ['Grade Trends', 'Analyze my grade trends'],
        ['Improve', 'How can I improve my grades?'],
    ],
    'teacher' => [
        ['Import Grades', 'How do I import grades?'],
        ['Compute', 'How do I compute grades?'],
        ['Manage Subjects', 'How do I manage my subjects?'],
        ['Enrolled Students', 'How do I view enrolled students?'],
    ],
    'admin' => [
        ['Add User', 'How do I add a new student?'],
        ['Subjects', 'How do I create a subject?'],
        ['Broadcast', 'How do I send a broadcast?'],
        ['Audit Log', 'What is the audit log?'],
    ],
];
$gvSuggestions = $gvSuggestions[$gvRole] ?? $gvSuggestions['student'];
?>
<div class="ai-chat-widget no-print" id="gvAiWidget" data-role="<?php echo htmlspecialchars($gvRole, ENT_QUOTES, 'UTF-8'); ?>" data-csrf="<?php echo htmlspecialchars($gvCsrf, ENT_QUOTES, 'UTF-8'); ?>">
    <div id="gvAiContainer">
        <div class="ai-chat-header">
            <span class="fw-bold"><i class="fas fa-robot me-2"></i>Syntax AI</span>
            <div class="d-flex gap-2 align-items-center">
                <button class="btn btn-sm text-white p-1 border-0" id="gvAiHistoryBtn" title="Conversations"><i class="fas fa-clock"></i></button>
                <button class="btn btn-sm text-white p-1 border-0" id="gvAiNewBtn" title="New conversation"><i class="fas fa-plus"></i></button>
                <button class="btn btn-sm text-white p-1 border-0" id="gvAiCloseBtn" title="Close"><i class="fas fa-times"></i></button>
            </div>
        </div>

        <div id="gvAiMessages" class="gv-ai-messages">
            <div class="chat-bubble ai shadow-sm">Hi! I am Syntax, your GradeView assistant. I can explain this page, guide you step by step, and remember our conversation as you move around the app.</div>
        </div>
        <button id="gvAiScrollLatest" class="gv-ai-scroll-latest d-none">New messages &darr;</button>

        <div class="px-3 pt-2 d-flex justify-content-between align-items-center mb-1">
            <small class="text-muted fw-bold" style="font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px;">Suggestions</small>
            <button class="btn btn-link btn-sm p-0 text-decoration-none" id="gvAiSuggestToggle" title="Toggle suggestions" style="color: #6366f1;">
                <i class="fas fa-minus" id="gvAiSuggestIcon" style="font-size: 0.8rem;"></i>
            </button>
        </div>
        <div id="gvAiSuggestions" class="px-3 pb-2 d-flex flex-wrap gap-2">
            <?php foreach ($gvSuggestions as $sg): ?>
                <button class="ai-suggestion-btn gv-ai-suggestion" data-query="<?php echo htmlspecialchars($sg[1], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($sg[0], ENT_QUOTES, 'UTF-8'); ?></button>
            <?php endforeach; ?>
        </div>

        <div class="gv-ai-input">
            <textarea id="gvAiInput" rows="1" placeholder="Ask about this page or feature..."></textarea>
            <button class="btn btn-primary" id="gvAiSendBtn" title="Send"><i class="fas fa-paper-plane"></i></button>
        </div>
    </div>

    <div id="gvAiSidePanel" class="gv-ai-side d-none">
        <div class="gv-ai-side-head">
            <span class="gv-ai-side-title"><i class="fas fa-comments me-2"></i>Previous chats</span>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-light" id="gvAiSideNewBtn" title="New chat"><i class="fas fa-plus"></i></button>
                <button class="btn btn-sm btn-light" id="gvAiSideCloseBtn" title="Close"><i class="fas fa-times"></i></button>
            </div>
        </div>
        <div id="gvAiHistoryList" class="gv-ai-side-list"></div>
        <div class="gv-ai-side-foot">
            <button class="btn btn-sm btn-outline-danger w-100" id="gvAiClearBtn"><i class="fas fa-trash me-1"></i>Clear all history</button>
        </div>
    </div>

    <button class="btn btn-primary rounded-circle shadow-lg" id="gvAiToggleBtn" style="width: 60px; height: 60px;" title="Open assistant">
        <i class="fas fa-comment-dots fa-lg"></i>
    </button>
</div>

<div class="modal fade" id="gvAiConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content gv-ai-confirm">
            <div class="modal-body text-center">
                <div class="gv-ai-confirm-icon"><i class="fas fa-trash"></i></div>
                <h6 class="gv-ai-confirm-title" id="gvAiConfirmTitle">Clear all conversations?</h6>
                <p class="gv-ai-confirm-text" id="gvAiConfirmText">This cannot be undone.</p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-danger flex-fill" id="gvAiConfirmOk">Clear all</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    #gvAiContainer {
        width: 390px;
        height: 500px;
        max-width: calc(100vw - 24px);
        max-height: calc(100vh - 110px);
        background: #ffffff;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
        display: none;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        position: relative;
    }
    #gvAiWidget .ai-chat-header { border-radius: 18px 18px 0 0; }
    .gv-ai-messages {
        flex-grow: 1;
        padding: 14px;
        overflow-y: auto;
        background: #f8fafc;
        display: flex;
        flex-direction: column;
        gap: 10px;
        scroll-behavior: smooth;
    }
    .gv-ai-messages .chat-bubble { max-width: 90%; font-size: 0.9rem; line-height: 1.5; position: relative; }
    .gv-ai-messages .chat-bubble.ai { background: #e0e7ff; color: #1e1b4b; }
    .gv-ai-messages .chat-bubble.user { background: #6366f1; color: #fff; }
    .gv-ai-messages .chat-bubble h1, .gv-ai-messages .chat-bubble h2, .gv-ai-messages .chat-bubble h3 { font-size: 1rem; margin: 6px 0 4px; font-weight: 700; }
    .gv-ai-messages .chat-bubble p { margin: 4px 0; }
    .gv-ai-messages .chat-bubble ul, .gv-ai-messages .chat-bubble ol { margin: 4px 0 4px 18px; padding: 0; }
    .gv-ai-messages .chat-bubble li { margin: 2px 0; }
    .gv-ai-messages .chat-bubble code { background: rgba(15,23,42,0.08); border-radius: 4px; padding: 1px 4px; font-size: 0.85em; }
    .gv-ai-messages .chat-bubble pre { background: #0f172a; color: #e2e8f0; border-radius: 8px; padding: 8px 10px; overflow-x: auto; margin: 6px 0; }
    .gv-ai-messages .chat-bubble pre code { background: transparent; color: inherit; padding: 0; }
    .gv-ai-messages .chat-bubble table { border-collapse: collapse; width: 100%; margin: 6px 0; font-size: 0.82rem; }
    .gv-ai-messages .chat-bubble th, .gv-ai-messages .chat-bubble td { border: 1px solid #c7d2fe; padding: 4px 6px; text-align: left; }
    .gv-ai-messages .chat-bubble th { background: rgba(99,102,241,0.12); }
    .gv-ai-messages .chat-bubble a { color: #4338ca; text-decoration: underline; }
    .gv-ai-messages .chat-bubble.typing .dot {
        display: inline-block; width: 6px; height: 6px; margin: 0 1px;
        border-radius: 50%; background: #6366f1; animation: gvAiBlink 1.2s infinite;
    }
    .gv-ai-messages .chat-bubble.typing .dot:nth-child(2) { animation-delay: 0.2s; }
    .gv-ai-messages .chat-bubble.typing .dot:nth-child(3) { animation-delay: 0.4s; }
    @keyframes gvAiBlink { 0%, 80%, 100% { opacity: 0.25; } 40% { opacity: 1; } }
    .gv-ai-actions { display: flex; gap: 6px; margin-top: 6px; }
    .gv-ai-act { border: 1px solid #c7d2fe; background: rgba(255,255,255,0.6); color: #4338ca; border-radius: 6px; padding: 2px 7px; font-size: 0.7rem; cursor: pointer; }
    .gv-ai-act:hover { background: #fff; }
    .gv-ai-scroll-latest {
        position: absolute; left: 50%; transform: translateX(-50%); bottom: 96px;
        border: 1px solid #c7d2fe; background: #eef2ff; color: #4338ca;
        border-radius: 20px; padding: 4px 12px; font-size: 0.75rem; font-weight: 600;
        box-shadow: 0 6px 16px rgba(79, 70, 229, 0.2);
    }
    .gv-ai-input { display: flex; gap: 8px; padding: 10px 12px; border-top: 1px solid #e2e8f0; background: #fff; align-items: flex-end; }
    .gv-ai-input textarea {
        flex: 1; resize: none; border: 1px solid #cbd5e1; border-radius: 12px;
        padding: 9px 12px; font-size: 0.9rem; max-height: 96px; outline: none;
    }
    .gv-ai-input textarea:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,0.15); }
    .gv-ai-input .btn { width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0; }
    .gv-ai-time { display: block; margin-top: 4px; font-size: 0.65rem; opacity: 0.65; font-weight: 600; letter-spacing: 0.02em; }
    .gv-ai-side {
        position: absolute;
        right: calc(100% + 12px);
        bottom: 0;
        width: 310px;
        max-height: 500px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        z-index: 1057;
    }
    .gv-ai-side-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 12px 14px;
        background: linear-gradient(135deg, #6366f1, #22d3ee);
        color: #ffffff;
    }
    .gv-ai-side-title { font-weight: 700; font-size: 0.9rem; white-space: nowrap; }
    .gv-ai-side-head .btn-light { background: rgba(255, 255, 255, 0.2); color: #ffffff; border: 0; }
    .gv-ai-side-head .btn-light:hover { background: rgba(255, 255, 255, 0.35); color: #ffffff; }
    .gv-ai-side-list { flex: 1; overflow-y: auto; background: #f8fafc; min-height: 120px; }
    .gv-ai-side-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 12px;
        border-bottom: 1px solid #e2e8f0;
        cursor: pointer;
    }
    .gv-ai-side-item:hover { background: #eef2ff; }
    .gv-ai-side-item.active { background: #e0e7ff; box-shadow: inset 3px 0 0 #6366f1; }
    .gv-ai-side-item .gv-ai-side-text { flex: 1; min-width: 0; }
    .gv-ai-side-item .gv-ai-side-name {
        font-size: 0.82rem;
        font-weight: 600;
        color: #1e293b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .gv-ai-side-item .gv-ai-side-date { font-size: 0.68rem; color: #64748b; margin-top: 2px; }
    .gv-ai-side-item .gv-ai-side-del { border: 0; background: transparent; color: #ef4444; padding: 2px 4px; }
    .gv-ai-side-foot { padding: 10px 12px; border-top: 1px solid #e2e8f0; background: #ffffff; }
    .gv-ai-empty { padding: 18px 14px; text-align: center; color: #64748b; font-size: 0.8rem; }
    .gv-ai-confirm .modal-content { border: 0; border-radius: 16px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.3); }
    .gv-ai-confirm-icon {
        width: 54px; height: 54px; border-radius: 50%;
        margin: 0 auto 10px; display: flex; align-items: center; justify-content: center;
        font-size: 1.3rem; color: #ffffff;
        background: linear-gradient(135deg, #ef4444, #f97316);
        box-shadow: 0 10px 24px rgba(239, 68, 68, 0.35);
    }
    .gv-ai-confirm-title { font-weight: 700; color: #1e293b; margin-bottom: 4px; }
    .gv-ai-confirm-text { font-size: 0.82rem; color: #64748b; margin-bottom: 14px; }
    @media (max-width: 480px) {
        #gvAiContainer { width: calc(100vw - 16px); height: calc(100vh - 90px); }
        .gv-ai-messages .chat-bubble { max-width: 94%; }
    }
    @media (max-width: 720px) {
        .gv-ai-side { position: fixed; right: 8px; bottom: 80px; width: min(340px, calc(100vw - 16px)); max-height: 60vh; }
    }
</style>

<script>
(function () {
    if (window.__gvAiLoaded) { return; }
    window.__gvAiLoaded = true;

    var widget = document.getElementById('gvAiWidget');
    if (!widget) { return; }
    var role = widget.getAttribute('data-role') || 'student';
    var csrf = widget.getAttribute('data-csrf') || '';
    var state = { cid: 0, sending: false, currentTab: '', prevTab: '', prevPage: '', abort: null, statusChecked: false };
    var MODULES = {
        'students.php': { dashboard: 'Dashboard', grades: 'My Grades', performance: 'Academic Performance', profile: 'My Profile' },
        'teacher.php': { dashboard: 'Dashboard', students: 'My Students', settings: 'Settings', profile: 'My Profile', 'manage-grades': 'Manage Grade', 'manage-subjects': 'Manage Subjects', history: 'Notification History' },
        'admin.php': { dashboard: 'Dashboard', users: 'User Management', subjects: 'Subject Management', archive: 'Archive', 'broadcast-history': 'Broadcast History', audit: 'Audit Log', settings: 'Settings' }
    };

    function $(id) { return document.getElementById(id); }
    function pageName() { return (location.pathname.split('/').pop() || ''); }
    function activeTab() {
        var el = document.querySelector('.tab-pane.show.active');
        if (el && el.id) { return el.id; }
        var pill = document.querySelector('.tab-pane.show.active[id^="pills-"]');
        return pill ? pill.id : '';
    }
    function moduleName(page, tab) {
        var map = MODULES[page] || {};
        if (map[tab]) { return map[tab]; }
        return tab ? tab.replace(/-/g, ' ') : 'Dashboard';
    }
    function context() {
        var page = pageName();
        var tab = state.currentTab || activeTab();
        return { page: page, tab: tab, module: moduleName(page, tab), prev_page: state.prevPage || '', prev_tab: state.prevTab || '' };
    }
    function post(params) {
        var body = new URLSearchParams(params);
        body.set('csrf_token', csrf);
        return fetch('assistant/syntax_ai_assistant.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        }).then(function (r) { return r.json(); });
    }
    function gvAskConfirm(title, text, okLabel, onOk) {
        var el = document.getElementById('gvAiConfirmModal');
        if (!el || typeof bootstrap === 'undefined') {
            if (confirm(text || title)) { onOk(); }
            return;
        }
        document.getElementById('gvAiConfirmTitle').textContent = title;
        document.getElementById('gvAiConfirmText').textContent = text;
        var ok = document.getElementById('gvAiConfirmOk');
        ok.textContent = okLabel;
        ok.onclick = function () {
            var inst = bootstrap.Modal.getInstance(el);
            if (inst) { inst.hide(); }
            onOk();
        };
        bootstrap.Modal.getOrCreateInstance(el).show();
    }

    function persistContext() {
        if (!state.cid) { return; }
        var c = context();
        post({ action: 'context', conversation_id: state.cid, page: c.page, tab: c.tab, module: c.module }).catch(function () {});
    }

    function nearBottom() {
        var m = $('gvAiMessages');
        return m.scrollHeight - m.scrollTop - m.clientHeight < 80;
    }
    function scrollBottom(smooth) {
        var m = $('gvAiMessages');
        m.scrollTo({ top: m.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
        $('gvAiScrollLatest').classList.add('d-none');
    }
    function gvStamp(value) {
        var d = value ? new Date(String(value).replace(' ', 'T')) : new Date();
        if (isNaN(d.getTime())) { d = new Date(); }
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var dd = String(d.getDate()).padStart(2, '0');
        var yy = String(d.getFullYear()).slice(-2);
        var hh = String(d.getHours()).padStart(2, '0');
        var mi = String(d.getMinutes()).padStart(2, '0');
        return mm + '/' + dd + '/' + yy + ' ' + hh + ':' + mi;
    }
    function setBubbleTime(bubble, stamp, elapsed) {
        var t = bubble.querySelector('.gv-ai-time');
        if (!t) {
            t = document.createElement('span');
            t.className = 'gv-ai-time';
            var actions = bubble.querySelector('.gv-ai-actions');
            if (actions) { bubble.insertBefore(t, actions); } else { bubble.appendChild(t); }
        }
        t.textContent = gvStamp(stamp) + (elapsed ? ' (' + elapsed + 's)' : '');
    }
    function appendBubble(role, html, stamp) {
        var m = $('gvAiMessages');
        var div = document.createElement('div');
        div.className = 'chat-bubble ' + (role === 'user' ? 'user' : 'ai') + ' shadow-sm';
        if (role === 'user') { div.textContent = html; } else { div.innerHTML = html; }
        var t = document.createElement('span');
        t.className = 'gv-ai-time';
        t.textContent = gvStamp(stamp);
        div.appendChild(t);
        m.appendChild(div);
        return div;
    }

    function gvEscape(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function gvMarkdown(src) {
        if (!src) { return ''; }
        var text = String(src).replace(/\r\n/g, '\n');
        var codeBlocks = [];
        text = text.replace(/```(\w*)\n([\s\S]*?)```/g, function (m, lang, code) {
            var i = codeBlocks.push('<pre><code>' + gvEscape(code.replace(/\n$/, '')) + '</code></pre>') - 1;
            return '\n@@GVCODE' + i + '@@\n';
        });
        text = gvEscape(text);
        text = text.replace(/`([^`]+)`/g, '<code>$1</code>');
        text = text.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/__([^_]+)__/g, '<strong>$1</strong>');
        text = text.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        text = text.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');

        var lines = text.split('\n');
        var out = [];
        var i = 0;
        while (i < lines.length) {
            var line = lines[i];
            if (/^\s*\|.+\|\s*$/.test(line) && i + 1 < lines.length && /^\s*\|[\s:|-]+\|\s*$/.test(lines[i + 1])) {
                var header = line.split('|').slice(1, -1).map(function (c) { return c.trim(); });
                i += 2;
                var rows = [];
                while (i < lines.length && /^\s*\|.+\|\s*$/.test(lines[i])) {
                    rows.push(lines[i].split('|').slice(1, -1).map(function (c) { return c.trim(); }));
                    i++;
                }
                var t = '<table><thead><tr>' + header.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>';
                rows.forEach(function (r) { t += '<tr>' + r.map(function (c) { return '<td>' + c + '</td>'; }).join('') + '</tr>'; });
                out.push(t + '</tbody></table>');
                continue;
            }
            if (/^\s*[-*+]\s+/.test(line)) {
                var ul = [];
                while (i < lines.length && /^\s*[-*+]\s+/.test(lines[i])) { ul.push('<li>' + lines[i].replace(/^\s*[-*+]\s+/, '') + '</li>'); i++; }
                out.push('<ul>' + ul.join('') + '</ul>');
                continue;
            }
            if (/^\s*\d+\.\s+/.test(line)) {
                var ol = [];
                while (i < lines.length && /^\s*\d+\.\s+/.test(lines[i])) { ol.push('<li>' + lines[i].replace(/^\s*\d+\.\s+/, '') + '</li>'); i++; }
                out.push('<ol>' + ol.join('') + '</ol>');
                continue;
            }
            if (/^\s{0,3}(#{1,6})\s+(.+)$/.test(line)) {
                var hm = line.match(/^\s{0,3}(#{1,6})\s+(.+)$/);
                var lvl = hm[1].length;
                out.push('<h' + lvl + '>' + hm[2] + '</h' + lvl + '>');
                i++;
                continue;
            }
            if (line.trim() === '') { i++; continue; }
            var para = [line];
            i++;
            while (i < lines.length && lines[i].trim() !== '' && !/^\s*(#{1,6}\s|[-*+]\s|\d+\.\s|\|)/.test(lines[i])) {
                para.push(lines[i]); i++;
            }
            out.push('<p>' + para.join('<br>') + '</p>');
        }
        var html = out.join('\n');
        html = html.replace(/@@GVCODE(\d+)@@/g, function (m, n) { return codeBlocks[+n] || ''; });
        return html;
    }

    function renderMessages(messages) {
        var m = $('gvAiMessages');
        m.innerHTML = '';
        messages.forEach(function (msg) {
            if (msg.role === 'user') { appendBubble('user', msg.content, msg.created_at); }
            else { appendBubble('ai', gvMarkdown(msg.content), msg.created_at); }
        });
        scrollBottom(false);
    }

    function refreshList() {
        fetch('assistant/syntax_ai_assistant.php?action=list', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (data) { renderHistory(data.conversations || []); })
            .catch(function () {});
    }
    function renderHistory(list) {
        var box = $('gvAiHistoryList');
        if (!box) { return; }
        box.innerHTML = '';
        if (!list.length) {
            box.innerHTML = '<div class="gv-ai-empty">No previous chats yet.</div>';
            return;
        }
        list.forEach(function (c) {
            var row = document.createElement('div');
            row.className = 'gv-ai-side-item' + (state.cid === c.id ? ' active' : '');
            var text = document.createElement('div');
            text.className = 'gv-ai-side-text';
            var name = document.createElement('div');
            name.className = 'gv-ai-side-name';
            name.textContent = c.title || 'Conversation';
            var date = document.createElement('div');
            date.className = 'gv-ai-side-date';
            date.textContent = gvStamp(c.updated_at) + (c.current_module ? ' \u00b7 ' + c.current_module : '');
            text.appendChild(name);
            text.appendChild(date);
            var del = document.createElement('button');
            del.className = 'gv-ai-side-del';
            del.innerHTML = '<i class="fas fa-trash"></i>';
            del.title = 'Delete';
            del.addEventListener('click', function (e) {
                e.stopPropagation();
                gvAskConfirm('Delete conversation', 'This conversation will be permanently deleted.', 'Delete', function () {
                    post({ action: 'delete', conversation_id: c.id }).then(function () {
                        if (state.cid === c.id) { resetConversation(); }
                        refreshList();
                    });
                });
            });
            row.appendChild(text);
            row.appendChild(del);
            row.addEventListener('click', function () { loadConversation(c.id); });
            box.appendChild(row);
        });
    }

    function loadConversation(cid) {
        fetch('assistant/syntax_ai_assistant.php?action=history&conversation_id=' + encodeURIComponent(cid), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.conversation) { return; }
                state.cid = data.conversation.id;
                state.currentTab = activeTab() || data.conversation.current_tab || '';
                state.prevTab = data.conversation.prev_tab || '';
                state.prevPage = data.conversation.prev_page || '';
                localStorage.setItem('gv_ai_cid', String(state.cid));
                renderMessages(data.messages || []);
                toggleSide(false);
                refreshList();
            })
            .catch(function () {});
    }

    function resetConversation() {
        state.cid = 0;
        localStorage.removeItem('gv_ai_cid');
        $('gvAiMessages').innerHTML = '<div class="chat-bubble ai shadow-sm">Hi! I am Syntax, your GradeView assistant. Ask me how to use any feature on this page.</div>';
    }
    function newConversation() {
        var c = context();
        post({ action: 'new', page: c.page, tab: c.tab, module: c.module }).then(function (data) {
            if (data && data.conversation_id) {
                state.cid = data.conversation_id;
                localStorage.setItem('gv_ai_cid', String(state.cid));
            }
            $('gvAiMessages').innerHTML = '<div class="chat-bubble ai shadow-sm">New conversation started. What would you like help with?</div>';
            refreshList();
        });
    }

    function addActions(bubble, raw) {
        var wrap = document.createElement('div');
        wrap.className = 'gv-ai-actions';
        var copy = document.createElement('button');
        copy.className = 'gv-ai-act';
        copy.innerHTML = '<i class="fas fa-copy"></i> Copy';
        copy.addEventListener('click', function () {
            var text = raw || bubble.innerText;
            if (navigator.clipboard) { navigator.clipboard.writeText(text); }
            copy.innerHTML = '<i class="fas fa-check"></i> Copied';
            setTimeout(function () { copy.innerHTML = '<i class="fas fa-copy"></i> Copy'; }, 1500);
        });
        var regen = document.createElement('button');
        regen.className = 'gv-ai-act';
        regen.innerHTML = '<i class="fas fa-sync"></i> Regenerate';
        regen.addEventListener('click', function () { regenerate(bubble); });
        wrap.appendChild(copy);
        wrap.appendChild(regen);
        bubble.appendChild(wrap);
    }

    function setStreaming(on) {
        state.sending = on;
        var btn = $('gvAiSendBtn');
        btn.innerHTML = on ? '<i class="fas fa-stop"></i>' : '<i class="fas fa-paper-plane"></i>';
        btn.title = on ? 'Stop' : 'Send';
    }

    
async function streamChat(params, bubble) {
    var ctrl = new AbortController();
    state.abort = ctrl;

    var body = new URLSearchParams(params);
    body.set('csrf_token', csrf);

    var res = await fetch('assistant/syntax_ai_assistant.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'text/event-stream'
        },
        body: body.toString(),
        signal: ctrl.signal
    });

    if (!res.ok) {
        var errorText = await res.text();
        var errorMessage = 'HTTP ' + res.status;

        try {
            var errorData = JSON.parse(errorText);
            errorMessage = errorData.error || errorMessage;
        } catch (e) {
            if (errorText.trim()) {
                errorMessage += ': ' + errorText.slice(0, 300);
            }
        }

        throw new Error(errorMessage);
    }

    if (!res.body) {
        throw new Error('Your browser does not support response streaming.');
    }

    var reader = res.body.getReader();
    var decoder = new TextDecoder();

    var buffer = '';
    var full = '';
    var err = null;
    var nav = null;
    var doneAt = null;

    function consume(event) {
        var lines = event.split(/\r?\n/);
        var dataLines = [];

        lines.forEach(function(line) {
            if (line.indexOf('data:') === 0) {
                dataLines.push(line.slice(5).trimStart());
            }
        });

        if (!dataLines.length) return;

        var j;

        try {
            j = JSON.parse(dataLines.join('\n'));
        } catch (e) {
            console.warn('Invalid AI stream event:', event);
            return;
        }

        if (j.meta) {
            if (j.meta.conversation_id) {
                state.cid = j.meta.conversation_id;
                localStorage.setItem('gv_ai_cid', String(state.cid));
            }

            if (j.meta.navigate) {
                nav = j.meta.navigate;
            }
        }

        if (typeof j.delta === 'string' && j.delta.length > 0) {
            full += j.delta;
            bubble.innerHTML = gvMarkdown(full);

            if (nearBottom()) {
                scrollBottom(true);
            }
        }

        if (j.error) {
            err = j.error;
        }

        if (j.done && j.created_at) {
            doneAt = j.created_at;
        }
    }

    try {
        while (true) {
            var result = await reader.read();

            if (result.done) break;

            buffer += decoder.decode(result.value, {
                stream: true
            });

            // Process complete SSE events, supporting LF and CRLF.
            var match;

            while ((match = /\r?\n\r?\n/.exec(buffer)) !== null) {
                var event = buffer.slice(0, match.index);
                buffer = buffer.slice(match.index + match[0].length);

                consume(event);
            }
        }

        // Flush the decoder and process any remaining event.
        buffer += decoder.decode();

        if (buffer.trim() !== '') {
            consume(buffer);
        }

    } catch (e) {
        if (e.name !== 'AbortError') {
            throw e;
        }
        throw e;
    } finally {
        state.abort = null;
    }

    return {
        full: full,
        error: err,
        navigate: nav,
        created_at: doneAt
    };
}


    async function sendMessage(forced) {
        if (state.sending) { return; }
        var input = $('gvAiInput');
        var q = forced || input.value.trim();
        if (!q) { return; }
        setStreaming(true);
        var wasNear = nearBottom();
        appendBubble('user', q);
        input.value = '';
        input.style.height = 'auto';
        var bubble = appendBubble('ai', '');
        bubble.innerHTML = '<span class="dot"></span><span class="dot"></span><span class="dot"></span>';
        bubble.classList.add('typing');
        if (wasNear) { scrollBottom(true); }

        var c = context();
        var started = Date.now();
        try {
            var out = await streamChat({ action: 'chat', query: q, conversation_id: state.cid, page: c.page, tab: c.tab, module: c.module }, bubble);
            var elapsed = ((Date.now() - started) / 1000).toFixed(1);
            bubble.classList.remove('typing');
            if (out.error) {
                bubble.innerHTML = gvMarkdown('**Sorry, I could not respond.** ' + out.error) + '<div class="gv-ai-actions"><button class="gv-ai-act" id="gvAiRetryBtn"><i class="fas fa-redo"></i> Retry</button></div>';
                setBubbleTime(bubble, out.created_at, elapsed);
                var retry = document.getElementById('gvAiRetryBtn');
                if (retry) { retry.addEventListener('click', function () { bubble.remove(); sendMessage(q); }); }
            } else if (!out.full) {
                bubble.innerHTML = gvMarkdown('**Sorry, I received an empty response.** Please try again.');
                setBubbleTime(bubble, out.created_at, elapsed);
            } else {
                setBubbleTime(bubble, out.created_at, elapsed);
                addActions(bubble, out.full);
                if (out.navigate) {
                    appendBubble('ai', gvMarkdown('Opening the page for you\u2026'));
                    setTimeout(function () { location.href = out.navigate; }, 700);
                }
            }
            refreshList();
        } catch (e) {
            bubble.classList.remove('typing');
            if (e && e.name === 'AbortError') {
                bubble.innerHTML = gvMarkdown('_Response stopped._');
            } else {
                bubble.innerHTML = gvMarkdown('**Connection error.** Please check your connection and try again.');
            }
            setBubbleTime(bubble, null);
        } finally {
            setStreaming(false);
            if (wasNear || nearBottom()) { scrollBottom(true); } else { $('gvAiScrollLatest').classList.remove('d-none'); }
        }
    }

    function regenerate(bubble) {
        if (state.sending) { return; }
        bubble.remove();
        var fresh = appendBubble('ai', '');
        fresh.innerHTML = '<span class="dot"></span><span class="dot"></span><span class="dot"></span>';
        fresh.classList.add('typing');
        setStreaming(true);
        var c = context();
        var started = Date.now();
        streamChat({ action: 'chat', regenerate: 1, conversation_id: state.cid, page: c.page, tab: c.tab, module: c.module }, fresh)
            .then(function (out) {
                var elapsed = ((Date.now() - started) / 1000).toFixed(1);
                fresh.classList.remove('typing');
                if (out.error) { fresh.innerHTML = gvMarkdown('**Sorry, I could not respond.** ' + out.error); }
                else if (!out.full) { fresh.innerHTML = gvMarkdown('**Sorry, I received an empty response.**'); }
                else { addActions(fresh, out.full); }
                setBubbleTime(fresh, out.created_at, elapsed);
                refreshList();
            })
            .catch(function () {
                fresh.classList.remove('typing');
                fresh.innerHTML = gvMarkdown('**Connection error.** Please try again.');
                setBubbleTime(fresh, null);
            })
            .then(function () { setStreaming(false); scrollBottom(true); });
    }

    function checkStatus() {
        if (state.statusChecked) { return; }
        state.statusChecked = true;
        fetch('assistant/syntax_ai_assistant.php?action=status', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) {
                    var msg = d.reason === 'no_key'
                        ? 'The AI service is not configured yet. Ask the administrator to set GEMINI_API_KEY on the server.'
                        : 'The AI service is currently unavailable. You can still browse GradeView normally.';
                    appendBubble('ai', gvMarkdown(msg));
                    scrollBottom(true);
                }
            })
            .catch(function () {});
    }

    function toggleSide(force) {
        var p = $('gvAiSidePanel');
        if (!p) { return; }
        var show = (typeof force === 'boolean') ? force : p.classList.contains('d-none');
        p.classList.toggle('d-none', !show);
        if (show) { refreshList(); }
    }

    function toggleChat(force) {
        var c = $('gvAiContainer');
        var b = $('gvAiToggleBtn');
        var show = (typeof force === 'boolean') ? force : (c.style.display === 'none' || c.style.display === '');
        c.style.display = show ? 'flex' : 'none';
        b.style.display = show ? 'none' : 'block';
        if (show) { scrollBottom(false); checkStatus(); }
        else { toggleSide(false); }
    }

    function bind() {
        $('gvAiToggleBtn').addEventListener('click', function () { toggleChat(); });
        $('gvAiCloseBtn').addEventListener('click', function () { toggleChat(false); });
        $('gvAiNewBtn').addEventListener('click', newConversation);
        $('gvAiHistoryBtn').addEventListener('click', function () { toggleSide(); });
        $('gvAiSideNewBtn').addEventListener('click', function () { newConversation(); toggleSide(false); });
        $('gvAiSideCloseBtn').addEventListener('click', function () { toggleSide(false); });
        $('gvAiClearBtn').addEventListener('click', function () {
            gvAskConfirm('Clear all conversations', 'All your conversations will be permanently deleted.', 'Clear all', function () {
                post({ action: 'clear' }).then(function () { resetConversation(); refreshList(); toggleSide(false); });
            });
        });
        $('gvAiSendBtn').addEventListener('click', function () {
            if (state.sending && state.abort) { state.abort.abort(); return; }
            sendMessage();
        });
        $('gvAiInput').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (!state.sending) { sendMessage(); } }
        });
        $('gvAiInput').addEventListener('input', function () {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 96) + 'px';
        });
        $('gvAiScrollLatest').addEventListener('click', function () { scrollBottom(true); });
        $('gvAiMessages').addEventListener('scroll', function () {
            if (nearBottom()) { $('gvAiScrollLatest').classList.add('d-none'); }
        });
        $('gvAiSuggestToggle').addEventListener('click', function () {
            $('gvAiSuggestions').classList.toggle('d-none');
            $('gvAiSuggestIcon').classList.toggle('fa-minus');
            $('gvAiSuggestIcon').classList.toggle('fa-plus');
        });
        Array.prototype.forEach.call(document.querySelectorAll('.gv-ai-suggestion'), function (btn) {
            btn.addEventListener('click', function () { sendMessage(btn.getAttribute('data-query')); });
        });

        document.addEventListener('shown.bs.tab', function (e) {
            var t = (e.target.getAttribute('data-bs-target') || '').replace('#', '');
            if (t) { state.prevTab = state.currentTab; state.currentTab = t; persistContext(); }
        });
        document.addEventListener('click', function (e) {
            var t = e.target.closest('[data-bs-toggle="tab"], [data-bs-toggle="pill"]');
            if (!t) { return; }
            var target = (t.getAttribute('data-bs-target') || '').replace('#', '');
            if (target && target !== state.currentTab) {
                state.prevTab = state.currentTab;
                state.currentTab = target;
                setTimeout(persistContext, 300);
            }
        });
        window.addEventListener('popstate', function () { state.currentTab = activeTab(); persistContext(); });
        window.addEventListener('hashchange', function () { state.currentTab = activeTab(); persistContext(); });
    }

    function restore() {
        state.currentTab = activeTab();
        var saved = localStorage.getItem('gv_ai_cid');
        if (saved) { loadConversation(saved); return; }
        refreshList();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { bind(); restore(); });
    } else {
        bind();
        restore();
    }
})();
</script>