<footer class="text-center mt-auto py-3" style="position: relative; z-index: 10;">
    <div class="container">
        <small class="text-body" style="color: var(--footer-text-color, #333);">
            <span class="d-block d-sm-inline">&copy; <?php echo date('Y'); ?></span>
            <span class="d-none d-sm-inline mx-1">|</span>
            <span class="d-block d-sm-inline">Developed by SYNTAX ERROR</span>
        </small>
    </div>
</footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-detect effective background brightness (image + overlay) and set footer text color
    let footerColorUpdateTimer = null;
    
    function getImageBrightness(img, callback) {
        if (!img || !img.complete || img.naturalWidth === 0) {
            callback(null);
            return;
        }
        
        try {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            const size = 50;
            canvas.width = size;
            canvas.height = size;
            
            const scale = Math.max(size / img.naturalWidth, size / img.naturalHeight);
            const drawWidth = img.naturalWidth * scale;
            const drawHeight = img.naturalHeight * scale;
            const offsetX = (size - drawWidth) / 2;
            const offsetY = (size - drawHeight) / 2;
            
            ctx.drawImage(img, offsetX, offsetY, drawWidth, drawHeight);
            
            const imageData = ctx.getImageData(0, 0, size, size).data;
            let r = 0, g = 0, b = 0, count = 0;
            
            for (let i = 0; i < imageData.length; i += 16) {
                r += imageData[i];
                g += imageData[i + 1];
                b += imageData[i + 2];
                count++;
            }
            
            r = Math.round(r / count);
            g = Math.round(g / count);
            b = Math.round(b / count);
            
            const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
            callback({ r, g, b, luminance });
        } catch (e) {
            callback(null);
        }
    }
    
    function applyOverlay(baseColor, overlayOpacity) {
        const opacity = overlayOpacity / 100;
        return {
            r: Math.round(baseColor.r * (1 - opacity)),
            g: Math.round(baseColor.g * (1 - opacity)),
            b: Math.round(baseColor.b * (1 - opacity))
        };
    }
    
    function updateFooterTextColor() {
        const footer = document.querySelector('footer');
        if (!footer) return;
        
        // Get overlay opacity if slideshow is active
        let overlayOpacity = 0;
        const slideshowOverlay = document.querySelector('.slideshow-overlay');
        if (slideshowOverlay && slideshowOverlay.style.display !== 'none') {
            const computedStyle = getComputedStyle(slideshowOverlay);
            const bg = computedStyle.backgroundColor;
            const match = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
            if (match && match[4]) {
                overlayOpacity = parseFloat(match[4]) * 100;
            }
        }
        
        // Get current background image
        let bgImg = null;
        
        const activeSlide = document.querySelector('.slideshow-bg .slide.active img');
        if (activeSlide) {
            bgImg = activeSlide;
        } else {
            const registerBgImg = document.querySelector('.register-bg .bg-image img');
            if (registerBgImg && getComputedStyle(registerBgImg).display !== 'none') {
                bgImg = registerBgImg;
            }
        }
        
        if (bgImg) {
            getImageBrightness(bgImg, function(colorData) {
                if (colorData) {
                    let finalColor = colorData;
                    if (overlayOpacity > 0) {
                        finalColor = applyOverlay(colorData, overlayOpacity);
                    }
                    
                    const luminance = (0.299 * finalColor.r + 0.587 * finalColor.g + 0.114 * finalColor.b) / 255;
                    
                    const textColor = luminance > 0.5 ? '#1a1a2e' : '#ffffff';
                    const textShadow = (luminance > 0.3 && luminance < 0.7) 
                        ? (luminance > 0.5 ? '0 1px 2px rgba(0,0,0,0.3)' : '0 1px 2px rgba(255,255,255,0.3)')
                        : 'none';
                    
                    document.documentElement.style.setProperty('--footer-text-color', textColor);
                    document.documentElement.style.setProperty('--footer-text-shadow', textShadow);
                }
            });
        } else {
            const bgColor = getComputedStyle(document.body).backgroundColor;
            const rgb = bgColor.match(/\d+/g);
            if (rgb && rgb.length >= 3) {
                const r = parseInt(rgb[0]);
                const g = parseInt(rgb[1]);
                const b = parseInt(rgb[2]);
                const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
                const textColor = luminance > 0.5 ? '#1a1a2e' : '#ffffff';
                const textShadow = (luminance > 0.3 && luminance < 0.7) 
                    ? (luminance > 0.5 ? '0 1px 2px rgba(0,0,0,0.3)' : '0 1px 2px rgba(255,255,255,0.3)')
                    : 'none';
                document.documentElement.style.setProperty('--footer-text-color', textColor);
                document.documentElement.style.setProperty('--footer-text-shadow', textShadow);
            }
        }
    }
    
    function scheduleUpdate() {
        if (footerColorUpdateTimer) clearTimeout(footerColorUpdateTimer);
        footerColorUpdateTimer = setTimeout(updateFooterTextColor, 50);
    }
    
    // Apply text shadow via CSS
    const style = document.createElement('style');
    style.textContent = 'footer small { text-shadow: var(--footer-text-shadow, none); transition: color 0.3s ease, text-shadow 0.3s ease; }';
    document.head.appendChild(style);
    
    updateFooterTextColor();
    
    const slideshowObserver = new MutationObserver(scheduleUpdate);
    document.querySelectorAll('.slideshow-bg .slide').forEach(slide => {
        slideshowObserver.observe(slide, { attributes: true, attributeFilter: ['class'] });
    });
    
    const overlay = document.querySelector('.slideshow-overlay');
    if (overlay) {
        slideshowObserver.observe(overlay, { attributes: true, attributeFilter: ['style', 'class'] });
    }
    
    const registerObserver = new MutationObserver(scheduleUpdate);
    const registerBg = document.querySelector('.register-bg .bg-image');
    if (registerBg) {
        registerObserver.observe(registerBg, { attributes: true, attributeFilter: ['style', 'class'] });
    }
    
    document.querySelectorAll('.slideshow-bg .slide img, .register-bg .bg-image img').forEach(img => {
        img.addEventListener('load', updateFooterTextColor);
    });
});
</script>

