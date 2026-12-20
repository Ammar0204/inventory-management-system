/**
 * Inventory Management System — Shared Client-Side Interactions
 */
document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile sidebar toggle
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggleBtn');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
    }

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            if (backdrop) backdrop.classList.toggle('show');
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
    }

    // 2. Password visibility toggles
    document.querySelectorAll('.toggle-password').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-target');
            const input = document.getElementById(targetId);
            if (!input) return;
            const icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                if (icon) icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });
    });

    // 3. Shared Confirmation Modal for destructive/important actions
    const confirmModalEl = document.getElementById('imsConfirmModal');
    let confirmModal = null;
    if (confirmModalEl && typeof bootstrap !== 'undefined') {
        confirmModal = new bootstrap.Modal(confirmModalEl);
    }

    const confirmTitle = document.getElementById('imsConfirmTitle');
    const confirmMessage = document.getElementById('imsConfirmMessage');
    const confirmActionBtn = document.getElementById('imsConfirmActionBtn');
    let pendingForm = null;

    document.addEventListener('click', function (ev) {
        const trigger = ev.target.closest('[data-confirm-form]');
        if (!trigger) return;
        ev.preventDefault();

        const formId = trigger.getAttribute('data-confirm-form');
        const form = formId ? document.getElementById(formId) : trigger.closest('form');
        if (!form) return;

        if (!confirmModal) {
            if (window.confirm(trigger.getAttribute('data-confirm-message') || 'Are you sure you want to proceed?')) {
                form.submit();
            }
            return;
        }

        pendingForm = form;
        if (confirmTitle) {
            confirmTitle.textContent = trigger.getAttribute('data-confirm-title') || 'Confirm Action';
        }
        if (confirmMessage) {
            confirmMessage.textContent = trigger.getAttribute('data-confirm-message') || 'Are you sure you want to continue?';
        }
        if (confirmActionBtn) {
            const btnStyle = trigger.getAttribute('data-confirm-btn-class') || 'btn-danger';
            confirmActionBtn.className = 'btn ' + btnStyle;
            confirmActionBtn.textContent = trigger.getAttribute('data-confirm-btn-text') || 'Confirm';
        }

        confirmModal.show();
    });

    if (confirmActionBtn) {
        confirmActionBtn.addEventListener('click', function () {
            if (pendingForm) {
                const formToSubmit = pendingForm;
                pendingForm = null;
                if (confirmModal) confirmModal.hide();
                formToSubmit.submit();
            }
        });
    }

    // 4. Auto-dismiss non-error flash alerts after 6 seconds
    document.querySelectorAll('.alert-auto-dismiss').forEach(function (alertEl) {
        setTimeout(function () {
            if (typeof bootstrap !== 'undefined') {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
                bsAlert.close();
            }
        }, 6000);
    });

    // 5. Image file preview for product forms
    document.querySelectorAll('input[type="file"][data-preview-target]').forEach(function (input) {
        input.addEventListener('change', function () {
            const target = document.getElementById(input.getAttribute('data-preview-target'));
            if (!target || !input.files || !input.files[0]) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                target.src = e.target.result;
            };
            reader.readAsDataURL(input.files[0]);
        });
    });
});

