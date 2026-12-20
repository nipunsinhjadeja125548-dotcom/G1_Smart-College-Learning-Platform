/* ============================================================
   Smart College Learning Platform - Global JS
   ============================================================ */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        // ---- Sidebar (mobile) ----
        var sidebar = document.getElementById('sidebar');
        var toggle = document.getElementById('sidebarToggle');
        var closeBtn = document.getElementById('sidebarClose');
        var backdrop = document.getElementById('sidebarBackdrop');

        function openSidebar() {
            if (sidebar) sidebar.classList.add('open');
            if (backdrop) backdrop.classList.add('show');
        }
        function closeSidebar() {
            if (sidebar) sidebar.classList.remove('open');
            if (backdrop) backdrop.classList.remove('show');
        }
        if (toggle) toggle.addEventListener('click', openSidebar);
        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        if (backdrop) backdrop.addEventListener('click', closeSidebar);

        // ---- Auto-dismiss flash alerts ----
        document.querySelectorAll('.flash-alert').forEach(function (el) {
            setTimeout(function () {
                if (window.bootstrap && bootstrap.Alert) {
                    var a = bootstrap.Alert.getOrCreateInstance(el);
                    a.close();
                } else {
                    el.remove();
                }
            }, 6500);
        });

        // ---- Confirm before submit/click ----
        document.querySelectorAll('[data-confirm]').forEach(function (el) {
            var msg = el.getAttribute('data-confirm') || 'Are you sure?';
            if (el.tagName === 'FORM') {
                el.addEventListener('submit', function (ev) {
                    if (!el.dataset.confirmed) {
                        ev.preventDefault();
                        if (window.confirm(msg)) {
                            el.dataset.confirmed = '1';
                            el.submit();
                        }
                    }
                });
            } else {
                el.addEventListener('click', function (ev) {
                    if (!window.confirm(msg)) {
                        ev.preventDefault();
                        ev.stopImmediatePropagation();
                    }
                });
            }
        });

        // ---- Password show/hide toggles ----
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = document.querySelector(btn.getAttribute('data-toggle-password'));
                if (!target) return;
                var isPwd = target.type === 'password';
                target.type = isPwd ? 'text' : 'password';
                var icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.toggle('bi-eye', !isPwd);
                    icon.classList.toggle('bi-eye-slash', isPwd);
                }
            });
        });

        // ---- Bootstrap tooltips ----
        if (window.bootstrap && bootstrap.Tooltip) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                new bootstrap.Tooltip(el);
            });
        }

        // ---- Auto-submit filter selects ----
        document.querySelectorAll('[data-auto-submit]').forEach(function (el) {
            el.addEventListener('change', function () {
                if (el.form) el.form.submit();
            });
        });

        // ---- Image preview before upload ----
        document.querySelectorAll('[data-preview]').forEach(function (input) {
            input.addEventListener('change', function () {
                var preview = document.querySelector(input.getAttribute('data-preview'));
                if (preview && input.files && input.files[0]) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        if (preview.tagName === 'IMG') {
                            preview.src = e.target.result;
                        }
                        preview.classList.remove('d-none');
                    };
                    reader.readAsDataURL(input.files[0]);
                }
            });
        });

        // ---- Client-side table quick filter ----
        document.querySelectorAll('[data-table-filter]').forEach(function (input) {
            input.addEventListener('keyup', function () {
                var table = document.querySelector(input.getAttribute('data-table-filter'));
                if (!table) return;
                var term = input.value.toLowerCase().trim();
                table.querySelectorAll('tbody tr').forEach(function (tr) {
                    tr.style.display = tr.textContent.toLowerCase().indexOf(term) !== -1 ? '' : 'none';
                });
            });
        });
    });
})();
