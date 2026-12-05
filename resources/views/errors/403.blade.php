<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Access Denied - {{ config('app.name', 'MACS School & College') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800;900&family=Onest:wght@600;700;800;900&display=swap" rel="stylesheet">
    <script>
        (function () {
            const theme = localStorage.getItem('tyro-dashboard-theme');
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
        <div class="mx-auto w-16 h-16 rounded-2xl bg-red-50 dark:bg-red-500/10 border border-red-100 dark:border-red-500/20 flex items-center justify-center text-red-500 mb-6">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
        </div>

        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-blue-50 dark:bg-themeBlue/10 text-themeBlue text-[10px] font-black uppercase tracking-[0.2em] mb-3">
            Error 403 &bull; Access Restricted
        </div>

        <h1 class="text-2xl md:text-3xl font-black tracking-tight text-gray-900 dark:text-white">
            Access Denied
        </h1>

        <p class="mt-3 text-sm font-medium text-gray-500 dark:text-gray-400 leading-relaxed">
            {{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'You do not have permission to access this module or perform this action. Please contact your school administrator if you believe this is an error.' }}
        </p>

        @auth
            <div class="mt-5 px-4 py-2.5 rounded-2xl bg-gray-50 dark:bg-themeDark/60 border border-gray-100 dark:border-white/[0.06] text-xs font-semibold text-gray-600 dark:text-gray-300">
                Signed in as <span class="font-black text-gray-900 dark:text-white">{{ auth()->user()->name }}</span>
                <span class="text-gray-400 mx-1">&middot;</span>
                <span class="text-themeBlue font-bold">{{ auth()->user()->email }}</span>
            </div>
        @endauth

        <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
            <button type="button" onclick="window.history.back()" class="w-full sm:w-auto h-11 px-6 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-themeDark dark:hover:bg-gray-800 text-gray-700 dark:text-gray-200 text-xs font-black uppercase tracking-widest transition-all hover:-translate-y-0.5">
                Go Back
            </button>

            @if(auth()->check() && auth()->user()->hasAccess('dashboard.view'))
                <a href="{{ route('dashboard.dashboard') }}" class="w-full sm:w-auto h-11 px-7 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all inline-flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    Back to Dashboard
                </a>
            @elseif(auth()->check())
                <form action="{{ route('tyro-login.logout') }}" method="POST" class="w-full sm:w-auto">
                    @csrf
                    <button type="submit" class="w-full sm:w-auto h-11 px-7 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all">
                        Sign Out
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" class="w-full sm:w-auto h-11 px-7 rounded-xl bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black uppercase tracking-widest shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all inline-flex items-center justify-center">
                    Sign In
                </a>
            @endif
        </div>
    </div>
</body>
</html>
