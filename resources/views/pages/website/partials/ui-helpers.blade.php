@once
@push('styles')
<style>
    [x-cloak] { display: none !important; }

    /* Thin subtle custom scrollbar matching MACS ERP sidebar/modal aesthetics */
    .web-thin-scroll {
        scrollbar-width: thin;
        scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
    }
    .dark .web-thin-scroll {
        scrollbar-color: rgba(148, 163, 184, 0.25) transparent;
    }
    .web-thin-scroll::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }
    .web-thin-scroll::-webkit-scrollbar-track {
        background: transparent;
    }
    .web-thin-scroll::-webkit-scrollbar-thumb {
        background-color: rgba(148, 163, 184, 0.45);
        border-radius: 9999px;
    }
    .web-thin-scroll::-webkit-scrollbar-thumb:hover {
        background-color: rgba(100, 116, 139, 0.7);
    }
    .dark .web-thin-scroll::-webkit-scrollbar-thumb {
        background-color: rgba(255, 255, 255, 0.16);
    }
    .dark .web-thin-scroll::-webkit-scrollbar-thumb:hover {
        background-color: rgba(255, 255, 255, 0.28);
    }
</style>
@endpush

@push('scripts')
<script>
window.MACSWebsiteUI = {
    monthNames: [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ],

    setBodyScrollLock(locked) {
        document.documentElement.classList.toggle('overflow-hidden', Boolean(locked));
        document.body.classList.toggle('overflow-hidden', Boolean(locked));
    },

    formatDateDisplay(isoDate) {
        if (!isoDate || typeof isoDate !== 'string') return 'Select Date';
        const parts = isoDate.split('-');
        if (parts.length !== 3) return isoDate;
        const y = parseInt(parts[0], 10);
        const m = parseInt(parts[1], 10) - 1;
        const d = parseInt(parts[2], 10);
        if (Number.isNaN(y) || Number.isNaN(m) || Number.isNaN(d) || m < 0 || m > 11) {
            return isoDate;
        }
        return String(d).padStart(2, '0') + ' ' + this.monthNames[m].slice(0, 3) + ' ' + y;
    },

    getCalendarDays(year, month) {
        const y = parseInt(year, 10) || new Date().getFullYear();
        const m = Math.max(0, Math.min(11, parseInt(month, 10) || 0));
        const firstDay = new Date(y, m, 1).getDay();
        const daysInMonth = new Date(y, m + 1, 0).getDate();
        const cells = [];

        for (let i = 0; i < firstDay; i++) {
            cells.push({ day: '', dateStr: '' });
        }
        for (let d = 1; d <= daysInMonth; d++) {
            const mm = String(m + 1).padStart(2, '0');
            const dd = String(d).padStart(2, '0');
            cells.push({ day: d, dateStr: `${y}-${mm}-${dd}` });
        }
        return cells;
    },

    formatBytes(bytes) {
        const num = Number(bytes) || 0;
        if (num <= 0) return '';
        if (num < 1024) return num + ' B';
        if (num < 1024 * 1024) return (num / 1024).toFixed(1) + ' KB';
        return (num / (1024 * 1024)).toFixed(2) + ' MB';
    },

    /**
     * Viewport-anchored floating popover positioning with automatic flip-up
     * (mirrors MACS ERP attendance schedule modal popover engine).
     */
    computePopoverPosition(triggerEl, modalCardId, panelWidth, panelHeight, matchTriggerWidth = false) {
        if (!triggerEl || typeof triggerEl.getBoundingClientRect !== 'function') {
            return { top: 80, left: 80, width: panelWidth };
        }

        const rect = triggerEl.getBoundingClientRect();
        const margin = 12;
        const modalCard = modalCardId ? document.getElementById(modalCardId) : null;
        const modalBottom = modalCard
            ? modalCard.getBoundingClientRect().bottom - 8
            : window.innerHeight - margin;
        const safeBottom = Math.min(window.innerHeight - margin, modalBottom);

        const width = matchTriggerWidth ? Math.max(rect.width, panelWidth) : panelWidth;
        const spaceBelow = safeBottom - rect.bottom - 6;
        const spaceAbove = rect.top - margin - 6;

        let top;
        if (spaceBelow >= panelHeight) {
            top = rect.bottom + 6;
        } else if (spaceAbove >= panelHeight || spaceAbove > spaceBelow) {
            top = Math.max(margin, rect.top - panelHeight - 6);
        } else {
            top = Math.max(margin, Math.min(rect.bottom + 6, window.innerHeight - panelHeight - margin));
        }

        let left = rect.left;
        if (left + width > window.innerWidth - margin) {
            left = rect.right - width;
        }
        left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));

        return {
            top: Math.round(top),
            left: Math.round(left),
            width: Math.round(width),
        };
    },
};
</script>
@endpush
@endonce