<!-- All Notifications Modal -->
<div class="modal fade" id="allNotificationsModal" tabindex="-1" aria-labelledby="allNotificationsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="allNotificationsModalLabel"><i class="fas fa-bell me-2"></i> All Notifications</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="allNotificationsModalBody">
                <!-- Content will be loaded here via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Generic Alert Modal -->
<div class="modal fade" id="alertModal" tabindex="-1" aria-labelledby="alertModalLabel" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" id="alertModalHeader">
                <h5 class="modal-title" id="alertModalLabel"><i class="fas fa-exclamation-triangle me-2"></i>Alert</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="alertModalBody">
                <!-- Message will be injected here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<!-- Generic Confirmation Modal -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmModalLabel"><i class="fas fa-question-circle me-2"></i>Please Confirm</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="confirmModalBody">
                <!-- Confirmation message will be injected here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmModalConfirmBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden file picker for "Save & Compute" of an edited workbook -->
<input type="file" id="editedFileInput" class="d-none" accept=".xlsx,.xlsm,.xltx,.xltm,.csv,.tsv,.txt">

<!-- Logout Confirmation Modal -->
<div class="modal fade" id="logoutConfirmModal" tabindex="-1" aria-labelledby="logoutConfirmLabel" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content logout-confirm-content">
            <button type="button" class="btn-close btn-close-white logout-confirm-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="logout-confirm-body">
                <div class="logout-confirm-icon"><i class="fas fa-sign-out-alt"></i></div>
                <h5 class="logout-confirm-title" id="logoutConfirmLabel">Logout</h5>
                <p class="logout-confirm-text">Are you sure you want to logout?</p>
                <div class="logout-confirm-actions">
                    <button type="button" class="btn btn-logout-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-logout-confirm" id="logoutConfirmBtn"><i class="fas fa-sign-out-alt me-1"></i>Logout</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    body.logout-modal-open .modal-backdrop.show {
        opacity: 1;
        background: rgba(10, 12, 16, 0.55);
        backdrop-filter: blur(10px) saturate(120%);
        -webkit-backdrop-filter: blur(10px) saturate(120%);
    }
    #logoutConfirmModal .logout-confirm-content {
        position: relative;
        overflow: hidden;
        background:
            radial-gradient(120% 90% at 50% -10%, rgba(99, 102, 241, 0.2) 0%, transparent 60%),
            rgba(22, 24, 29, 0.78);
        backdrop-filter: blur(28px) saturate(130%);
        -webkit-backdrop-filter: blur(28px) saturate(130%);
        border: 1px solid rgba(255, 255, 255, 0.16);
        border-radius: 22px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.26), 0 30px 80px rgba(0, 0, 0, 0.7);
        color: #f5f5f4;
        padding: 2.25rem 1.75rem 1.75rem;
    }
    #logoutConfirmModal .logout-confirm-close {
        position: absolute;
        top: 14px;
        right: 14px;
        opacity: 0.6;
        transition: opacity 0.2s ease;
    }
    #logoutConfirmModal .logout-confirm-close:hover { opacity: 1; }
    #logoutConfirmModal .logout-confirm-body {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
    }
    #logoutConfirmModal .logout-confirm-icon {
        width: 68px;
        height: 68px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.6rem;
        color: #ffffff;
        background: linear-gradient(135deg, #6366f1, #22d3ee);
        box-shadow: 0 12px 30px rgba(99, 102, 241, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.35);
        margin-bottom: 1rem;
    }
    #logoutConfirmModal .logout-confirm-title {
        color: #f5f5f4;
        font-weight: 800;
        font-size: 1.35rem;
        margin: 0 0 0.35rem;
        letter-spacing: -0.01em;
    }
    #logoutConfirmModal .logout-confirm-text {
        color: #9ca3af;
        margin: 0 0 1.6rem;
        font-size: 0.95rem;
    }
    #logoutConfirmModal .logout-confirm-actions {
        display: flex;
        gap: 10px;
        width: 100%;
    }
    #logoutConfirmModal .logout-confirm-actions .btn {
        flex: 1 1 0;
        min-height: 46px;
        border-radius: 12px;
        font-weight: 600;
    }
    #logoutConfirmModal .btn-logout-cancel {
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.18);
        color: #f5f5f4;
    }
    #logoutConfirmModal .btn-logout-cancel:hover {
        background: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    #logoutConfirmModal .btn-logout-confirm {
        background: linear-gradient(135deg, #6366f1, #22d3ee);
        border: none;
        color: #ffffff;
        box-shadow: 0 10px 24px rgba(99, 102, 241, 0.45);
    }
    #logoutConfirmModal .btn-logout-confirm:hover {
        filter: brightness(1.06);
        color: #ffffff;
    }
    @media (max-width: 400px) {
        #logoutConfirmModal .logout-confirm-content { padding: 1.75rem 1.25rem 1.25rem; }
        #logoutConfirmModal .logout-confirm-actions { flex-direction: column-reverse; }
    }
