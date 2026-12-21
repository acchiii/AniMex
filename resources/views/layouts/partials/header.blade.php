<header class="bg-white/80 dark:bg-[#0a0a0f]/80 backdrop-blur-lg border-b border-gray-200 dark:border-gray-800/60 sticky top-0 z-50 transition-colors duration-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 gap-4">
            {{-- Left: Logo --}}
            <a href="/" class="text-xl font-bold bg-gradient-to-r from-purple-500 to-violet-400 bg-clip-text text-transparent shrink-0">AnimeHell</a>

            {{-- Center: Desktop Nav --}}
            <nav class="hidden lg:flex items-center gap-6 flex-1 justify-center">
                <a href="{{ route('home') }}" class="text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition {{ request()->routeIs('home') ? 'text-purple-600 dark:text-purple-400' : '' }}">Home</a>
                <a href="{{ route('anime.index') }}" class="text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition {{ request()->routeIs('anime.index') ? 'text-purple-600 dark:text-purple-400' : '' }}">Browse</a>
                <a href="{{ route('anime.popular') }}" class="text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition {{ request()->routeIs('anime.popular') ? 'text-purple-600 dark:text-purple-400' : '' }}">Popular</a>
                <a href="{{ route('anime.schedule') }}" class="text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition {{ request()->routeIs('anime.schedule') ? 'text-purple-600 dark:text-purple-400' : '' }}">Schedule</a>
                @auth
                    <a href="{{ route('favorites.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition {{ request()->routeIs('favorites.*') ? 'text-purple-600 dark:text-purple-400' : '' }}">
                        {{-- <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg> --}}
                        Favorites
                    </a>
                @endauth
            </nav>

            {{-- Right: Search + Auth + Theme + Hamburger --}}
            <div class="flex items-center gap-3 shrink-0">
                <form method="GET" action="{{ route('anime.index') }}" class="relative">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    <input type="search" name="search" placeholder="Search..." value="{{ request('search') }}" class="w-36 sm:w-48 lg:w-56 bg-gray-100 dark:bg-white/5 border border-gray-200 dark:border-gray-700/50 rounded-full pl-9 pr-4 py-1.5 text-sm text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:border-purple-800 transition">
                </form>

                @auth
                    <div class="relative">
                        <button type="button" class="flex items-center gap-2" onclick="document.getElementById('user-dropdown').classList.toggle('hidden')">
                            <img src="{{ auth()->user()->getAvatarUrlAttribute() }}" alt="{{ auth()->user()->name }} avatar" class="w-8 h-8 rounded-full border border-gray-200 dark:border-gray-800 object-cover">
                        </button>

                        <div id="user-dropdown" class="hidden absolute right-0 mt-3 w-56 bg-white/90 dark:bg-[#0a0a0f]/90 backdrop-blur-lg border border-gray-200 dark:border-gray-800/60 rounded-2xl shadow-lg overflow-hidden z-50">
                            <div class="px-4 py-3 border-b border-gray-200/60 dark:border-gray-800/60">
                                <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ auth()->user()->name }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ auth()->user()->email }}</p>
                                @if(!auth()->user()->hasVerifiedEmail())
                                    <p class="hidden mt-1 text-[11px] text-amber-600 dark:text-amber-400 font-medium">Email not verified</p>
                                @endif
                            </div>

                            @if(auth()->user()->isAdmin())
                                <a href="{{ route('admin.dashboard') }}" class="block px-4 py-3 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/5">
                                    Admin
                                </a>
                            @endif
                            <a href="{{ route('profile.show') }}" class="block px-4 py-3 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/5">
                                Profile
                            </a>

                            @if(!auth()->user()->hasVerifiedEmail())
                                <form method="POST" action="{{ route('verification.resend') }}" class="block">
                                    @csrf
                                    <button type="submit" class="hidden w-full text-left px-4 py-3 text-sm text-amber-700 dark:text-amber-400 hover:bg-gray-100 dark:hover:bg-white/5">
                                        Verify email
                                    </button>
                                </form>
                            @endif

                            <div class="border-t border-gray-200/60 dark:border-gray-800/60">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left px-4 py-3 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-white/5">
                                        Logout
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @else
                    <button onclick="openAuthModal('login')" class="hidden lg:block text-sm font-medium text-gray-600 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition">Log in</button>
                    <button onclick="openAuthModal('register')" class="hidden lg:block bg-purple-600 hover:bg-purple-700 px-3 py-1.5 rounded-full text-sm font-medium text-white transition shadow-sm shadow-purple-600/20">Sign up</button>
                @endauth

                <button type="button" aria-label="Toggle color theme" onclick="toggleTheme()" class="p-2 rounded-lg text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-white/5 transition">
                    <svg aria-hidden="true" class="w-[18px] h-[18px] hidden dark:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><path d="M12 1v2m0 18v2M4.22 4.22l1.42 1.42m12.72 12.72 1.42 1.42M1 12h2m18 0h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
                    <svg aria-hidden="true" class="w-[18px] h-[18px] block dark:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
                <button type="button" aria-label="Toggle navigation menu" aria-controls="mobile-menu" aria-expanded="false" onclick="toggleMobileMenu()" class="lg:hidden p-2 rounded-lg text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-white/5 transition" id="mobile-menu-btn">
                    <svg aria-hidden="true" class="w-[18px] h-[18px]" id="menu-icon-open" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <svg aria-hidden="true" class="w-[18px] h-[18px] hidden" id="menu-icon-close" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile Nav Overlay --}}
    <div id="mobile-menu" class="hidden fixed inset-0 top-16 lg:hidden z-50">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="toggleMobileMenu()"></div>
        <nav class="relative bg-white dark:bg-[#0a0a0f] border-t border-gray-200 dark:border-gray-800/60 px-4 py-5 space-y-1 max-h-[calc(100vh-4rem)] overflow-y-auto">
            <a href="{{ route('home') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 {{ request()->routeIs('home') ? 'bg-gray-100 dark:bg-white/5 text-purple-600 dark:text-purple-400' : '' }}">Home</a>
            <a href="{{ route('anime.index') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 {{ request()->routeIs('anime.index') ? 'bg-gray-100 dark:bg-white/5 text-purple-600 dark:text-purple-400' : '' }}">Browse</a>
            <a href="{{ route('anime.popular') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 {{ request()->routeIs('anime.popular') ? 'bg-gray-100 dark:bg-white/5 text-purple-600 dark:text-purple-400' : '' }}">Popular</a>
            <a href="{{ route('anime.schedule') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 {{ request()->routeIs('anime.schedule') ? 'bg-gray-100 dark:bg-white/5 text-purple-600 dark:text-purple-400' : '' }}">Schedule</a>
            @auth
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5">Admin</a>
                @endif
                <a href="{{ route('favorites.index') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 {{ request()->routeIs('favorites.*') ? 'bg-gray-100 dark:bg-white/5 text-purple-600 dark:text-purple-400' : '' }}">Favorites</a>
                <a href="{{ route('profile.show') }}" onclick="toggleMobileMenu()" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5">Profile</a>
            @else
                <div class="pt-4 border-t border-gray-200 dark:border-gray-800/60 space-y-2">
                    <button onclick="openAuthModal('login'); toggleMobileMenu();" class="block w-full px-3 py-2.5 rounded-lg text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5">Log in</button>
                    <button onclick="openAuthModal('register'); toggleMobileMenu();" class="block w-full text-center px-3 py-2.5 rounded-lg text-sm font-medium bg-purple-600 text-white hover:bg-purple-700">Sign up</button>
                </div>
            @endauth
        </nav>
    </div>
</header>

@push('scripts')
<script>
function toggleTheme() {
    const html = document.documentElement;
    if (html.classList.contains('dark')) {
        html.classList.remove('dark');
        localStorage.setItem('theme', 'light');
    } else {
        html.classList.add('dark');
        localStorage.setItem('theme', 'dark');
    }
}

function toggleMobileMenu() {
    const menu = document.getElementById('mobile-menu');
    const iconOpen = document.getElementById('menu-icon-open');
    const iconClose = document.getElementById('menu-icon-close');
    const isOpen = !menu.classList.contains('hidden');
    menu.classList.toggle('hidden');
    iconOpen.classList.toggle('hidden');
    iconClose.classList.toggle('hidden');
    document.getElementById('mobile-menu-btn').setAttribute('aria-expanded', String(!isOpen));
    document.body.style.overflow = isOpen ? '' : 'hidden';
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const menu = document.getElementById('mobile-menu');
        if (!menu.classList.contains('hidden')) toggleMobileMenu();
    }
});
</script>
@endpush
