@php
    $user = $currentUser ?? auth()->user();
    $isKepalaToko = $user?->isKepalaToko() ?? false;
    $currentPath = '/' . ltrim(request()->path(), '/');

    $mainLinks = [
        ['to' => '/dashboard', 'label' => 'Dashboard', 'icon' => 'LayoutDashboard'],
        ['to' => '/services', 'label' => 'Tiket Servis', 'icon' => 'FileText'],
    ];

    $managementLinks = [
        ['to' => '/users', 'label' => 'Pengguna', 'icon' => 'UserCog'],
        ['to' => '/reports', 'label' => 'Laporan', 'icon' => 'BarChart3'],
        ['to' => '/settings', 'label' => 'Pengaturan', 'icon' => 'Settings'],
    ];

    $mobileLinks = $isKepalaToko
        ? array_merge($mainLinks, $managementLinks)
        : $mainLinks;

    $isLinkActive = static fn (string $to): bool => $currentPath === $to
        || ($to !== '/dashboard' && str_starts_with($currentPath, $to));

    $isManagementActive = $isKepalaToko
        && collect($managementLinks)->contains(fn (array $item) => str_starts_with($currentPath, $item['to']));

    $mobileActiveIndex = -1;
    foreach ($mobileLinks as $idx => $item) {
        if ($isLinkActive($item['to'])) {
            $mobileActiveIndex = $idx;
            break;
        }
    }

    $mobileCount = count($mobileLinks);
    $mobileEdge = match (true) {
        $mobileActiveIndex === 0 => 'start',
        $mobileActiveIndex > 0 && $mobileActiveIndex === $mobileCount - 1 => 'end',
        default => null,
    };

    $businessName = $business['name'] ?? config('business.name', 'E-Service TPWF');
    $businessAddress = $business['address'] ?? config('business.address', '');
    $businessPhone = $business['phone'] ?? config('business.phone', '');
    $businessEmail = $business['email'] ?? config('business.email', '');
    $roleText = $user?->role?->label() ?? '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') — {{ $businessName }}@elseif(isset($title) && $title){{ $title }} — {{ $businessName }}@else{{ $businessName }}@endif</title>
    @include('partials.view-transition-guard')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div
        class="app-shell"
        @if (auth()->check())
            x-data="sessionWatcher({ statusUrl: @js(route('session.status')), loginUrl: @js(route('login')) })"
        @endif
    >
        <aside class="sidebar">
            <div class="brand" title="{{ $businessName }}">
                <img alt="Logo {{ $businessName }}" class="brand-mark" src="{{ asset('images/brand-mark.svg') }}">
            </div>
            <nav aria-label="Navigasi utama" class="sidebar-menu" x-data="sidebarBubble()" x-ref="nav">
                <span aria-hidden="true" class="sidebar-active-bubble" x-ref="bubble" x-show="visible" x-cloak :style="bubbleStyle">
                    <span class="sidebar-active-bubble__jelly" x-ref="jelly"></span>
                </span>

                @foreach ($mainLinks as $item)
                    @php
                        $isActive = $isLinkActive($item['to']);
                    @endphp
                    <a
                        href="{{ url($item['to']) }}"
                        class="{{ $isActive ? 'nav-link sidebar-menu-item active' : 'nav-link sidebar-menu-item' }}"
                        data-sidebar-key="{{ $item['to'] }}"
                        @if ($isActive) data-active-sidebar="true" aria-current="page" @endif
                        @click="rememberForNav($event)"
                    >
                        <x-icon :name="$item['icon']" :filled="$isActive" :size="18" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach

                @if ($isKepalaToko)
                    <details class="sidebar-dropdown" @if ($isManagementActive) open @endif x-on:toggle="update()">
                        <summary
                            class="{{ $isManagementActive ? 'nav-link sidebar-menu-item active' : 'nav-link sidebar-menu-item' }}"
                            data-sidebar-key="management"
                            @if ($isManagementActive) data-active-sidebar="true" @endif
                        >
                            <x-icon name="UserCog" :filled="$isManagementActive" :size="18" />
                            <span>Manajemen</span>
                            <x-icon name="ChevronDown" class="sidebar-dropdown-icon" :size="15" />
                        </summary>
                        <div class="sidebar-submenu">
                            @foreach ($managementLinks as $item)
                                @php
                                    $isSubActive = str_starts_with($currentPath, $item['to']);
                                @endphp
                                <a
                                    href="{{ url($item['to']) }}"
                                    class="{{ $isSubActive ? 'sidebar-submenu-link active' : 'sidebar-submenu-link' }}"
                                    @if ($isSubActive) aria-current="page" @endif
                                    @click="rememberForNav($event)"
                                >
                                    <x-icon :name="$item['icon']" :filled="$isSubActive" :size="15" />
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </details>
                @endif
            </nav>
        </aside>

        <div class="main-shell">
            <header class="topbar">
                <div class="topbar-brand">
                    <img alt="Logo {{ $businessName }}" class="topbar-brand-mark" src="{{ asset('images/brand-mark.svg') }}">
                    <div class="topbar-business-details">
                        <h1 class="topbar-business-name">{{ $businessName }}</h1>
                        <p class="topbar-business-address" title="{{ $businessAddress }}">{{ $businessAddress }}</p>
                        <p class="topbar-business-contact">
                            <span>{{ $businessPhone }}</span>
                            <span aria-hidden="true">&bull;</span>
                            <span>{{ $businessEmail }}</span>
                        </p>
                    </div>
                </div>

                @if ($user)
                    <div
                        class="profile-menu"
                        x-data="profileMenu()"
                        @click.outside="closeFallback()"
                        @keydown.escape.window="closeFallback()"
                    >
                        <button
                            x-ref="trigger"
                            aria-controls="profile-menu-popover"
                            :aria-expanded="open.toString()"
                            aria-haspopup="menu"
                            aria-label="Buka menu profil"
                            class="profile-menu-trigger"
                            :class="{ active: open }"
                            @click="toggle()"
                            type="button"
                        >
                            <x-icon name="CircleUserRound" :size="23" />
                            <span class="profile-menu-identity">
                                <strong>{{ $user->name }}</strong>
                                <small>{{ $roleText }}</small>
                            </span>
                            <x-icon name="ChevronDown" class="profile-menu-chevron" :size="14" />
                        </button>

                        <div
                            x-ref="popover"
                            id="profile-menu-popover"
                            class="profile-menu-popover"
                            :class="{ 'is-native-popover': supportsPopover }"
                            x-show="supportsPopover || open"
                            x-cloak
                            role="menu"
                        >
                            <div aria-hidden="true" class="profile-menu-head" data-morph-static="">
                                <x-icon name="CircleUserRound" class="profile-menu-head-avatar" :size="23" />
                                <span class="profile-menu-identity">
                                    <strong>{{ $user->name }}</strong>
                                    <small>{{ $roleText }}</small>
                                </span>
                                <x-icon name="ChevronDown" class="profile-menu-chevron is-open" :size="14" />
                            </div>
                            <div class="profile-menu-list" role="none">
                                <a
                                    class="profile-menu-item"
                                    href="{{ url('/profile') }}"
                                    @click="close()"
                                    role="menuitem"
                                >
                                    <x-icon name="CircleUserRound" :size="16" />
                                    Profil Saya
                                </a>
                                <form action="{{ url('/logout') }}" method="POST" role="none">
                                    @csrf
                                    <button
                                        class="profile-menu-item danger"
                                        type="submit"
                                        role="menuitem"
                                    >
                                        <x-icon name="LogOut" :size="16" />
                                        Keluar
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
            </header>

            <main class="content page-view-surface">
                @isset($slot)
                    {{ $slot }}
                @else
                    @yield('content')
                @endisset
            </main>

            <footer class="app-footer">
                TPWF - Sistem Informasi E-Service
            </footer>
        </div>

        <nav
            aria-label="Navigasi utama mobile"
            class="mobile-bottom-nav"
            x-data="mobileBottomNav({ activeIndex: @js($mobileActiveIndex), count: @js($mobileCount) })"
            @if ($mobileEdge) data-edge="{{ $mobileEdge }}" @endif
            style="--mobile-menu-count: {{ $mobileCount }}; --nav-i: {{ max(0, $mobileActiveIndex) }};"
        >
            <span
                aria-hidden="true"
                class="mobile-bottom-nav__indicator"
                x-ref="indicator"
                @if ($mobileActiveIndex < 0) style="opacity: 0;" @endif
            >
                <span class="mobile-bottom-nav__jelly" x-ref="jelly"></span>
            </span>

            @foreach ($mobileLinks as $idx => $item)
                @php
                    $isActive = $isLinkActive($item['to']);
                @endphp
                <a
                    href="{{ url($item['to']) }}"
                    class="{{ $isActive ? 'mobile-bottom-link active' : 'mobile-bottom-link' }}"
                    @if ($isActive) aria-current="page" @endif
                    @click="onSelect({{ $idx }})"
                >
                    <span class="mobile-bottom-link__icon">
                        <x-icon :name="$item['icon']" :filled="$isActive" :size="21" />
                    </span>
                    <span class="mobile-bottom-link__label">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>
    </div>

    <x-confirm-dialog />
</body>
</html>