</style>

<!-- Image Cropper Modal -->
<div class="modal fade" id="cropperModal" tabindex="-1" aria-labelledby="cropperModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cropperModalLabel">Crop Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="img-container" style="max-height: 500px;">
                    <img id="imageToCrop" src="" alt="Picture to crop" style="max-width: 100%;">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="cropButton">Crop & Save</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const cropperModalEl = document.getElementById('cropperModal');
    if (cropperModalEl) {
        const cropperModal = new bootstrap.Modal(cropperModalEl);
        const imageToCrop = document.getElementById('imageToCrop');
        const cropButton = document.getElementById('cropButton');
        let cropper;
        let currentFileInput;

        document.querySelectorAll('.cropper-file-input').forEach(input => {
            input.addEventListener('change', function(e) {
                currentFileInput = this;
                const files = e.target.files;
                if (files && files.length > 0) {
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        imageToCrop.src = event.target.result;
                        cropperModal.show();
                    };
                    reader.readAsDataURL(files[0]);
                }
            });
        });

        cropperModalEl.addEventListener('shown.bs.modal', function() {
            cropper = new Cropper(imageToCrop, { aspectRatio: 1, viewMode: 1, background: false, autoCropArea: 0.8 });
        });

        cropperModalEl.addEventListener('hidden.bs.modal', function() {
            if (cropper) cropper.destroy();
            cropper = null;
            if (currentFileInput) currentFileInput.value = '';
        });

        cropButton.addEventListener('click', function() {
            if (!cropper || !currentFileInput) return;
            const canvas = cropper.getCroppedCanvas({ width: 256, height: 256, imageSmoothingQuality: 'high' });
            const croppedImageDataURL = canvas.toDataURL('image/jpeg');
            const form = currentFileInput.closest('form');
            form.querySelector('.cropper-preview').src = croppedImageDataURL;
            form.querySelector('.cropper-data').value = croppedImageDataURL;
            cropperModal.hide();
        });
    }

    // All Notifications Modal Logic
    const allNotificationsModalEl = document.getElementById('allNotificationsModal');
    if (allNotificationsModalEl) {
        const allNotificationsModal = new bootstrap.Modal(allNotificationsModalEl);
        const modalBody = document.getElementById('allNotificationsModalBody');

        document.querySelectorAll('.view-all-notifications').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                loadNotifications(1); // Load first page
                allNotificationsModal.show();
            });
        });

        // Clicking any notification message opens the full notifications view.
        document.querySelectorAll('.notification-item').forEach(function (item) {
            item.addEventListener('click', function () {
                setTimeout(function () {
                    loadNotifications(1);
                    allNotificationsModal.show();
                }, 0);
            });
        });

        function loadNotifications(page) {
            modalBody.innerHTML = '<div class="text-center p-5"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>';
            fetch(`notifications.php?ajax=1&page=${page}`)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                    // Re-attach event listeners for pagination links inside the modal
                    modalBody.querySelectorAll('.pagination a').forEach(pageLink => {
                        pageLink.addEventListener('click', function(e) {
                            e.preventDefault();
                            const url = new URL(this.href);
                            const newPage = url.searchParams.get('page');
                            if (newPage) loadNotifications(newPage);
                        });
                    });
                    // Re-attach event listener for "Mark all as read" form
                    const markAllForm = modalBody.querySelector('#markAllReadForm');
                    if (markAllForm) {
                        markAllForm.addEventListener('submit', function(e) {
                            e.preventDefault();
                            fetch('notifications.php', { method: 'POST', body: new FormData(this) })
                            .then(() => {
                                loadNotifications(page); // Reload notifications to show they are read
                                const badge = document.getElementById('notif-count-badge');
                                if (badge) { badge.textContent = '0'; badge.classList.add('d-none'); }
                            });
                        });
                    }
                })
                .catch(() => modalBody.innerHTML = '<div class="alert alert-danger">Failed to load notifications.</div>');
        }
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var logoutModalEl = document.getElementById('logoutConfirmModal');
    if (!logoutModalEl || typeof bootstrap === 'undefined') return;
    var logoutModal = new bootstrap.Modal(logoutModalEl);
    var pendingLogoutEl = null;

    logoutModalEl.addEventListener('show.bs.modal', function () {
        document.body.classList.add('logout-modal-open');
    });
    logoutModalEl.addEventListener('hidden.bs.modal', function () {
        document.body.classList.remove('logout-modal-open');
    });

    document.querySelectorAll('.js-logout').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            pendingLogoutEl = el;
            logoutModal.show();
        });
    });

    var logoutConfirmBtn = document.getElementById('logoutConfirmBtn');
    if (logoutConfirmBtn) {
        logoutConfirmBtn.addEventListener('click', function () {
            var form = document.getElementById('logoutForm');
            if (form) { form.submit(); return; }
            var href = pendingLogoutEl && pendingLogoutEl.getAttribute('href');
            window.location.href = (href && href !== '#') ? href : 'logout.php';
        });
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Open in Excel: use the desktop sync helper when it is reachable,
    // otherwise fall back to opening the workbook directly (no local setup).
    document.querySelectorAll('.js-open-grade').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            var helperUrl = el.getAttribute('data-helper');
            var fileUrl = el.getAttribute('data-file');
            var done = false;
            function go(url) {
                if (done || !url) return;
                done = true;
                window.location.href = url;
            }
            try {
                var ctrl = new AbortController();
                var timer = setTimeout(function () { ctrl.abort(); }, 1200);
                fetch('http://127.0.0.1:8765/ping', { mode: 'no-cors', signal: ctrl.signal })
                    .then(function () { clearTimeout(timer); go(helperUrl); })
                    .catch(function () { clearTimeout(timer); go(fileUrl); });
            } catch (err) {
                go(fileUrl);
            }
        });
    });

    // Save & Compute: upload the edited workbook and recompute grades.
    var editedInput = document.getElementById('editedFileInput');
    var editedStored = '';
    var editedCsrf = '';
    document.querySelectorAll('.js-upload-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            editedStored = btn.getAttribute('data-stored');
            editedCsrf = btn.getAttribute('data-csrf');
            if (editedInput) { editedInput.value = ''; editedInput.click(); }
        });
    });
    if (editedInput) {
        editedInput.addEventListener('change', function () {
            if (!editedInput.files || !editedInput.files.length) return;
            var fd = new FormData();
            fd.append('action', 'save_grade_file_editor');
            fd.append('csrf_token', editedCsrf);
            fd.append('stored', editedStored);
            fd.append('grade_file', editedInput.files[0]);
            fetch('teacher.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function () { window.location.href = 'teacher.php?tab=manage-grades'; })
                .catch(function () { alert('Upload failed. Please try again.'); });
        });
    }
});
</script>