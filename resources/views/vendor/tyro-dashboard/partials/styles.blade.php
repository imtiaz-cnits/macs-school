<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                colors: {
                    themeBlue: '#008ED6',
                    themeGreen: '#009A49',
                    themeDark: '#070E14',
                    themeNavy: '#0F1E2C',
                },
                fontFamily: {
                    sans: ['Figtree', 'Onest', 'sans-serif'],
                }
            }
        }
    }
</script>

{{-- Include shadcn theme variables --}}
@include('tyro-dashboard::partials.shadcn-theme')

<style>
    :root {
        --background: #ffffff;
        --foreground: #09090b;
        --card: #ffffff;
        --card-foreground: #09090b;
        --popover: #ffffff;
        --popover-foreground: #09090b;
        --primary: #008ED6;
        --primary-foreground: #ffffff;
        --secondary: #f4f4f5;
        --secondary-foreground: #18181b;
        --muted: #f4f4f5;
        --muted-foreground: #71717a;
        --accent: #f4f4f5;
        --accent-foreground: #18181b;
        --destructive: #ef4444;
        --destructive-foreground: #fafafa;
        --border: #e4e4e7;
        --input: #e4e4e7;
        --ring: #008ED6;
        --radius: 0.5rem;
        --sidebar: #ffffff;
        --sidebar-foreground: #475569;
        --sidebar-border: #e2e8f0;
        --sidebar-accent: #f0f9ff;
        --sidebar-accent-foreground: #008ED6;
        --sidebar-primary: #008ED6;
        --sidebar-primary-foreground: #ffffff;
        @if($sidebar_bg = config('tyro-dashboard.branding.sidebar_bg'))
            --sidebar: {{ $sidebar_bg }} !important;
        @endif
        @if($sidebar_text = config('tyro-dashboard.branding.sidebar_text'))
            --sidebar-foreground: {{ $sidebar_text }} !important;
        @endif
    }
    
    .dark {
        --background: #070E14;
        --foreground: #fafafa;
        --card: #0F1E2C;
        --card-foreground: #fafafa;
        --popover: #0F1E2C;
        --popover-foreground: #fafafa;
        --primary: #008ED6;
        --primary-foreground: #ffffff;
        --secondary: rgba(255, 255, 255, 0.06);
        --secondary-foreground: #fafafa;
        --muted: rgba(255, 255, 255, 0.04);
        --muted-foreground: #a1a1aa;
        --accent: rgba(0, 142, 214, 0.08);
        --accent-foreground: #fafafa;
        --destructive: #7f1d1d;
        --destructive-foreground: #fafafa;
        --border: rgba(255, 255, 255, 0.08);
        --input: rgba(255, 255, 255, 0.08);
        --ring: #008ED6;
        --sidebar: #070E14;
        --sidebar-foreground: #cbd5e1;
        --sidebar-border: rgba(255,255,255,0.06);
        --sidebar-accent: rgba(0, 142, 214, 0.12);
        --sidebar-accent-foreground: #ffffff;
        --sidebar-primary: #008ED6;
        --sidebar-primary-foreground: #ffffff;
    }

    [x-cloak] {
        display: none !important;
    }

    *,
    *::before,
    *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    html {
        scrollbar-width: thin;
        scrollbar-color: var(--border) var(--background);
    }

    html::-webkit-scrollbar {
        width: 10px;
    }

    html::-webkit-scrollbar-track {
        background: var(--background);
    }

    html::-webkit-scrollbar-thumb {
        background-color: var(--border);
        border-radius: 6px;
        border: 2px solid var(--background);
    }

    html::-webkit-scrollbar-thumb:hover {
        background-color: var(--muted-foreground);
    }

    body {
        font-family: 'Figtree', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif !important;
        background-color: var(--background);
        min-height: 100vh;
        line-height: 1.6;
        color: var(--foreground);
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
        font-size: 16px;
    }

    h1, h2, h3, h4, h5, h6, .font-secondary {
        font-family: 'Onest', 'Figtree', sans-serif !important;
    }

    /* Dashboard Layout */
    .dashboard-layout {
        display: flex;
        min-height: 100vh;
        background-color: var(--background);
    }

    /* Sidebar - Vercel style overrides */
    .sidebar {
        width: 250px;
        position: fixed;
        top: 0;
        left: 0;
        height: 100vh;
        overflow-y: auto;
        overflow-x: hidden !important;
        z-index: 100;
        transition: width 0.2s ease, transform 0.2s ease;
        display: flex;
        flex-direction: column;
        scrollbar-width: thin;
        scrollbar-color: var(--border) transparent;
        background-color: #ffffff !important;
        border-right: 1px solid #eaeaea !important;
    }

    .dark .sidebar {
        background-color: #000000 !important;
        border-right: 1px solid #111111 !important;
    }

    /* Custom Scrollbar for Sidebar */
    .sidebar::-webkit-scrollbar {
        width: 4px;
    }

    .sidebar::-webkit-scrollbar-track {
        background: transparent;
    }

    .sidebar::-webkit-scrollbar-thumb {
        background-color: var(--sidebar-border);
        border-radius: 2px;
    }

    /* Floating Submenu Popup for Collapsed Sidebar */
    .sidebar-popup-menu {
        display: none !important;
    }

    /* Collapsed Sidebar (Desktop Only — Mobile/Tablet uses full-width off-canvas drawer) */
    @media (min-width: 1024px) {
        .sidebar.collapsed {
            width: 70px !important;
            overflow: visible !important;
        }

        .sidebar.collapsed .sidebar-nav {
            overflow: visible !important;
        }

        .sidebar.collapsed .sidebar-header {
            display: flex !important;
            justify-content: center !important;
            padding: 0 !important;
        }

        .sidebar.collapsed .sidebar-logo {
            justify-content: center !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .sidebar.collapsed .sidebar-logo-text {
            opacity: 0 !important;
            visibility: hidden !important;
            display: none !important;
        }

        .sidebar.collapsed .sidebar-link,
        .sidebar.collapsed .sidebar-section-title {
            justify-content: center !important;
            padding: 9px 0 !important;
            margin: 4px 8px !important;
            border-radius: 8px !important;
            width: calc(100% - 16px) !important;
        }

        .sidebar.collapsed .sidebar-link > span:first-child {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 0 !important;
        }

        .sidebar.collapsed .sidebar-link svg {
            opacity: 1 !important;
            margin: 0 !important;
            width: 18px !important;
            height: 18px !important;
        }

        .sidebar.collapsed .sidebar-text,
        .sidebar.collapsed .sidebar-link > span:last-child {
            display: none !important;
        }

        .sidebar.collapsed .sidebar-section-heading {
            display: none !important;
        }

        .sidebar.collapsed .sidebar-submenu {
            display: none !important;
        }

        .sidebar.collapsed .sidebar-back-btn {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            width: 36px !important;
            height: 36px !important;
            padding: 0 !important;
            margin: 8px auto 12px auto !important;
            border-radius: 8px !important;
        }

        .sidebar.collapsed .sidebar-back-btn span {
            display: none !important;
        }

        .sidebar.collapsed .group\/trigger:hover .sidebar-popup-menu {
            display: block !important;
        }
    }

    /* Vercel Sidebar Links & Accords styling */
    .sidebar-link, .sidebar-section-title {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        padding: 9px 12px !important;
        margin: 8px 8px !important;
        font-size: 14px !important;
        font-weight: 500 !important;
        color: #5b5b5b !important;
        background-color: transparent !important;
        border-radius: 6px !important;
        border-left: none !important;
        transition: background-color 0.15s ease, color 0.15s ease, padding 0.15s ease !important;
        cursor: pointer;
        text-decoration: none;
    }
    .dark .sidebar-link, .dark .sidebar-section-title {
        color: #9c9c9c !important;
    }

    .sidebar-link svg, .sidebar-section-title svg {
        width: 16px !important;
        height: 16px !important;
        opacity: 0.7;
        transition: opacity 0.15s ease;
        flex-shrink: 0;
    }

    .sidebar-link:hover, .sidebar-section-title:hover {
        background-color: rgba(0, 0, 0, 0.04) !important;
        color: #000000 !important;
    }
    .dark .sidebar-link:hover, .dark .sidebar-section-title:hover {
        background-color: rgba(255, 255, 255, 0.08) !important;
        color: #ffffff !important;
    }
    .sidebar-link:hover svg, .sidebar-section-title:hover svg {
        opacity: 1 !important;
    }

    .sidebar-link.active, .sidebar-section.open .sidebar-section-title {
        background-color: rgba(0, 0, 0, 0.06) !important;
        color: #000000 !important;
        font-weight: 600 !important;
        padding-left: 10px !important;
    }
    .dark .sidebar-link.active, .dark .sidebar-section.open .sidebar-section-title {
        background-color: rgba(255, 255, 255, 0.1) !important;
        color: #ffffff !important;
    }
    .sidebar-link.active svg, .sidebar-section.open .sidebar-section-title svg {
        opacity: 1 !important;
    }

    /* Highlighted Back Button styling */
    .sidebar-back-btn {
        width: calc(100% - 16px) !important;
        margin: 0 8px 12px 8px !important;
        display: flex !important;
        align-items: center !important;
        gap: 0.65rem !important;
        padding: 9px 12px !important;
        font-size: 13.5px !important;
        font-weight: 800 !important;
        color: #008ED6 !important;
        background-color: rgba(0, 142, 214, 0.05) !important;
        border: 1px solid rgba(0, 142, 214, 0.15) !important;
        border-radius: 8px !important;
        transition: all 0.15s ease !important;
        cursor: pointer !important;
    }
    .dark .sidebar-back-btn {
        background-color: rgba(0, 142, 214, 0.08) !important;
        border: 1px solid rgba(0, 142, 214, 0.2) !important;
        color: #008ed6 !important;
    }
    .sidebar-back-btn:hover {
        background-color: rgba(0, 142, 214, 0.1) !important;
        border-color: rgba(0, 142, 214, 0.3) !important;
        transform: translateX(-2px) !important;
    }
    .sidebar-back-btn svg {
        width: 14px !important;
        height: 14px !important;
        stroke-width: 3.5 !important;
        color: #008ED6 !important;
        opacity: 1 !important;
    }

    /* Submenus Vercel Style (Clean indentation, no lines) */
    .sidebar-submenu {
        background-color: transparent !important;
        border-left: none !important;
        margin-left: 0 !important;
        margin-right: 0 !important;
        padding-left: 14px !important;
        padding-right: 0 !important;
    }

    .sidebar-submenu .sidebar-link {
        font-size: 13px !important;
        padding: 7.5px 12px !important;
        margin: 2px 8px !important;
    }

    /* Main Content */
    .main-content {
        flex: 1;
        margin-left: 250px;
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        transition: margin-left 0.3s ease;
        background-color: var(--background);
    }

    @media (min-width: 1024px) {
        .sidebar.collapsed ~ .main-content {
            margin-left: 70px;
        }
    }

    /* Mobile Drawer Controls (Hidden on Desktop 1024px+) */
    .mobile-menu-btn,
    .sidebar-overlay {
        display: none;
    }

    /* Top Bar - shadcn style */
    .topbar {
        position: sticky;
        top: 0;
        z-index: 50;
        background-color: var(--background);
        border-bottom: 1px solid var(--border);
        padding: 0 1.5rem;
        height: 64px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    /* User Dropdown */
    .user-dropdown {
        position: relative;
    }

    .user-dropdown-menu {
        position: absolute;
        right: 0;
        top: calc(100% + 8px);
        width: 220px;
        background-color: var(--background);
        border: 1px solid var(--border);
        border-radius: 12px;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        padding: 0.5rem;
        display: none;
        z-index: 100;
    }

    .user-dropdown.active .user-dropdown-menu {
        display: block;
    }

    .dropdown-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.625rem 0.75rem;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--foreground);
        text-decoration: none;
        border-radius: 8px;
        transition: background-color 0.15s ease;
        cursor: pointer;
    }

    .dropdown-item:hover {
        background-color: var(--accent);
        color: var(--accent-foreground);
    }

    .dropdown-item-danger {
        color: #ef4444;
    }

    .dropdown-item-danger:hover {
        background-color: #fee2e2;
        color: #ef4444;
    }

    .dropdown-divider {
        height: 1px;
        background-color: var(--border);
        margin: 0.5rem 0;
    }

    /* Content Area */
    .content-body {
        flex: 1;
        padding: 1.5rem;
        background-color: var(--background);
    }

    .page-content {
        width: 100%;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 1.2rem 1.5rem;
        display: flex;
        flex-direction: column;
        /* gap: 1.5rem; */
        box-sizing: border-box;
    }


    /* ==========================================
       MACS School Premium Global Class Overrides
       ========================================== */

    /* Cards */
    .card {
        background-color: var(--card);
        border: 1px solid var(--border);
        border-radius: 24px !important; /* rounded-3xl */
        padding: 1.5rem;
        box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05) !important;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .card:hover {
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.08), 0 2px 4px -1px rgba(0, 0, 0, 0.04) !important;
        transform: translateY(-1px);
    }

    .card-body {
        padding: 0;
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        border-radius: 16px !important; /* rounded-2xl */
        font-size: 0.75rem !important;
        font-weight: 900 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.1em !important;
        padding: 0.625rem 1.25rem !important;
        transition: all 0.2s ease-in-out !important;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
        white-space: nowrap;
    }

    .btn-sm {
        padding: 0.45rem 0.9rem !important;
        font-size: 0.7rem !important;
        border-radius: 12px !important; /* Smaller border radius for smaller buttons */
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        font-weight: 900 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.1em !important;
        transition: all 0.2s ease-in-out !important;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
        white-space: nowrap;
    }

    .btn-xs {
        padding: 0.35rem 0.7rem !important;
        font-size: 0.65rem !important;
        border-radius: 8px !important;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.25rem;
        font-weight: 900 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.05em !important;
        transition: all 0.2s ease-in-out !important;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
        white-space: nowrap;
    }

    .btn:hover, .btn-sm:hover, .btn-xs:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }

    .btn-primary {
        background: linear-gradient(to right, #008ED6, #009A49) !important;
        color: #ffffff !important;
        border: none !important;
    }

    .btn-primary:hover {
        opacity: 0.95;
        box-shadow: 0 10px 15px -3px rgba(0, 142, 214, 0.25) !important;
    }

    .btn-secondary {
        background-color: var(--secondary) !important;
        color: var(--secondary-foreground) !important;
        border: 1px solid var(--border) !important;
    }

    .btn-secondary:hover {
        background-color: var(--accent) !important;
    }

    .btn-ghost {
        background: transparent !important;
        color: var(--foreground) !important;
        border: none !important;
    }

    .btn-ghost:hover {
        background-color: var(--accent) !important;
        color: var(--accent-foreground) !important;
    }

    /* Form Fields */
    .form-input,
    .form-select,
    .form-textarea {
        width: 100%;
        height: 42px;
        padding: 0.5rem 1rem;
        border-radius: 12px !important; /* rounded-xl */
        border: 2px solid var(--border) !important;
        background-color: var(--background) !important;
        color: var(--foreground) !important;
        font-size: 0.875rem !important;
        font-weight: 500 !important;
        transition: all 0.2s ease !important;
        outline: none !important;
        box-sizing: border-box;
    }

    .form-input:focus,
    .form-select:focus,
    .form-textarea:focus {
        border-color: #008ED6 !important;
        box-shadow: 0 0 0 4px rgba(0, 142, 214, 0.1) !important;
    }

    .form-label {
        font-size: 10px !important;
        font-weight: 900 !important;
        letter-spacing: 0.1em !important;
        text-transform: uppercase !important;
        color: var(--muted-foreground) !important;
        margin-bottom: 0.5rem !important;
        display: block;
    }

    /* Tables */
    .table-container {
        width: 100%;
        overflow-x: auto;
        border-radius: 16px !important;
        border: 1px solid var(--border) !important;
        background-color: var(--card);
    }

    .table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    .table th {
        font-size: 10px !important;
        font-weight: 900 !important;
        letter-spacing: 0.15em !important;
        text-transform: uppercase !important;
        color: var(--muted-foreground) !important;
        padding: 1rem 1.5rem !important;
        border-bottom: 1px solid var(--border) !important;
        background-color: var(--muted) !important;
    }

    .table td {
        padding: 1rem 1.5rem !important;
        border-bottom: 1px solid var(--border) !important;
        font-size: 0.875rem !important;
        color: var(--foreground) !important;
        background-color: transparent !important;
    }

    .table tr:last-child td {
        border-bottom: none !important;
    }

    .table tr:hover td {
        background-color: var(--accent) !important;
    }

    /* Badges */
    .badge {
        display: inline-flex;
        align-items: center;
        font-size: 10px !important;
        font-weight: 900 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.05em !important;
        padding: 0.25rem 0.75rem !important;
        border-radius: 8px !important; /* rounded-lg */
        white-space: nowrap;
    }

    .badge-primary {
        background-color: rgba(0, 142, 214, 0.1) !important;
        color: #008ED6 !important;
        border: 1px solid rgba(0, 142, 214, 0.2) !important;
    }

    .badge-success {
        background-color: rgba(0, 154, 73, 0.1) !important;
        color: #009A49 !important;
        border: 1px solid rgba(0, 154, 73, 0.2) !important;
    }

    .badge-danger {
        background-color: rgba(239, 68, 68, 0.1) !important;
        color: #ef4444 !important;
        border: 1px solid rgba(239, 68, 68, 0.2) !important;
    }

    .badge-secondary {
        background-color: var(--secondary) !important;
        color: var(--muted-foreground) !important;
        border: 1px solid var(--border) !important;
    }

    /* Action Buttons in tables */
    .action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px !important;
        height: 32px !important;
        border-radius: 8px !important;
        border: 1px solid var(--border) !important;
        background-color: var(--background) !important;
        color: var(--muted-foreground) !important;
        transition: all 0.2s ease !important;
        cursor: pointer;
        text-decoration: none;
    }

    .action-btn:hover {
        background-color: var(--accent) !important;
        color: var(--foreground) !important;
        border-color: var(--foreground) !important;
    }

    .action-btn svg {
        width: 16px !important;
        height: 16px !important;
    }

    /* Page Header */
    .page-header {
        margin-bottom: 1.5rem;
    }

    .page-title {
        font-size: 1.875rem !important; /* text-3xl */
        font-weight: 900 !important; /* font-black */
        letter-spacing: -0.025em !important; /* tracking-tight */
        color: var(--foreground) !important;
    }

    .page-description {
        font-size: 0.875rem !important; /* text-sm */
        font-weight: 500 !important; /* font-medium */
        color: var(--muted-foreground) !important;
        margin-top: 0.25rem;
    }
    .transition-colors {
        transition-property: color, background-color, border-color, text-decoration-color, fill, stroke;
        transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
        transition-duration: 150ms;
    }

    .transition-all {
        transition-property: all;
        transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
        transition-duration: 150ms;
    }

    .duration-200 {
        transition-duration: 200ms;
    }

    .duration-300 {
        transition-duration: 300ms;
    }

    .ease-in-out {
        transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Search and Filters Layout overrides */
    .filters-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 1rem;
        width: 100%;
    }

    .search-box {
        position: relative;
        flex: 1;
        min-width: 200px;
    }

    .search-box svg {
        position: absolute;
        left: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        color: var(--muted-foreground);
        pointer-events: none;
    }

    .search-box .form-input {
        padding-left: 2.25rem !important;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }

    .filter-label {
        font-size: 10px !important;
        font-weight: 900 !important;
        letter-spacing: 0.1em !important;
        text-transform: uppercase !important;
        color: var(--muted-foreground) !important;
    }

    /* Users / Accounts Cell Table Components */
    .user-cell {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        color: var(--foreground);
    }

    .user-cell-avatar {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background-color: var(--secondary);
        color: var(--foreground);
        font-size: 0.875rem;
        font-weight: 700;
        overflow: hidden;
    }

    .user-cell-name {
        font-weight: 700;
        color: var(--foreground);
    }

    .user-cell-email {
        font-size: 0.75rem;
        color: var(--muted-foreground);
    }

    .badge-list {
        display: flex;
        flex-wrap: wrap;
        gap: 0.375rem;
    }

    .sidebar-logo-text {
        background: linear-gradient(to right, #008ED6, #009A49) !important;
        -webkit-background-clip: text !important;
        background-clip: text !important;
        -webkit-text-fill-color: transparent !important;
        color: transparent !important;
    }

    /* ==============================================================
       Mobile & Tablet Responsive Overrides ONLY (< 1024px, screen only)
       Desktop (>= 1024px) & print layouts remain 100% untouched.
       ============================================================== */
    @media screen and (max-width: 1023.98px) {
        html,
        body {
            overflow-x: clip;
        }

        .dashboard-layout {
            width: 100%;
            max-width: 100%;
        }

        .sidebar {
            width: min(280px, 85vw) !important;
            max-width: 85vw;
            height: 100dvh;
            z-index: 200;
            transform: translateX(-100%);
            transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.25s ease;
            box-shadow: none;
            -webkit-overflow-scrolling: touch;
        }

        .sidebar.active {
            transform: translateX(0);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
        }

        .sidebar-nav {
            -webkit-overflow-scrolling: touch;
        }

        .sidebar-overlay {
            display: block;
            position: fixed;
            inset: 0;
            background-color: rgba(7, 14, 20, 0.55);
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            z-index: 190;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.25s ease, visibility 0.25s ease;
        }

        .sidebar-overlay.active {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .main-content {
            margin-left: 0 !important;
            width: 100%;
            max-width: 100%;
            min-width: 0;
        }

        .desktop-collapse-btn {
            display: none !important;
        }

        .mobile-menu-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background-color: var(--secondary);
            border: 1px solid var(--border);
            color: var(--foreground);
            cursor: pointer;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .mobile-menu-btn:hover {
            color: #008ED6;
        }

        .mobile-menu-btn svg {
            width: 20px;
            height: 20px;
        }

        .topbar {
            padding: 0 1rem;
            gap: 0.5rem;
        }

        .page-content {
            padding: 1rem;
        }

        .content-body {
            padding: 1rem;
        }

        .card {
            padding: 1.25rem;
            border-radius: 20px !important;
        }

        /* 1. Smaller Page Titles across all pages (Tablet) */
        html body .page-content h1,
        html body .page-content .page-title {
            font-size: 1.375rem !important;
            line-height: 1.25 !important;
        }

        html body .page-content h1 svg {
            width: 1.375rem !important;
            height: 1.375rem !important;
            flex-shrink: 0 !important;
        }

        /* 2. Wrap Tab Buttons & Header Action Rows cleanly on Tablet/Mobile */
        html body .page-content [role="tablist"],
        html body .page-content .tabs,
        html body .page-content .nav-tabs,
        html body .page-content div.flex:has(> a[class*="border-b-2"]),
        html body .page-content div.flex:has(> button[class*="border-b-2"]),
        html body .page-content div.inline-flex:has(> button[role="tab"]),
        html body .page-content div.inline-flex:has(> a[role="tab"]),
        html body .page-content div.inline-flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> button):not(:has(input[type="file"])):not(:has(table)),
        html body .page-content div.inline-flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> a):not(:has(input[type="file"])):not(:has(table)),
        html body .page-content div.flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> button):not(:has(input[type="file"])):not(:has(table)),
        html body .page-content div.flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> a):not(:has(input[type="file"])):not(:has(table)),
        html body .page-content div.mb-6.flex:has(> button:nth-of-type(2)):not(:has(h1)):not(:has(input)):not(:has(table)) {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: flex-start !important;
            align-items: center !important;
            gap: 0.375rem !important;
            overflow-x: visible !important;
            max-width: 100% !important;
        }

        html body .page-content div.flex:has(> .btn-sm),
        html body .page-content div.flex:has(> .btn),
        html body .page-content div.flex-col:has(> div > h1) > div.flex,
        html body .page-content div.flex-col:has(> h1) > div.flex {
            flex-wrap: wrap !important;
        }

        /* 5. Universal Compact Box-Type Tables (Tablet: 2 cards/row, Mobile: 1 card/row) */
        .table-container,
        .overflow-x-auto {
            -webkit-overflow-scrolling: touch;
            max-width: 100%;
        }

        /* Standalone .table-container (e.g. Class Management, Sessions, Subjects, Routine Directory):
           preserve crisp outer box frame with padding around cards */
        html body .page-content .table-container:has(table[data-responsive-cards="true"]) {
            overflow: visible !important;
            padding: 14px !important;
            border-radius: 18px !important;
            background-color: var(--card) !important;
            border: 1px solid var(--border) !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04) !important;
        }

        /* Nested .table-container inside an already-framed card: avoid double box/double border */
        html body .page-content :is(.card, div.rounded-3xl, div.rounded-2xl, section.rounded-3xl, section.rounded-2xl) .table-container:has(table[data-responsive-cards="true"]),
        html body .page-content .overflow-x-auto:has(table[data-responsive-cards="true"]) {
            overflow: visible !important;
            border: none !important;
            background: transparent !important;
            background-color: transparent !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 0 !important;
        }

        /* Card containers wrapping responsive tables (including overflow-hidden cards without p-* like Staff Attendance, Users, Payments) */
        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]),
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) {
            padding: 14px !important;
        }

        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]) > div:has(table[data-responsive-cards="true"]):not(.table-container),
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) > div:has(table[data-responsive-cards="true"]):not(.table-container),
        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]) div:is(.px-6, .px-5, .p-6, .p-5):has(table[data-responsive-cards="true"]):not(.table-container),
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) div:is(.px-6, .px-5, .p-6, .p-5):has(table[data-responsive-cards="true"]):not(.table-container) {
            padding: 0 !important;
        }

        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]) > div.border-b,
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) > div.border-b,
        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]) > div > div.border-b:not(:has(table)),
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) > div > div.border-b:not(:has(table)) {
            padding: 0 0 12px 0 !important;
            margin-bottom: 12px !important;
        }

        html body .page-content div.rounded-3xl:has(table[data-responsive-cards="true"]) > div.border-t,
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]) > div.border-t {
            padding: 12px 0 0 0 !important;
            margin-top: 12px !important;
            background: transparent !important;
        }

        html body .page-content table[data-responsive-cards="true"] {
            display: block !important;
            width: 100% !important;
            border: none !important;
            background: transparent !important;
        }

        html body .page-content table[data-responsive-cards="true"] > thead {
            display: none !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 12px !important;
            row-gap: 12px !important;
            column-gap: 12px !important;
            width: 100% !important;
            border: none !important;
        }

        /* Respect Alpine x-show / x-cloak / hidden on tbody, tfoot, tr & td so skeleton/error/empty placeholders NEVER stay permanently visible */
        html body .page-content table[data-responsive-cards="true"] > tbody[style*="display: none"],
        html body .page-content table[data-responsive-cards="true"] > tbody[style*="display:none"],
        html body .page-content table[data-responsive-cards="true"] > tbody.hidden,
        html body .page-content table[data-responsive-cards="true"] > tbody[x-cloak],
        html body .page-content table[data-responsive-cards="true"] > tfoot[style*="display: none"],
        html body .page-content table[data-responsive-cards="true"] > tfoot[style*="display:none"],
        html body .page-content table[data-responsive-cards="true"] > tfoot.hidden,
        html body .page-content table[data-responsive-cards="true"] > tfoot[x-cloak] {
            display: none !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody:not([style*="display: none"]):not([style*="display:none"]):not(.hidden):not([x-cloak]) + tbody:not([style*="display: none"]):not([style*="display:none"]):not(.hidden):not([x-cloak]) {
            margin-top: 12px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr {
            display: flex !important;
            flex-direction: column !important;
            background-color: var(--card) !important;
            border: 1px solid var(--border) !important;
            border-radius: 14px !important;
            padding: 10px 12px !important;
            margin: 0 !important;
            gap: 0 !important;
            min-width: 0 !important;
            width: 100% !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04) !important;
        }

        /* Respect Alpine x-show / hidden skeleton, empty rows & conditional cells so they never stay permanently visible */
        html body .page-content table[data-responsive-cards="true"] > tbody > tr[style*="display: none"],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr[style*="display:none"],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr.hidden,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr[x-cloak],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr > td[style*="display: none"],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr > td[style*="display:none"],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr > td.hidden,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr > td[x-cloak] {
            display: none !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr[data-empty-row="true"] {
            grid-column: 1 / -1 !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            padding: 14px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr[data-empty-row="true"] > td {
            display: block !important;
            width: 100% !important;
            border: none !important;
            padding: 0 !important;
            text-align: center !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr[data-empty-row="true"] > td::before {
            display: none !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 0.5rem !important;
            width: 100% !important;
            min-height: 0 !important;
            padding: 3.5px 0 !important;
            margin: 0 !important;
            border: none !important;
            border-bottom: 1px dashed var(--border) !important;
            font-size: 0.78rem !important;
            line-height: 1.3 !important;
            text-align: right !important;
            white-space: normal !important;
            word-break: break-word !important;
            background: transparent !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:first-child {
            padding-top: 0 !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:last-child {
            border-bottom: none !important;
            padding-bottom: 0 !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td::before {
            content: attr(data-label);
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted-foreground);
            text-align: left;
            flex-shrink: 0;
            max-width: 44%;
            line-height: 1.25;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-label=""]::before,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:not([data-label])::before {
            display: none !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-label=""] {
            justify-content: flex-start !important;
            text-align: left !important;
        }

        /* Compact Left-Label / Right-Stack Grid for multi-line & badge+subtitle cells (zero wasted blank space, tighter card height) */
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-multiline="true"],
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> span):has(> div) {
            display: grid !important;
            grid-template-columns: minmax(74px, 38%) minmax(0, 1fr) !important;
            column-gap: 8px !important;
            row-gap: 2px !important;
            align-items: center !important;
            justify-content: stretch !important;
            text-align: right !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-multiline="true"]::before,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> span):has(> div)::before {
            grid-column: 1 !important;
            grid-row: 1 / span 6 !important;
            align-self: start !important;
            max-width: 100% !important;
            padding-top: 2px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-multiline="true"] > *,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> span):has(> div) > * {
            grid-column: 2 !important;
            justify-self: end !important;
            max-width: 100% !important;
            min-width: 0 !important;
            text-align: right !important;
            margin-top: 0 !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td[data-multiline="true"] > div.flex,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> span):has(> div) > div.flex {
            justify-content: flex-end !important;
            flex-wrap: wrap !important;
            gap: 4px !important;
        }

        /* Compact Horizontal Avatar Profile Cell (e.g., Personnel Profile, Student Profile, Staff Profile):
           keeps avatar neatly beside name/IDs/email with zero left-side blank void */
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12)),
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.user-cell) {
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            justify-content: flex-start !important;
            gap: 4px !important;
            text-align: left !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12))::before,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.user-cell)::before {
            max-width: 100% !important;
            text-align: left !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12)) > div.flex,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.user-cell) > div.user-cell {
            width: 100% !important;
            flex-wrap: nowrap !important;
            align-items: center !important;
            justify-content: flex-start !important;
            gap: 0.625rem !important;
            text-align: left !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12)) > div.flex > div:first-child {
            width: 36px !important;
            height: 36px !important;
            flex-shrink: 0 !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12)) > div.flex > div.min-w-0 {
            flex: 1 1 0% !important;
            min-width: 0 !important;
            text-align: left !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td:has(> div.flex > div:is(.w-9, .w-10, .w-11, .w-12)) > div.flex > div.min-w-0 .mt-1 {
            margin-top: 2px !important;
        }

        /* Allow long wrapped metadata inside mobile table cards without forcing horizontal overflow */
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td .whitespace-nowrap {
            white-space: normal !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > img {
            width: 36px !important;
            height: 36px !important;
            border-radius: 10px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > div,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > span {
            max-width: 100%;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > div.flex,
        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > div.inline-flex {
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 0.25rem;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > div.flex.flex-col {
            align-items: flex-end !important;
            text-align: right !important;
            gap: 2px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td > div.flex.flex-col > div.flex {
            justify-content: flex-end !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tfoot {
            display: block !important;
            margin-top: 0.5rem !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tfoot > tr {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: space-between !important;
            gap: 0.375rem 0.75rem !important;
            background-color: var(--muted) !important;
            border: 1px solid var(--border) !important;
            border-radius: 12px !important;
            padding: 10px 14px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tfoot > tr > td,
        html body .page-content table[data-responsive-cards="true"] > tfoot > tr > th {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.25rem !important;
            border: none !important;
            padding: 0 !important;
            font-size: 0.78rem !important;
        }
    }

    @media screen and (max-width: 767.98px) {
        .topbar {
            padding: 0 0.75rem;
            height: 58px;
        }

        /* 6. Mobile Topbar Back Button: Show only back icon + "Back" text */
        .topbar-back-wrap a,
        .topbar-back-wrap button {
            font-size: 0 !important;
            gap: 0.35rem !important;
            padding: 0.375rem 0.65rem !important;
            white-space: nowrap !important;
            line-height: 1 !important;
        }

        .topbar-back-wrap a > span,
        .topbar-back-wrap button > span {
            display: none !important;
        }

        .topbar-back-wrap a svg,
        .topbar-back-wrap button svg {
            width: 15px !important;
            height: 15px !important;
            flex-shrink: 0 !important;
        }

        .topbar-back-wrap a::after,
        .topbar-back-wrap button::after {
            content: 'Back';
            font-size: 0.75rem !important;
            font-weight: 800 !important;
            line-height: 1 !important;
        }

        .page-content {
            padding: 12px !important;
        }

        .content-body {
            padding: 12px !important;
        }

        .page-header {
            margin-bottom: 12px !important;
        }

        /* 9. Uniform 12px (p-3 / m-3 / gap-3) Mobile Spacing Rhythm across all pages */
        html body .page-content .mb-6,
        html body .page-content .mb-8,
        html body .page-content .mb-10 {
            margin-bottom: 12px !important;
        }

        html body .page-content .mt-6,
        html body .page-content .mt-8,
        html body .page-content .mt-10 {
            margin-top: 12px !important;
        }

        html body .page-content .gap-5,
        html body .page-content .gap-6,
        html body .page-content .gap-8 {
            gap: 12px !important;
        }

        html body .page-content .space-y-5 > :not([hidden]) ~ :not([hidden]),
        html body .page-content .space-y-6 > :not([hidden]) ~ :not([hidden]),
        html body .page-content .space-y-8 > :not([hidden]) ~ :not([hidden]) {
            margin-top: 12px !important;
        }

        /* 1 & 7. Smaller Left-Aligned Page Titles & Subtitles on Mobile */
        html body .page-content h1,
        html body .page-content .page-title {
            font-size: 1.15rem !important;
            line-height: 1.25 !important;
            gap: 0.5rem !important;
            text-align: left !important;
            justify-content: flex-start !important;
            max-width: 100% !important;
            overflow-wrap: break-word !important;
        }

        html body .page-content h1 svg {
            width: 1.2rem !important;
            height: 1.2rem !important;
            flex-shrink: 0 !important;
        }

        html body .page-content h1 + p {
            font-size: 0.75rem !important;
            line-height: 1.4 !important;
            text-align: left !important;
            overflow-wrap: break-word !important;
        }

        html body .page-content div.flex-col:has(> div > h1),
        html body .page-content div.flex-col:has(> h1),
        html body .page-content div.flex-col:has(> div > div > h1),
        html body .page-content div.flex-col:has(> div > h1) > div,
        html body .page-content div.flex-col:has(> h1) > div {
            align-items: flex-start !important;
            text-align: left !important;
            justify-content: flex-start !important;
            max-width: 100% !important;
        }

        html body .page-content div.flex-col:has(> div > h1) > div,
        html body .page-content div.flex-col:has(> h1) > div {
            width: 100% !important;
            max-width: 100% !important;
        }

        /* 6 & 10. Global Overflow Guard: Wrap horizontal tags, badges, header groups & long text on Mobile */
        html body .page-content div.flex.shrink-0:not([class*="w-8"]):not([class*="w-9"]):not([class*="w-10"]):not([class*="w-11"]):not([class*="w-12"]):not(.fixed) {
            flex-shrink: 1 !important;
            flex-wrap: wrap !important;
            max-width: 100% !important;
        }

        html body .page-content span[class*="rounded-xl"].whitespace-nowrap,
        html body .page-content span[class*="rounded-2xl"].whitespace-nowrap,
        html body .page-content div.flex:has(> h1) span.whitespace-nowrap,
        html body .page-content div.flex-col:has(> div > h1) span.whitespace-nowrap {
            white-space: normal !important;
            height: auto !important;
            min-height: 36px !important;
            padding-top: 0.4rem !important;
            padding-bottom: 0.4rem !important;
            max-width: 100% !important;
            line-height: 1.3 !important;
            overflow-wrap: break-word !important;
        }

        html body .page-content [x-data*="studentIdentityCustomizer"] button,
        html body .page-content [x-data*="studentIdentityCustomizer"] input {
            font-size: 0.6875rem !important;
        }

        /* 2, 3, 6 & 7. Left-Aligned Wrapped Tab Buttons & Compact Font Size on Mobile */
        html body .page-content [role="tab"],
        html body .page-content .tabs > a,
        html body .page-content .tabs > button,
        html body .page-content .nav-tabs > a,
        html body .page-content .nav-tabs > button,
        html body .page-content div.flex > a[class*="border-b-2"],
        html body .page-content div.flex > button[class*="border-b-2"],
        html body .page-content div.inline-flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > button,
        html body .page-content div.inline-flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > a,
        html body .page-content div.flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > button,
        html body .page-content div.flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > a,
        html body .page-content div.mb-6.flex:has(> button:nth-of-type(2)):not(:has(h1)):not(:has(input)):not(:has(table)) > button {
            padding: 0.45rem 0.65rem !important;
            font-size: 0.6875rem !important;
            line-height: 1.25 !important;
            letter-spacing: 0.03em !important;
            justify-content: flex-start !important;
            text-align: left !important;
            height: auto !important;
            min-height: 34px !important;
            max-width: 100% !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
        }

        /* 2-Tab Pill Switchers (e.g. Marksheet Hub & Tabulation Sheet): 2 side-by-side in 1 row on Mobile */
        html body .page-content div.flex.flex-row:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> button:nth-of-type(2):last-of-type):not(:has(input[type="file"])):not(:has(table)) {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 0.375rem !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        html body .page-content div.flex.flex-row:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2):has(> button:nth-of-type(2):last-of-type):not(:has(input[type="file"])):not(:has(table)) > button {
            min-width: 0 !important;
            width: 100% !important;
            padding: 0.5rem 0.55rem !important;
            font-size: 0.65rem !important;
        }

        html body .page-content [role="tab"] svg,
        html body .page-content div.flex > a[class*="border-b-2"] svg,
        html body .page-content div.flex > button[class*="border-b-2"] svg,
        html body .page-content div.flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > button svg,
        html body .page-content div.inline-flex:is(.rounded-2xl, .rounded-3xl):is(.p-1, .p-1\.5, .p-2) > button svg,
        html body .page-content div.mb-6.flex:has(> button:nth-of-type(2)):not(:has(h1)):not(:has(input)):not(:has(table)) > button svg {
            width: 14px !important;
            height: 14px !important;
            flex-shrink: 0 !important;
        }

        /* Compact Action Button Text Font Size on Mobile */
        html body .page-content .btn,
        html body .page-content button.uppercase:is(.rounded-xl, .rounded-2xl):not(.text-\[9px\]):not(.text-\[10px\]):not(.action-btn):not(.px-0),
        html body .page-content a.uppercase:is(.rounded-xl, .rounded-2xl):not(.text-\[9px\]):not(.text-\[10px\]):not(.action-btn):not(.px-0),
        html body .page-content button[type="submit"]:not(.action-btn):not(.px-0) {
            font-size: 0.6875rem !important;
            line-height: 1.25 !important;
            letter-spacing: 0.04em !important;
            padding-left: 0.75rem !important;
            padding-right: 0.75rem !important;
            max-width: 100% !important;
        }

        html body .page-content button.px-0,
        html body .page-content a.px-0 {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        html body .page-content .btn-sm {
            font-size: 0.65rem !important;
            letter-spacing: 0.04em !important;
            padding: 0.4rem 0.75rem !important;
            max-width: 100% !important;
        }

        html body .page-content .btn-xs {
            font-size: 0.625rem !important;
            letter-spacing: 0.03em !important;
        }

        html body .page-content .btn svg,
        html body .page-content .btn-sm svg,
        html body .page-content button.uppercase:is(.rounded-xl, .rounded-2xl):not(.action-btn) svg,
        html body .page-content a.uppercase:is(.rounded-xl, .rounded-2xl):not(.action-btn) svg,
        html body .page-content button[type="submit"]:not(.action-btn) svg {
            width: 14px !important;
            height: 14px !important;
            flex-shrink: 0 !important;
        }

        /* 8 & 9. Uniform 12px (p-3) Padding Inside Every Form, Card, Box & Table Container on Mobile */
        html body .page-content .card,
        html body .page-content form.rounded-2xl,
        html body .page-content form.rounded-3xl,
        html body .page-content div.rounded-3xl:not(.p-1):not(.p-1\.5):not(.p-2):not(.absolute):not(.fixed):not([class*="w-8"]):not([class*="w-9"]):not([class*="w-10"]):not([class*="w-11"]):not([class*="w-12"]),
        html body .page-content div.rounded-2xl:is(.p-4, .p-5, .p-6, .p-7, .p-8, .p-10, .sm\:p-6, .sm\:p-8, .md\:p-6, .md\:p-8, .lg\:p-6, .lg\:p-8):not(.absolute):not(.fixed),
        html body .page-content div.rounded-2xl:has(table[data-responsive-cards="true"]):not(.absolute):not(.fixed),
        html body .page-content section.rounded-3xl:not(.p-1):not(.p-1\.5):not(.p-2),
        html body .page-content section.rounded-2xl:is(.p-4, .p-5, .p-6, .p-7, .p-8),
        html body .page-content .table-container:has(table[data-responsive-cards="true"]) {
            padding: 12px !important;
            border-radius: 16px !important;
        }

        /* Keep modal dialog shells edge-to-edge so modal headers/footers stay flush, while padding their inner header/body/footer to 12px */
        html body .page-content .fixed div.rounded-3xl:has(> div.border-b),
        html body .page-content .fixed div.rounded-3xl:has(> form > div.border-b),
        html body .page-content .fixed div.rounded-\[2\.2rem\]:has(> div.border-b) {
            padding: 0 !important;
        }

        html body .page-content .fixed div.rounded-3xl > div:is(.px-6, .p-6, .p-5, .p-8),
        html body .page-content .fixed div.rounded-3xl > form > div:is(.px-6, .p-6, .p-5, .p-8) {
            padding: 12px !important;
        }

        /* Nested .table-container inside a card remains transparent/zero-padded so outer card provides the single p-3 frame */
        html body .page-content :is(.card, div.rounded-3xl, div.rounded-2xl, section.rounded-3xl, section.rounded-2xl) .table-container:has(table[data-responsive-cards="true"]) {
            padding: 0 !important;
            border: none !important;
            background: transparent !important;
            background-color: transparent !important;
            box-shadow: none !important;
            border-radius: 0 !important;
        }

        /* Keep sectioned non-table rounded-3xl shells (e.g. Roles Permission Matrix) flush so each inner section keeps crisp 12px (p-3) padding */
        html body .page-content div.rounded-3xl.overflow-hidden:not(.p-4):not(.p-5):not(.p-6):not(.p-8):not(.p-10):not(:has(table[data-responsive-cards="true"])):has(> div > div.border-b),
        html body .page-content div.rounded-3xl.overflow-hidden:not(.p-4):not(.p-5):not(.p-6):not(.p-8):not(.p-10):not(:has(table[data-responsive-cards="true"])):has(> div.border-b) {
            padding: 0 !important;
        }

        html body .page-content div.rounded-3xl:not(:has(table[data-responsive-cards="true"])) > div.border-b:is(.px-6, .px-5, .p-6, .p-5, .p-8),
        html body .page-content div.rounded-2xl:not(:has(table[data-responsive-cards="true"])) > div.border-b:is(.px-6, .px-5, .p-6, .p-5, .p-8),
        html body .page-content div.rounded-3xl:not(:has(table[data-responsive-cards="true"])) > div > div:is(.px-6, .px-5, .p-6, .p-5, .p-8),
        html body .page-content div.rounded-3xl:not(:has(table[data-responsive-cards="true"])) > div:is(.px-6, .px-5, .p-6, .p-5, .p-8):not(.border-b):not(.border-t),
        html body .page-content div.rounded-2xl:not(:has(table[data-responsive-cards="true"])) > div:is(.px-6, .px-5, .p-6, .p-5, .p-8):not(.border-b):not(.border-t) {
            padding: 12px !important;
        }

        /* 4. Top Banner / KPI Stat Cards: 2 Per Row, No Icons, Compact p-3 Height (Strictly exclude form/layout panels) */
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-lg"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > h3[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> .card > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 12px !important;
            margin-bottom: 12px !important;
        }

        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div,
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div,
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div,
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-lg"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div,
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div,
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > h3[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div {
            padding: 12px !important;
            border-radius: 16px !important;
            gap: 0.25rem !important;
            min-height: 0 !important;
        }

        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > div[class*="rounded-2xl"]:has(> svg),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > div > div[class*="rounded-2xl"]:has(> svg),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > div > span[class*="rounded-xl"]:has(> svg),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-lg"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > div > span[class*="rounded-lg"]:has(> svg),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > h3[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > svg.absolute {
            display: none !important;
        }

        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > span[class*="rounded-lg"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl),
        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > h3[class*="text-3xl"]):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div :is(.text-3xl, .text-2xl) {
            font-size: 1.2rem !important;
            line-height: 1.15 !important;
            margin-top: 0.25rem !important;
        }

        html body .page-content .grid:not(.grid-cols-7):not(.md\:grid-cols-12):not(.lg\:grid-cols-12):not(.xl\:grid-cols-12):has(> div > div > div[class*="rounded-2xl"] > svg):not(:has(form)):not(:has(table)):not(:has(input)):not(:has(select)):not(:has(textarea)):not(:has(label)):not(:has(.form-label)):not(:has(button)):not(:has(h1)):not(:has(.grid)) > div > .mt-4 {
            margin-top: 0.35rem !important;
        }

        /* 3. Form & Filter Fields: 1 Row = 2 Columns on Mobile (Never match page headers with h1 or nested-grid forms) */
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 12px !important;
            align-items: end !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > *,
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > *,
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > *,
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > * {
            min-width: 0 !important;
            grid-column: span 1 / span 1 !important;
        }

        /* Full-width fields on Mobile (100% valid CSS Selectors Level 4 — ZERO nested :has() or :has() inside :is()):
           col-span-full, textareas, file uploads, inline input+button groups, ALL date/calendar fields, and filter action rows */
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > .col-span-full,
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > .col-span-full,
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > .col-span-full,
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > .col-span-full,
        html body .page-content .grid.grid-cols-2:has(> div > label):not(:has(table)):not(:has(h1)) > .col-span-2 {
            grid-column: 1 / -1 !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(textarea),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(textarea),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(textarea),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(input[type="file"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(input[type="file"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(input[type="file"]),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > div:has(textarea),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > div:has(input[type="file"]) {
            grid-column: 1 / -1 !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(> button[type="submit"]):not(:has(> label)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(> button[type="submit"]):not(:has(> label)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.border-t:not(:has(> label)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div.border-t:not(:has(> label)) {
            grid-column: 1 / -1 !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(> div.flex:not([x-show]) > input:not([type="hidden"])):has(> div.flex:not([x-show]) > button),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(> div.flex:not([x-show]) > input:not([type="hidden"])):has(> div.flex:not([x-show]) > button),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(> div.flex:not([x-show]) > input:not([type="hidden"])):has(> div.flex:not([x-show]) > button),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:has(> div > input:not([type="hidden"])):has(> button),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(> div.flex:not([x-show]) > button:nth-of-type(2)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(> div.flex:not([x-show]) > button:nth-of-type(2)),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(> div.flex:not([x-show]) > button:nth-of-type(2)) {
            grid-column: 1 / -1 !important;
        }

        /* Ensure ALL Date / Calendar Picker fields across EVERY page span full width on Mobile so date values never crush or overlap */
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(input[type="date"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(input[type="date"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(input[type="datetime-local"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(input[type="datetime-local"]),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(.grid-cols-7),
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(table)):not(:has(h1)) > div:has(.grid-cols-7),
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div:has(.grid-cols-7),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div[x-data*="datePicker"],
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div[x-data*="DatePicker"],
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div:has(> input[name*="date"]),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > div:has(input[type="date"]),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > div:has(.grid-cols-7),
        html body .page-content div.flex.flex-col:has(> div > label):not(:has(table)):not(:has(> form)):not(:has(h1)):not(:has(> .grid)):not(:has(> div > a + button)) > div[x-data*="datePicker"] {
            grid-column: 1 / -1 !important;
            width: 100% !important;
        }

        /* 4 & 5. Prevent filter action cells with 2+ buttons inside 2-col grids from overflowing right: show compact icon-only Reset button on Mobile */
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + button),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + a) {
            min-width: 0 !important;
            max-width: 100% !important;
            gap: 0.375rem !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + button) > button[title*="Reset"]:has(> svg),
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + a) > a[title*="Reset"]:has(> svg) {
            width: 40px !important;
            min-width: 40px !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
            flex-shrink: 0 !important;
            justify-content: center !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + button) > button[title*="Reset"]:has(> svg) > span,
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(table)):not(:has(h1)) > div.flex:not(:has(> label)):has(> button + a) > a[title*="Reset"]:has(> svg) > span {
            display: none !important;
        }

        /* Ensure inline input + action button groups (e.g., RFID Card Number + Scan Card, Categories Search) never overflow */
        html body .page-content div.flex:not([x-show]):has(> input:not([type="hidden"])):has(> button),
        html body .page-content form.flex:has(> input:not([type="hidden"])):has(> button) {
            width: 100% !important;
            min-width: 0 !important;
        }

        html body .page-content div.flex:not([x-show]):has(> input:not([type="hidden"])):has(> button) > input:not([type="hidden"]),
        html body .page-content form.flex:has(> input:not([type="hidden"])):has(> button) > input:not([type="hidden"]) {
            flex: 1 1 0% !important;
            min-width: 0 !important;
            width: auto !important;
        }

        /* 7. Dynamic Readable Date & Calendar Fields across EVERY page on Mobile (Never crush/truncate date text) */
        html body .page-content input[type="date"],
        html body .page-content input[type="datetime-local"] {
            width: 100% !important;
            min-width: 0 !important;
            font-size: 0.72rem !important;
            padding-left: 0.5rem !important;
            padding-right: 0.4rem !important;
        }

        html body .page-content [x-data*="datePicker"] > button[type="button"],
        html body .page-content [x-data*="DatePicker"] > button[type="button"],
        html body .page-content button[type="button"]:has(> span[x-text*="formatDisplay"]),
        html body .page-content div:has(> input[name*="date"]) > button[type="button"],
        html body .page-content div:has(> div > input[name*="date"]) > div > button[type="button"] {
            font-size: 0.72rem !important;
            padding-left: 0.55rem !important;
            padding-right: 0.55rem !important;
            gap: 0.25rem !important;
            min-width: 0 !important;
        }

        html body .page-content [x-data*="datePicker"] > button[type="button"] > span,
        html body .page-content [x-data*="DatePicker"] > button[type="button"] > span,
        html body .page-content button[type="button"]:has(> span[x-text*="formatDisplay"]) > span,
        html body .page-content div:has(> input[name*="date"]) > button[type="button"] > span {
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }

        html body .page-content [x-data*="datePicker"] > button[type="button"] > svg,
        html body .page-content [x-data*="DatePicker"] > button[type="button"] > svg,
        html body .page-content button[type="button"]:has(> span[x-text*="formatDisplay"]) > svg,
        html body .page-content div:has(> input[name*="date"]) > button[type="button"] > svg {
            width: 14px !important;
            height: 14px !important;
            flex-shrink: 0 !important;
        }

        /* Clamp ONLY absolute calendar popovers so they never clip off-screen on 360px phones (never match page tab wrappers!) */
        html body .page-content div.absolute[x-show]:has(.grid-cols-7) {
            width: min(276px, calc(100vw - 24px)) !important;
            max-width: calc(100vw - 24px) !important;
            padding: 12px !important;
            left: 0 !important;
            right: auto !important;
        }

        /* Compact readable inputs & custom dropdown triggers inside 2-column mobile grids */
        html body .page-content .form-input,
        html body .page-content .form-select {
            font-size: 0.78rem !important;
            padding-left: 0.65rem !important;
            padding-right: 0.65rem !important;
        }

        html body .page-content .grid:has(> div > label):not(:has(table)):not(:has(h1)) > div > button[type="button"]:not(.uppercase),
        html body .page-content .grid:has(> div > .form-label):not(:has(table)):not(:has(h1)) > div > button[type="button"]:not(.uppercase),
        html body .page-content .grid:has(> div > div.flex > label):not(:has(table)):not(:has(h1)):not(:has(.grid)) > div > button[type="button"]:not(.uppercase) {
            font-size: 0.74rem !important;
            padding-left: 0.6rem !important;
            padding-right: 0.6rem !important;
        }

        /* Prevent right-column dropdown popovers from clipping off screen on mobile */
        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(h1)) > div:nth-child(even) div.absolute[x-show],
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(h1)) > div:nth-child(even) div.absolute[x-show],
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(h1)):not(:has(.grid)) > div:nth-child(even) div.absolute[x-show] {
            right: 0 !important;
            left: auto !important;
            max-width: calc(100vw - 24px) !important;
        }

        html body .page-content .grid:not(.grid-cols-7):has(> div > label):not(:has(h1)) > div:nth-child(odd) div.absolute[x-show],
        html body .page-content .grid:not(.grid-cols-7):has(> div > .form-label):not(:has(h1)) > div:nth-child(odd) div.absolute[x-show],
        html body .page-content .grid:not(.grid-cols-7):has(> div > div.flex > label):not(:has(h1)):not(:has(.grid)) > div:nth-child(odd) div.absolute[x-show] {
            left: 0 !important;
            right: auto !important;
            max-width: calc(100vw - 24px) !important;
        }

        /* 5 & 9. Mobile Box-Type Table: 1 Compact Box Card Per Row (p-3 / gap-3 = 12px) */
        html body .page-content table[data-responsive-cards="true"] > tbody {
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 12px !important;
            row-gap: 12px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr {
            padding: 10px 12px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr[data-empty-row="true"] {
            padding: 12px !important;
        }

        html body .page-content table[data-responsive-cards="true"] > tbody > tr:not([data-empty-row="true"]) > td {
            padding: 3px 0 !important;
        }

        .user-dropdown-menu {
            max-width: calc(100vw - 1.5rem);
        }

        #page-skeleton-loader {
            padding: 12px !important;
        }
    }

    @media screen and (max-width: 639.98px) {
        .filters-bar {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            align-items: end !important;
            gap: 12px !important;
        }

        .search-box,
        .filter-group {
            min-width: 0 !important;
            width: 100% !important;
        }
    }
</style>
