<script>
    // Theme management
    function getTheme() {
        if (localStorage.getItem('tyro-dashboard-theme')) {
            return localStorage.getItem('tyro-dashboard-theme');
        }
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    function setTheme(theme) {
        localStorage.setItem('tyro-dashboard-theme', theme);
        document.documentElement.classList.remove('light', 'dark');
        document.documentElement.classList.add(theme);
        updateThemeIcons(theme);
    }

    function toggleTheme() {
        const currentTheme = getTheme();
        setTheme(currentTheme === 'dark' ? 'light' : 'dark');
    }

    function updateThemeIcons(theme) {
        const sunIcons = document.querySelectorAll('.sun-icon');
        const moonIcons = document.querySelectorAll('.moon-icon');
        const labels = document.querySelectorAll('.theme-mode-label');
        
        sunIcons.forEach(icon => {
            icon.style.display = theme === 'dark' ? 'block' : 'none';
        });
        moonIcons.forEach(icon => {
            icon.style.display = theme === 'dark' ? 'none' : 'block';
        });
        labels.forEach(label => {
            label.textContent = theme === 'dark' ? 'Dark' : 'Light';
        });
    }

    // Sidebar toggle (mobile)
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.querySelector('.sidebar-overlay');
        sidebar.classList.toggle('active');
        overlay.classList.toggle('active');
    }

    // Sidebar collapse/expand
    function toggleSidebarCollapse() {
        const sidebar = document.getElementById('sidebar');
        const isCollapsed = sidebar.classList.toggle('collapsed');
        localStorage.setItem('tyro-sidebar-collapsed', isCollapsed ? 'true' : 'false');
    }

    // Restore sidebar collapsed state on page load
    function restoreSidebarState() {
        const sidebar = document.getElementById('sidebar');
        const isCollapsed = localStorage.getItem('tyro-sidebar-collapsed') === 'true';
        if (isCollapsed && sidebar) {
            sidebar.classList.add('collapsed');
        }
    }

    // Apply sidebar state on load
    restoreSidebarState();



    // User dropdown
    function toggleUserDropdown() {
        const dropdown = document.getElementById('userDropdown');
        dropdown.classList.toggle('active');
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('userDropdown');
        if (dropdown && !dropdown.contains(event.target)) {
            dropdown.classList.remove('active');
        }
    });

    // Apply theme on load
    setTheme(getTheme());

    // Listen for system theme changes
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
        if (!localStorage.getItem('tyro-dashboard-theme')) {
            setTheme(e.matches ? 'dark' : 'light');
        }
    });

    // Auto-dismiss flash messages
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert');
        const dismissTime = {{ config('tyro-dashboard.notifications.auto_dismiss_seconds', 5) * 1000 }};
        
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                setTimeout(() => alert.remove(), 300);
            }, dismissTime);
        });
    });

    // Confirm delete
    function confirmDelete(message = 'Are you sure you want to delete this item?') {
        return showConfirm('Confirm Delete', message);
    }

    // Global Modal System
    let globalModalResolver = null;

    function showModal(title, message, type = 'confirm', options = {}) {
        return new Promise((resolve) => {
            globalModalResolver = resolve;
            
            const modal = document.getElementById('globalModal');
            const titleEl = document.getElementById('globalModalTitle');
            const messageEl = document.getElementById('globalModalMessage');
            const iconEl = document.getElementById('globalModalIcon');
            const confirmBtn = document.getElementById('globalModalConfirm');
            const cancelBtn = document.getElementById('globalModalCancel');
            const promptInputContainer = document.getElementById('globalModalPromptInput');
            const promptInput = document.getElementById('promptInput');

            // Set title and message
            titleEl.textContent = title;
            messageEl.textContent = message;

            // Set icon based on type with Tailwind classes
            const variant = options.variant || type;
            let bgClass = 'bg-[var(--muted)]';
            let textClass = 'text-[var(--foreground)]';
            if (variant === 'success') {
                bgClass = 'bg-[var(--success)]';
                textClass = 'text-[var(--success-foreground)]';
            } else if (variant === 'danger') {
                bgClass = 'bg-red-100';
                textClass = 'text-red-500';
            } else if (variant === 'info') {
                bgClass = 'bg-[var(--info)]';
                textClass = 'text-[var(--info-foreground)]';
            }
            iconEl.className = `shrink-0 w-10 h-10 rounded-full flex items-center justify-center ${bgClass} ${textClass} [&_svg]:w-5 [&_svg]:h-5 [&_svg]:stroke-2`;
            
            let iconSvg = '';
            
            switch(type) {
                case 'confirm':
                    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>';
                    break;
                case 'alert':
                case 'success':
                    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>';
                    break;
                case 'danger':
                    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>';
                    break;
                case 'info':
                    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>';
                    break;
                case 'prompt':
                    iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>';
                    break;
            }
            iconEl.innerHTML = iconSvg;

            // Configure buttons based on type with Tailwind classes
            if (type === 'alert' || type === 'success' || type === 'info') {
                cancelBtn.style.display = 'none';
                confirmBtn.textContent = options.confirmText || 'OK';
                confirmBtn.className = 'btn bg-[var(--foreground)] text-[var(--background)] border border-[var(--foreground)] py-2 px-4 text-sm font-medium rounded-md cursor-pointer transition-all duration-150 ease-in-out hover:opacity-90 active:opacity-95 sm:w-auto w-full';
            } else if (type === 'danger') {
                cancelBtn.style.display = 'inline-flex';
                confirmBtn.textContent = options.confirmText || 'Delete';
                confirmBtn.className = 'btn bg-[#ef4444] text-white border border-[#ef4444] py-2 px-4 text-sm font-medium rounded-md cursor-pointer transition-all duration-150 ease-in-out hover:bg-[#dc2626] hover:border-[#dc2626] sm:w-auto w-full';
            } else {
                cancelBtn.style.display = 'inline-flex';
                confirmBtn.textContent = options.confirmText || 'Confirm';
                confirmBtn.className = 'btn bg-[var(--foreground)] text-[var(--background)] border border-[var(--foreground)] py-2 px-4 text-sm font-medium rounded-md cursor-pointer transition-all duration-150 ease-in-out hover:opacity-90 active:opacity-95 sm:w-auto w-full';
            }

            // Handle prompt input
            if (type === 'prompt') {
                promptInputContainer.style.display = 'block';
                promptInput.value = options.defaultValue || '';
                promptInput.placeholder = options.placeholder || '';
                setTimeout(() => promptInput.focus(), 100);
            } else {
                promptInputContainer.style.display = 'none';
            }

            // Show modal
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';

            // Handle confirm button
            confirmBtn.onclick = () => {
                const resolver = globalModalResolver;
                globalModalResolver = null;

                if (type === 'prompt') {
                    resolver(promptInput.value);
                } else {
                    resolver(true);
                }
                closeGlobalModal();
            };

            // Handle enter key for prompt
            if (type === 'prompt') {
                promptInput.onkeydown = (e) => {
                    if (e.key === 'Enter') {
                        resolve(promptInput.value);
                        closeGlobalModal();
                    } else if (e.key === 'Escape') {
                        resolve(null);
                        closeGlobalModal();
                    }
                };
            }
        });
    }

    function closeGlobalModal() {
        const modal = document.getElementById('globalModal');
        modal.classList.remove('active');
        document.body.style.overflow = '';
        
        if (globalModalResolver) {
            const resolver = globalModalResolver;
            globalModalResolver = null;
            resolver(false);
        }
    }

    // Convenience functions
    function showConfirm(title, message, options = {}) {
        return showModal(title, message, 'confirm', options);
    }

    function showAlert(message, title = 'Success', options = {}) {
        return showModal(title, message, 'alert', { variant: 'success', ...options });
    }

    function showSuccess(message, title = 'Success') {
        return showModal(title, message, 'success', { variant: 'success' });
    }

    function showDanger(title, message, options = {}) {
        return showModal(title, message, 'danger', { variant: 'danger', confirmText: 'Delete', ...options });
    }

    function showInfo(message, title = 'Information') {
        return showModal(title, message, 'info', { variant: 'info' });
    }

    function showPrompt(title, message, defaultValue = '', placeholder = '') {
        return showModal(title, message, 'prompt', { defaultValue, placeholder, variant: 'info' });
    }

    // Modal functions
    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    }

    // Close modal on overlay click
    document.addEventListener('click', function(event) {
        if (event.target.classList.contains('modal-overlay')) {
            event.target.classList.remove('active');
            document.body.style.overflow = '';
        }
    });

    // Close modal on escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const activeModal = document.querySelector('.modal-overlay.active');
            if (activeModal) {
                activeModal.classList.remove('active');
                document.body.style.overflow = '';
            }
        }
    });

    // Page Transition Skeleton Loader for menu items
    document.addEventListener('DOMContentLoaded', function() {
        const mainContent = document.querySelector('.main-content');
        if (!mainContent) return;

        // Add handler for link clicks
        document.addEventListener('click', function(e) {
            const link = e.target.closest('a');
            if (!link) return;

            const href = link.getAttribute('href');
            if (!href) return;

            // Ignore non-navigation links
            if (
                href.startsWith('#') ||
                href.startsWith('javascript:') ||
                href.startsWith('mailto:') ||
                href.startsWith('tel:') ||
                link.getAttribute('target') === '_blank' ||
                link.classList.contains('no-loader') ||
                link.hasAttribute('download')
            ) {
                return;
            }

            // Verify same domain
            try {
                const linkUrl = new URL(link.href, window.location.href);
                if (linkUrl.origin !== window.location.origin) {
                    return;
                }
            } catch(err) {
                return;
            }

            // Trigger premium dashboard skeleton screen
            showPageSkeletonLoader();
            showSidebarSkeletonLoader();
        });

        function showSidebarSkeletonLoader() {
            const sidebarNav = document.querySelector('.sidebar-nav');
            if (!sidebarNav) return;

            const isCollapsed = document.getElementById('sidebar')?.classList.contains('collapsed');
            const scrollPos = sidebarNav.scrollTop;

            let html = '<div class="animate-pulse space-y-4 px-2 py-2">';
            const rowCount = isCollapsed ? 12 : 9;
            
            for (let i = 0; i < rowCount; i++) {
                if (isCollapsed) {
                    html += `
                        <div class="flex items-center justify-center py-3">
                            <div class="w-5 h-5 bg-gray-200 dark:bg-gray-800 rounded-md"></div>
                        </div>
                    `;
                } else {
                    const textWidth = i % 3 === 0 ? 'w-24' : (i % 3 === 1 ? 'w-32' : 'w-28');
                    html += `
                        <div class="flex items-center justify-between px-3 py-3">
                            <div class="flex items-center gap-3 w-full">
                                <div class="w-4 h-4 bg-gray-200 dark:bg-gray-800 rounded-md shrink-0"></div>
                                <div class="h-4 bg-gray-200 dark:bg-gray-800 ${textWidth} rounded-md"></div>
                            </div>
                        </div>
                    `;
                }
            }
            html += '</div>';

            sidebarNav.style.position = 'relative';
            sidebarNav.innerHTML = html;
            sidebarNav.scrollTop = scrollPos;
        }

        function showPageSkeletonLoader() {
            if (document.getElementById('page-skeleton-loader')) return;

            mainContent.style.position = 'relative';

            const loader = document.createElement('div');
            loader.id = 'page-skeleton-loader';
            loader.className = 'absolute inset-0 bg-[#f8fafc] dark:bg-themeDark z-[9999] p-8 overflow-hidden min-h-screen transition-opacity duration-200 opacity-0';
            
            loader.innerHTML = `
                <div class="animate-pulse space-y-8">
                    <!-- Title & Subtitle Placeholder -->
                    <div>
                        <div class="h-7 bg-gray-200 dark:bg-gray-800 rounded-xl w-64 mb-3"></div>
                        <div class="h-3.5 bg-gray-100 dark:bg-gray-800/50 rounded-lg w-96"></div>
                    </div>

                    <!-- Metric Cards Placeholder -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-4">
                        <div class="h-28 bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.05] rounded-[24px] shadow-sm"></div>
                        <div class="h-28 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.05] rounded-[24px] shadow-sm"></div>
                        <div class="h-28 bg-white dark:bg-themeNavy border border-gray-200 dark:border-white/[0.05] rounded-[24px] shadow-sm"></div>
                    </div>

                    <!-- Inner Form or Table Area Placeholder -->
                    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.05] rounded-[32px] p-6 space-y-6 mt-8 shadow-sm">
                        <div class="h-6 bg-gray-200 dark:bg-gray-800 rounded-lg w-40 mb-4"></div>
                        <div class="space-y-4">
                            <div class="h-4 bg-gray-100 dark:bg-gray-800/40 rounded-md w-full"></div>
                            <div class="h-4 bg-gray-100 dark:bg-gray-800/40 rounded-md w-11/12"></div>
                            <div class="h-4 bg-gray-100 dark:bg-gray-800/40 rounded-md w-10/12"></div>
                            <div class="h-4 bg-gray-100 dark:bg-gray-800/40 rounded-md w-full"></div>
                            <div class="h-4 bg-gray-100 dark:bg-gray-800/40 rounded-md w-4/5"></div>
                        </div>
                    </div>
                </div>
            `;
            
            mainContent.appendChild(loader);
            
            // Fade in transition
            setTimeout(() => {
                loader.style.opacity = '1';
            }, 10);
        }
    });

    // Passive Responsive Table Label Synchronizer (UI presentation only — zero app/business logic impact)
    (function () {
        let rafScheduled = false;
        let syncTimer = null;
        const TABLE_NODE_TAGS = new Set(['TABLE', 'THEAD', 'TBODY', 'TR', 'TD', 'TH']);

        function cleanHeaderText(cell) {
            const clone = cell.cloneNode(true);
            clone.querySelectorAll('input, button, select, svg').forEach((el) => el.remove());
            return (clone.textContent || '').replace(/\s+/g, ' ').trim();
        }

        function extractHeaders(table) {
            const thead = table.querySelector(':scope > thead');
            if (!thead) return [];
            const rows = Array.from(thead.querySelectorAll(':scope > tr'));
            if (rows.length === 0) return [];

            // Expand rowspan/colspan into a 2D occupancy grid so column indices align 1:1 with tbody cells
            const grid = [];
            let maxCols = 0;

            rows.forEach((row, rIdx) => {
                if (!grid[rIdx]) grid[rIdx] = [];
                let cIdx = 0;
                const cells = Array.from(row.querySelectorAll(':scope > th, :scope > td'));

                cells.forEach((cell) => {
                    while (grid[rIdx][cIdx] !== undefined) {
                        cIdx++;
                    }

                    const text = cleanHeaderText(cell);
                    const colspan = Math.max(1, parseInt(cell.getAttribute('colspan') || '1', 10) || 1);
                    const rowspan = Math.max(1, parseInt(cell.getAttribute('rowspan') || '1', 10) || 1);

                    for (let dr = 0; dr < rowspan; dr++) {
                        const targetRow = rIdx + dr;
                        if (!grid[targetRow]) grid[targetRow] = [];
                        for (let dc = 0; dc < colspan; dc++) {
                            grid[targetRow][cIdx + dc] = text;
                        }
                    }

                    cIdx += colspan;
                    if (cIdx > maxCols) maxCols = cIdx;
                });
            });

            const headers = [];
            for (let c = 0; c < maxCols; c++) {
                let label = '';
                for (let r = grid.length - 1; r >= 0; r--) {
                    if (grid[r] && grid[r][c] !== undefined) {
                        label = grid[r][c];
                        break;
                    }
                }
                headers.push(label);
            }

            return headers;
        }

        function isInsideLiveClock(node) {
            if (!node || node.nodeType !== 1) return false;
            return node.id === 'live-clock' || Boolean(node.closest && node.closest('#live-clock'));
        }

        function isTableRelatedNode(node) {
            if (!node || node.nodeType !== 1 || isInsideLiveClock(node)) return false;
            if (TABLE_NODE_TAGS.has(node.tagName)) return true;
            return Boolean(node.querySelector && node.querySelector('table, thead, tbody, tr, td, th'));
        }

        function hasTableMutation(mutations) {
            for (let i = 0; i < mutations.length; i++) {
                const mutation = mutations[i];
                if (isInsideLiveClock(mutation.target)) continue;
                if (mutation.target && mutation.target.nodeType === 1 && TABLE_NODE_TAGS.has(mutation.target.tagName)) {
                    return true;
                }
                for (let j = 0; j < mutation.addedNodes.length; j++) {
                    if (isTableRelatedNode(mutation.addedNodes[j])) return true;
                }
                for (let k = 0; k < mutation.removedNodes.length; k++) {
                    if (isTableRelatedNode(mutation.removedNodes[k])) return true;
                }
            }
            return false;
        }

        function syncTable(table) {
            if (
                table.classList.contains('no-responsive-cards') ||
                table.hasAttribute('data-no-card-table') ||
                table.closest('.print-only')
            ) {
                return;
            }

            const headers = extractHeaders(table);
            if (headers.length < 2) {
                return;
            }

            if (table.getAttribute('data-responsive-cards') !== 'true') {
                table.setAttribute('data-responsive-cards', 'true');
            }

            const tbodies = table.querySelectorAll(':scope > tbody');
            tbodies.forEach((tbody) => {
                const rows = tbody.querySelectorAll(':scope > tr');
                rows.forEach((row) => {
                    const cells = Array.from(row.querySelectorAll(':scope > td'));
                    if (cells.length === 0) return;

                    if (cells.length === 1 && (Number(cells[0].getAttribute('colspan') || 1) > 1)) {
                        if (row.getAttribute('data-empty-row') !== 'true') {
                            row.setAttribute('data-empty-row', 'true');
                        }
                        return;
                    }

                    if (row.hasAttribute('data-empty-row')) {
                        row.removeAttribute('data-empty-row');
                    }

                    cells.forEach((cell, idx) => {
                        const label = headers[idx] ?? '';
                        if (cell.getAttribute('data-label') !== label) {
                            cell.setAttribute('data-label', label);
                        }
                        const blockChildren = cell.querySelectorAll(':scope > div, :scope > p, :scope > ul, :scope > ol').length;
                        if (blockChildren > 1) {
                            if (cell.getAttribute('data-multiline') !== 'true') {
                                cell.setAttribute('data-multiline', 'true');
                            }
                        } else if (cell.hasAttribute('data-multiline')) {
                            cell.removeAttribute('data-multiline');
                        }
                    });
                });
            });
        }

        function syncAllTables() {
            rafScheduled = false;
            const container = document.querySelector('.page-content');
            if (!container) return;
            container.querySelectorAll('table').forEach(syncTable);
        }

        function scheduleSync() {
            if (syncTimer !== null) return;
            syncTimer = window.setTimeout(function () {
                syncTimer = null;
                if (rafScheduled) return;
                rafScheduled = true;
                requestAnimationFrame(syncAllTables);
            }, 80);
        }

        document.addEventListener('DOMContentLoaded', function () {
            syncAllTables();
            const container = document.querySelector('.page-content');
            if (!container || typeof MutationObserver === 'undefined') return;
            const observer = new MutationObserver(function (mutations) {
                if (hasTableMutation(mutations)) {
                    scheduleSync();
                }
            });
            observer.observe(container, { childList: true, subtree: true });
        });
    })();
</script>
