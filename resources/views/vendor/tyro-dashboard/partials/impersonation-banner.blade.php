@if(session('impersonator_id'))
    @php
        $userModel = config('tyro-dashboard.user_model') ?: 'App\\Models\\User';
        $impersonator = $userModel::find(session('impersonator_id'));
        $currentUser = auth()->user();
        $impersonatedRole = ($currentUser && method_exists($currentUser, 'roles'))
            ? ($currentUser->roles()->orderByDesc('hierarchy_level')->first()?->name ?? 'User')
            : 'User';
    @endphp
    <div id="impersonation-banner" class="bg-amber-50 dark:bg-amber-950/70 border-b border-amber-300/80 dark:border-amber-500/40 px-4 sm:px-6 py-2.5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                    </svg>
                </span>
                <div class="text-xs sm:text-sm text-amber-950 dark:text-amber-100 leading-snug min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-500/20 text-amber-900 dark:text-amber-200 text-[10px] font-black uppercase tracking-wider mr-1.5">Impersonation Mode</span>
                    <span>Impersonating <strong class="font-extrabold">{{ $currentUser?->name ?? 'User' }}</strong> ({{ $impersonatedRole }})</span>
                    @if($impersonator)
                        <span class="hidden sm:inline text-amber-800/80 dark:text-amber-200/80"> &bull; Original session: {{ $impersonator->name }}</span>
                    @endif
                </div>
            </div>

            <form action="{{ route('tyro-dashboard.leave-impersonation') }}" method="POST" class="m-0 shrink-0">
                @csrf
                <button type="submit"
                        title="Leave Impersonation"
                        class="h-9 px-4 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-black uppercase tracking-widest inline-flex items-center gap-2 shadow-sm hover:shadow hover:-translate-y-0.5 transition-all cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    <span>Return to Super Admin</span>
                </button>
            </form>
        </div>
    </div>
@endif
