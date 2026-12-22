<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>503 Scheduled Maintenance — MACS School &amp; College</title>
    <script>
        (function () {
            try {
                var saved = window.localStorage.getItem('tyro-dashboard-theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (saved === 'dark' || (!saved && prefersDark)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {
                if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>
    <style>
        :root {
            --bg: #f1f5f9;
            --bg-glow-1: rgba(0, 142, 214, 0.14);
            --bg-glow-2: rgba(0, 154, 73, 0.12);
            --card-bg: rgba(255, 255, 255, 0.88);
            --card-border: rgba(15, 30, 44, 0.08);
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #64748b;
            --pill-bg: rgba(0, 142, 214, 0.10);
            --pill-border: rgba(0, 142, 214, 0.25);
            --pill-text: #0072ad;
            --panel-bg: rgba(241, 245, 249, 0.85);
            --panel-border: rgba(15, 30, 44, 0.07);
            --progress-track: rgba(15, 30, 44, 0.09);
            --btn-sec-bg: #e2e8f0;
            --btn-sec-text: #1e293b;
            --shadow: 0 24px 60px -18px rgba(15, 30, 44, 0.18);
        }

        html.dark {
            --bg: #070e14;
            --bg-glow-1: rgba(0, 142, 214, 0.22);
            --bg-glow-2: rgba(0, 154, 73, 0.18);
            --card-bg: rgba(15, 30, 44, 0.84);
            --card-border: rgba(255, 255, 255, 0.10);
            --text-primary: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-muted: #94a3b8;
            --pill-bg: rgba(0, 142, 214, 0.18);
            --pill-border: rgba(56, 189, 248, 0.30);
            --pill-text: #7dd3fc;
            --panel-bg: rgba(7, 14, 20, 0.62);
            --panel-border: rgba(255, 255, 255, 0.07);
            --progress-track: rgba(255, 255, 255, 0.10);
            --btn-sec-bg: rgba(255, 255, 255, 0.08);
            --btn-sec-text: #e2e8f0;
            --shadow: 0 28px 70px -20px rgba(0, 0, 0, 0.65);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background-color: var(--bg);
            background-image:
                radial-gradient(circle at 18% 18%, var(--bg-glow-1) 0%, transparent 48%),
                radial-gradient(circle at 82% 84%, var(--bg-glow-2) 0%, transparent 48%);
            color: var(--text-primary);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .card {
            width: 100%;
            max-width: 540px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 28px;
            padding: 40px 36px 32px;
            text-align: center;
            box-shadow: var(--shadow);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .emblem {
            width: 72px;
            height: 72px;
            margin: 0 auto 22px;
            border-radius: 22px;
            background: linear-gradient(135deg, #008ED6 0%, #009A49 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 14px 30px -10px rgba(0, 142, 214, 0.55);
        }

        .pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: var(--pill-bg);
            border: 1px solid var(--pill-border);
            color: var(--pill-text);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            margin-bottom: 18px;
        }

        .dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: #009A49;
            box-shadow: 0 0 0 0 rgba(0, 154, 73, 0.65);
            animation: pulseDot 1.8s infinite;
        }

        @keyframes pulseDot {
            0% { box-shadow: 0 0 0 0 rgba(0, 154, 73, 0.65); }
            70% { box-shadow: 0 0 0 9px rgba(0, 154, 73, 0); }
            100% { box-shadow: 0 0 0 0 rgba(0, 154, 73, 0); }
        }

        h1 {
            font-size: 28px;
            font-weight: 900;
            letter-spacing: -0.025em;
            line-height: 1.2;
            color: var(--text-primary);
        }

        .subtitle {
            margin-top: 12px;
            font-size: 14.5px;
            line-height: 1.65;
            font-weight: 500;
            color: var(--text-secondary);
        }

        .status-box {
            margin-top: 26px;
            padding: 16px 18px;
            border-radius: 18px;
            background: var(--panel-bg);
            border: 1px solid var(--panel-border);
            text-align: left;
        }

        .status-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-secondary);
            margin-bottom: 10px;
        }

        .countdown {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 800;
            color: #008ED6;
        }

        .progress-track {
            width: 100%;
            height: 6px;
            border-radius: 999px;
            background: var(--progress-track);
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            width: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #008ED6 0%, #009A49 100%);
            transform-origin: left center;
            transition: transform 0.9s linear;
        }

        .actions {
            margin-top: 26px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .btn {
            height: 44px;
            padding: 0 24px;
            border-radius: 14px;
            border: none;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: transform 0.15s ease, box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(90deg, #008ED6 0%, #009A49 100%);
            color: #ffffff;
            box-shadow: 0 12px 24px -10px rgba(0, 142, 214, 0.55);
        }

        .btn-secondary {
            background: var(--btn-sec-bg);
            color: var(--btn-sec-text);
        }

        .footer {
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid var(--panel-border);
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-muted);
            letter-spacing: 0.02em;
        }

        .code-tag {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 800;
            color: var(--text-secondary);
        }

        @media (max-width: 480px) {
            .card {
                padding: 32px 22px 26px;
                border-radius: 24px;
            }
            h1 {
                font-size: 24px;
            }
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="card" role="main" aria-labelledby="maintenance-title">
        <div class="emblem" aria-hidden="true">
            <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3L2 8l10 5 10-5-10-5z"/>
                <path d="M6 10.5V16c0 1.66 2.69 3 6 3s6-1.34 6-3v-5.5"/>
                <path d="M22 8v6"/>
            </svg>
        </div>

        <div class="pill">
            <span class="dot" aria-hidden="true"></span>
            <span>Scheduled Maintenance</span>
        </div>

        <h1 id="maintenance-title">We&rsquo;ll Be Back Shortly</h1>

        <p class="subtitle">
            MACS School &amp; College ERP is currently undergoing a brief scheduled upgrade to improve performance and reliability. Your records remain completely safe, and normal service will resume shortly.
        </p>

        <section class="status-box" aria-live="polite">
            <div class="status-row">
                <span id="status-label">Automatic retry enabled</span>
                <span class="countdown" id="countdown-text">30s</span>
            </div>
            <div class="progress-track">
                <div class="progress-bar" id="progress-bar"></div>
            </div>
        </section>

        <div class="actions">
            <button type="button" class="btn btn-primary" onclick="window.location.reload()">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
                    <polyline points="21 3 21 9 15 9"/>
                </svg>
                Refresh Page
            </button>
            <button type="button" class="btn btn-secondary" id="toggle-timer-btn">Pause Auto-Retry</button>
        </div>

        <footer class="footer">
            <span class="code-tag">HTTP 503</span> &middot; MACS School &amp; College Management System
        </footer>
    </main>

    <script>
        (function () {
            var total = 30;
            var remaining = total;
            var paused = false;
            var countdownEl = document.getElementById('countdown-text');
            var statusEl = document.getElementById('status-label');
            var barEl = document.getElementById('progress-bar');
            var toggleBtn = document.getElementById('toggle-timer-btn');

            function render() {
                if (paused) {
                    statusEl.textContent = 'Auto-retry paused';
                    countdownEl.textContent = 'Paused';
                    toggleBtn.textContent = 'Resume Auto-Retry';
                    return;
                }
                statusEl.textContent = 'Checking again automatically';
                countdownEl.textContent = remaining + 's';
                barEl.style.transform = 'scaleX(' + Math.max(0, remaining / total) + ')';
                toggleBtn.textContent = 'Pause Auto-Retry';
            }

            toggleBtn.addEventListener('click', function () {
                paused = !paused;
                render();
            });

            render();
            window.setInterval(function () {
                if (paused) return;
                remaining -= 1;
                if (remaining <= 0) {
                    window.location.reload();
                    return;
                }
                render();
            }, 1000);
        })();
    </script>
</body>
</html>
