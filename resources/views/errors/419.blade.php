<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>419 Page Expired - {{ config('app.name', 'MACS School & College') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800;900&family=Onest:wght@600;700;800;900&display=swap" rel="stylesheet">
    <script>
        (function () {
            const theme = localStorage.getItem('tyro-dashboard-theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            if (theme === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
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
                        sans: ['Figtree', 'sans-serif'],
                    },
                },
            },
        };
    </script>
</head>
<body class="font-sans bg-slate-50 dark:bg-themeDark text-gray-900 dark:text-gray-100 min-h-screen flex items-center justify-center p-6">
    <div class="w-full max-w-lg bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.08] rounded-3xl shadow-xl p-8 md:p-10 text-center">
        <div class="mx-auto w-16 h-16 rounded-2xl bg-amber-50 dark:bg-amber-500/10 border border-amber-100 dark:border-amber-500/20 flex items-center justify-center text-amber-500 mb-6">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>

        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-blue-50 dark:bg-themeBlue/10 text-themeBlue text-[10px] font-black uppercase tracking-[0.2em] mb-3">
            Error 419 &bull; Session Expired
        </div>

        <h1 class="text-2xl md:text-3xl font-black tracking-tight text-gray-900 dark:text-white">
            Page Expired
        </h1>

        <p class="mt-3 text-sm font-medium text-gray-500 dark:text-gray-400 leading-relaxed">
            Your security session timed out before your request could be completed. Please refresh this page or return to sign in and try again.
        </p>

        @auth
            <div class="mt-5 px-4 py-2.5 rounded-2xl bg-gray-50 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] text-xs font-semibold text-gray-600 dark:text-gray-300">
                Signed in as <span class="font-black text-gray-900 dark:text-white">{{ auth()->user()->name }}</span>
                <span class="text-gray-400 mx-1">&middot;</span>
                <span class="text-themeBlue font-bold">{{ auth()->user()->email }}</span>
            </div>
        @endauth

        <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
            <button type="button" onclick="window.location.reload()" class="w-full sm:w-auto h-11 px-6 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-widest transition-all hover:-translate-y-0.5 cursor-pointer">
                Refresh Page
            </button>

            @auth
                <a href="{{ route('dashboard.dashboard') }}" class="w-full sm:w-auto h-11 px-7 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all inline-flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    Back to Dashboard
                </a>
            @else
                <a href="{{ route('login') }}" class="w-full sm:w-auto h-11 px-7 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all inline-flex items-center justify-center gap-2">
                    Go to Sign In
                </a>
            @endauth
        </div>
    </div>
</body>
</html>
