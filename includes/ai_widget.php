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

        <div id="gvAiHistoryPanel" class="gv-ai-history d-none">
            <div class="gv-ai-history-head">
                <span>Conversations</span>
                <button class="btn btn-link btn-sm text-danger p-0" id="gvAiClearBtn" title="Clear all">Clear all</button>
            </div>
            <div id="gvAiHistoryList" class="gv-ai-history-list"></div>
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
    <button class="btn btn-primary rounded-circle shadow-lg" id="gvAiToggleBtn" style="width: 60px; height: 60px;" title="Open assistant">
        <i class="fas fa-comment-dots fa-lg"></i>
    </button>
</div>

<style>
    #gvAiContainer {
        width: 370px;
        height: 480px;
        max-width: calc(100vw - 24px);
        max-height: calc(100vh - 110px);
        background: #ffffff;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
        display: none;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid #e2e8f0;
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
    .gv-ai-messages .chat-bubble { max-width: 88%; font-size: 0.9rem; line-height: 1.45; }
    .gv-ai-messages .chat-bubble.ai { background: #e0e7ff; color: #1e1b4b; }
    .gv-ai-messages .chat-bubble.user { background: #6366f1; color: #fff; }
    .gv-ai-messages .chat-bubble.typing .dot {
        display: inline-block; width: 6px; height: 6px; margin: 0 1px;
        border-radius: 50%; background: #6366f1; animation: gvAiBlink 1.2s infinite;
    }
    .gv-ai-messages .chat-bubble.typing .dot:nth-child(2) { animation-delay: 0.2s; }
    .gv-ai-messages .chat-bubble.typing .dot:nth-child(3) { animation-delay: 0.4s; }
    @keyframes gvAiBlink { 0%, 80%, 100% { opacity: 0.25; } 40% { opacity: 1; } }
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
    .gv-ai-history { background: #f1f5f9; border-bottom: 1px solid #e2e8f0; max-height: 180px; overflow-y: auto; }
    .gv-ai-history-head { display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; font-size: 0.8rem; font-weight: 700; color: #334155; }
    .gv-ai-history-list { display: flex; flex-direction: column; }
    .gv-ai-history-item { display: flex; align-items: center; gap: 8px; padding: 8px 12px; border-top: 1px solid #e2e8f0; cursor: pointer; }
    .gv-ai-history-item:hover { background: #e2e8f0; }
    .gv-ai-history-item .gv-ai-history-title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.82rem; color: #1e293b; }
    .gv-ai-history-item .gv-ai-history-date { font-size: 0.68rem; color: #64748b; white-space: nowrap; }
    .gv-ai-history-item .gv-ai-history-del { border: 0; background: transparent; color: #ef4444; padding: 2px 4px; }
    #gvAiContainer { position: relative; }
    @media (max-width: 480px) {
        #gvAiContainer { width: calc(100vw - 16px); height: calc(100vh - 90px); }
        .gv-ai-messages .chat-bubble { max-width: 92%; }
    }
</style>

<script>
(function () {
    if (document.getElementById('gvAiWidget') && window.__gvAiLoaded) { return; }
    window.__gvAiLoaded = true;

    var widget = document.getElementById('gvAiWidget');
    if (!widget) { return; }
    var role = widget.getAttribute('data-role') || 'student';
    var csrf = widget.getAttribute('data-csrf') || '';
    var state = { cid: 0, sending: false, currentTab: '', prevTab: '', prevPage: '' };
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
        return {
            page: page,
            tab: tab,
            module: moduleName(page, tab),
            prev_page: state.prevPage || '',
            prev_tab: state.prevTab || ''
        };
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
    function persistContext() {
        if (!state.cid) { return; }
        var c = context();
        post({ action: 'context', conversation_id: state.cid, page: c.page, tab: c.tab, module: c.module, prev_page: c.prev_page, prev_tab: c.prev_tab }).catch(function () {});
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
    function appendBubble(role, html) {
        var m = $('gvAiMessages');
        var div = document.createElement('div');
        div.className = 'chat-bubble ' + (role === 'user' ? 'user' : 'ai') + ' shadow-sm';
        if (role === 'user') { div.textContent = html; } else { div.innerHTML = html; }
        m.appendChild(div);
        return div;
    }
    function renderAllowed(text) {
        var allowed = { STRONG: 1, B: 1, BR: 1, UL: 1, OL: 1, LI: 1, EM: 1, I: 1, CODE: 1, PRE: 1, P: 1, SPAN: 1, DIV: 1 };
        var doc = new DOMParser().parseFromString('<div id="gvRenderRoot">' + text + '</div>', 'text/html');
        var root = doc.getElementById('gvRenderRoot');
        Array.prototype.forEach.call(root.querySelectorAll('*'), function (el) {
            if (!allowed[el.tagName]) {
                el.replaceWith.apply(el, Array.prototype.slice.call(el.childNodes));
            } else {
                Array.prototype.forEach.call(Array.prototype.slice.call(el.attributes), function (a) { el.removeAttribute(a.name); });
            }
        });
        return root.innerHTML;
    }

    function renderMessages(messages) {
        var m = $('gvAiMessages');
        m.innerHTML = '';
        messages.forEach(function (msg) {
            appendBubble(msg.role, msg.role === 'user' ? msg.content : renderAllowed(msg.content));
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
            box.innerHTML = '<div class="p-3 text-muted small">No previous conversations yet.</div>';
            return;
        }
        list.forEach(function (c) {
            var row = document.createElement('div');
            row.className = 'gv-ai-history-item';
            var title = document.createElement('span');
            title.className = 'gv-ai-history-title';
            title.textContent = c.title || 'Conversation';
            var date = document.createElement('span');
            date.className = 'gv-ai-history-date';
            date.textContent = (c.updated_at || '').replace('T', ' ').slice(0, 16);
            var del = document.createElement('button');
            del.className = 'gv-ai-history-del';
            del.innerHTML = '<i class="fas fa-trash"></i>';
            del.title = 'Delete';
            del.addEventListener('click', function (e) {
                e.stopPropagation();
                if (!confirm('Delete this conversation?')) { return; }
                post({ action: 'delete', conversation_id: c.id }).then(function () {
                    if (state.cid === c.id) { resetConversation(); }
                    refreshList();
                });
            });
            row.appendChild(title);
            row.appendChild(date);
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
                $('gvAiHistoryPanel').classList.add('d-none');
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
            resetConversationKeepId();
            refreshList();
        });
    }
    function resetConversationKeepId() {
        $('gvAiMessages').innerHTML = '<div class="chat-bubble ai shadow-sm">New conversation started. What would you like help with?</div>';
    }

    function sendMessage(forced) {
        if (state.sending) { return; }
        var input = $('gvAiInput');
        var q = forced || input.value.trim();
        if (!q) { return; }
        state.sending = true;
        $('gvAiSendBtn').disabled = true;
        var wasNear = nearBottom();
        appendBubble('user', q);
        input.value = '';
        input.style.height = 'auto';
        var typing = document.createElement('div');
        typing.className = 'chat-bubble ai shadow-sm typing';
        typing.innerHTML = '<span class="dot"></span><span class="dot"></span><span class="dot"></span>';
        $('gvAiMessages').appendChild(typing);
        if (wasNear) { scrollBottom(true); }

        var c = context();
        post({ action: 'chat', query: q, conversation_id: state.cid, page: c.page, tab: c.tab, module: c.module, prev_page: c.prev_page, prev_tab: c.prev_tab })
            .then(function (data) {
                if (typing.parentNode) { typing.parentNode.removeChild(typing); }
                if (data.error) { appendBubble('ai', 'Sorry, ' + data.error); return; }
                if (data.conversation_id) {
                    state.cid = data.conversation_id;
                    localStorage.setItem('gv_ai_cid', String(state.cid));
                }
                appendBubble('ai', renderAllowed(data.recommendation || ''));
                if (data.navigate) {
                    appendBubble('ai', 'Opening the page for you&hellip;');
                    setTimeout(function () { location.href = data.navigate; }, 700);
                }
                refreshList();
            })
            .catch(function () {
                if (typing.parentNode) { typing.parentNode.removeChild(typing); }
                appendBubble('ai', 'I hit a connection error. Please try again.');
            })
            .then(function () {
                state.sending = false;
                $('gvAiSendBtn').disabled = false;
                if (wasNear || nearBottom()) { scrollBottom(true); } else { $('gvAiScrollLatest').classList.remove('d-none'); }
            });
    }

    function toggleChat(force) {
        var c = $('gvAiContainer');
        var b = $('gvAiToggleBtn');
        var show = (typeof force === 'boolean') ? force : (c.style.display === 'none' || c.style.display === '');
        c.style.display = show ? 'flex' : 'none';
        b.style.display = show ? 'none' : 'block';
        if (show) { scrollBottom(false); }
    }

    function bind() {
        $('gvAiToggleBtn').addEventListener('click', function () { toggleChat(); });
        $('gvAiCloseBtn').addEventListener('click', function () { toggleChat(false); });
        $('gvAiNewBtn').addEventListener('click', newConversation);
        $('gvAiHistoryBtn').addEventListener('click', function () {
            $('gvAiHistoryPanel').classList.toggle('d-none');
            refreshList();
        });
        $('gvAiClearBtn').addEventListener('click', function () {
            if (!confirm('Clear ALL your conversations? This cannot be undone.')) { return; }
            post({ action: 'clear' }).then(function () {
                resetConversation();
                refreshList();
            });
        });
        $('gvAiSendBtn').addEventListener('click', function () { sendMessage(); });
        $('gvAiInput').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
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
        if (saved) {
            loadConversation(saved);
            return;
        }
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