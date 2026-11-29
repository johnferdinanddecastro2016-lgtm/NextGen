<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'NextGen Pascual Resort')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="@auth authenticated-layout {{ auth()->user()->isUser() ? 'customer-layout' : '' }} @else guest-layout @endauth">
    <div class="app-shell">
        @auth
            @if(!auth()->user()->isUser())
            <div class="sidebar-overlay" id="sidebarOverlay"></div>
            <aside class="sidebar" id="sidebarMenu">
                <div class="brand-wrap">
                    <div class="brand-mark">N</div>
                    <div>
                        <div class="brand-wordmark">
                            <span class="brand-dark">Next</span><span class="brand-accent">Gen</span>
                        </div>
                        <div class="brand-subtitle">{{ auth()->user()->isUser() ? 'Customer portal' : 'Resort admin' }}</div>
                    </div>
                </div>

                <div class="nav-label">Navigate</div>
                <nav class="sidebar-nav" aria-label="Sidebar Navigation">
                    @php
                        $role = auth()->user()->role;
                        $navItems = [
                            ['label' => 'Rooms and Facilities', 'route' => 'resources.index', 'icon' => 'resource'],
                        ];
                        if ($role === 'user') {
                            $navItems[] = ['label' => 'My Booking', 'route' => 'my-booking', 'icon' => 'booking'];
                            $navItems[] = ['label' => 'My Payments', 'route' => 'my-payments', 'icon' => 'payment'];
                            $navItems[] = ['label' => 'My Profile', 'route' => 'profile.edit', 'icon' => 'user'];
                            $navItems[] = ['label' => 'Notifications', 'route' => 'customer.notifications', 'icon' => 'bell'];
                        } else {
                            array_unshift($navItems, ['label' => 'Dashboard', 'route' => $role === 'owner' ? 'owner.dashboard' : 'staff.dashboard', 'icon' => 'dashboard']);
                            $navItems[] = ['label' => 'Guests', 'route' => 'guests.index', 'icon' => 'users'];
                            $navItems[] = ['label' => 'Bookings', 'route' => 'bookings.index', 'icon' => 'booking'];
                            $navItems[] = ['label' => 'Payments', 'route' => 'payments.index', 'icon' => 'payment'];
                        }
                        if (in_array($role, ['owner', 'manager'], true)) {
                            $navItems[] = ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'report'];
                        }
                        if ($role === 'owner') {
                            $navItems[] = ['label' => 'Activity', 'route' => 'activity-log', 'icon' => 'activity'];
                            $navItems[] = ['label' => 'Notifications', 'route' => 'notifications.index', 'icon' => 'activity'];
                            $navItems[] = ['label' => 'GCash & Bank Settings', 'route' => 'settings.gcash', 'icon' => 'payment', 'active' => ['settings.gcash', 'settings.gcash.*', 'settings.bank.*']];
                            $navItems[] = ['label' => 'Resort settings', 'route' => 'settings.resort', 'icon' => 'resource', 'active' => ['settings.resort', 'settings.resort.*']];
                            $navItems[] = ['label' => 'Account settings', 'route' => 'account.edit', 'icon' => 'user', 'active' => ['account.*']];
                        }
                        if (in_array($role, ['owner', 'manager'], true)) {
                            $navItems[] = ['label' => 'Users', 'route' => 'users.index', 'icon' => 'users'];
                        }
                    @endphp

                    @foreach($navItems as $item)
                        @php
                            $activeRoutes = $item['active'] ?? [$item['route'], str_contains($item['route'], '.') ? substr($item['route'], 0, strrpos($item['route'], '.')).'.*' : $item['route']];
                            $isActive = request()->routeIs(...$activeRoutes);
                        @endphp
                        <a href="{{ route($item['route']) }}" class="nav-link {{ $isActive ? 'is-active' : '' }}" aria-current="{{ $isActive ? 'page' : 'false' }}">
                            <span class="nav-icon"><x-icon name="{{ $item['icon'] }}" /></span>
                            <span>{{ $item['label'] }}</span>
                            @if ($item['route'] === 'payments.index')
                                <span class="nav-count bg-red-600! text-white!" data-payment-unread-badge data-count-url="{{ route('payments.unread-count') }}" aria-live="polite" aria-label="{{ $unreadPayments }} new payments" @if($unreadPayments === 0) hidden @endif>{{ $unreadPayments > 99 ? '99+' : $unreadPayments }}</span>
                            @endif
                            @if (in_array($item['label'], ['Bookings', 'My Booking'], true))
                                <span class="nav-count">{{ auth()->user()->isUser() ? App\Models\Booking::forCustomer(auth()->user())->count() : App\Models\Booking::count() }}</span>
                            @endif
                            @if ($item['route'] === 'customer.notifications' && $unreadCustomerNotifications > 0)
                                <span class="nav-count">{{ $unreadCustomerNotifications }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>

                <div class="sidebar-footer">
                    <div class="sidebar-user">
                        <x-user-avatar :user="auth()->user()" class="avatar" />
                        <div class="user-meta">
                            <div class="user-name">{{ auth()->user()->name }}</div>
                            <div class="user-email">{{ auth()->user()->email }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="sidebar-signout"><x-icon name="logout" /> Sign out</button>
                    </form>
                </div>
            </aside>
            @endif
        @endauth

        <div class="main-content">
            @guest
                @if(request()->routeIs('customer.*'))
                    <header class="topbar public-topbar">
                        <a href="{{ route('login') }}" class="brand-wrap"><span class="brand-mark">N</span><span class="list-title">NextGen Pascual Resort</span></a>
                        <nav class="public-nav" aria-label="Public navigation">
                            <a href="{{ route('customer.reservation') }}" class="button button-secondary public-booking-link">Find reservation</a>
                            <a href="{{ route('register') }}" class="button button-secondary public-signup">Sign up</a>
                            <a href="{{ route('login') }}" class="button button-dark public-login">Log in</a>
                        </nav>
                    </header>
                @endif
            @endguest
            @auth
                <header class="topbar">
                    <div class="topbar-context">
                        @if(auth()->user()->isUser())
                            <a href="{{ route('resources.index') }}" class="guest-resort-brand">NextGen <span>Pascual Resort</span></a>
                            <span>Your next getaway starts here</span>
                        @else
                            <strong>@yield('title', 'NextGen Pascual Resort')</strong>
                            <span>{{ auth()->user()->role }} workspace</span>
                        @endif
                    </div>
                    <div class="topbar-actions">
                        @if(auth()->user()->isUser())
                            <a href="{{ route('customer.notifications') }}" class="customer-notification-bell" aria-label="Notifications, {{ $unreadCustomerNotifications }} unread"><x-icon name="bell" />@if($unreadCustomerNotifications > 0)<span>{{ $unreadCustomerNotifications > 99 ? '99+' : $unreadCustomerNotifications }}</span>@endif</a>
                        @endif
                        @if(!auth()->user()->isUser())
                        <button type="button" class="sidebar-toggle" aria-label="Toggle navigation" aria-controls="sidebarMenu" aria-expanded="false" id="sidebarToggle">
                            <x-icon name="menu" />
                        </button>
                        @endif
                        <div class="profile-menu-wrap" style="position: relative;">
                            <button type="button" class="profile-button" aria-expanded="false" aria-label="Open profile menu">
                                <x-user-avatar :user="auth()->user()" class="avatar" />
                                <span class="user-name">{{ auth()->user()->name }}</span>
                            </button>
                            <div class="profile-menu" aria-label="Profile menu">
                                <div class="profile-menu-header">
                                    <x-user-avatar :user="auth()->user()" class="avatar" />
                                    <div>
                                        <div style="font-size:10px;font-weight:800;color:var(--heading);">{{ auth()->user()->name }}</div>
                                        <div style="font-size:9px;color:var(--muted);">{{ auth()->user()->email }}</div>
                                    </div>
                                </div>
                                <div class="profile-menu-body">
                                    @if(auth()->user()->isOwner())
                                        <a href="{{ route('account.edit') }}" class="profile-menu-item">Account settings</a>
                                    @endif
                                    @if(auth()->user()->isUser())
                                        <a href="{{ route('profile.edit') }}" class="profile-menu-item">My Profile</a>
                                    @endif
                                    @if(!auth()->user()->isUser())
                                    <a href="{{ route('manage') }}" class="profile-menu-item">Open management workspace</a>
                                    @endif
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="profile-menu-item danger" style="width:100%;border:none;background:none;padding-left:8px;cursor:pointer;"><x-icon name="logout" /> Sign out</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </header>
                @if(auth()->user()->isUser())
                    <nav class="guest-resort-nav" aria-label="Guest navigation">
                        @foreach(['resources.index' => 'Rooms and Facilities', 'my-booking' => 'My Booking', 'my-payments' => 'My Payments', 'customer.notifications' => 'Notifications', 'profile.edit' => 'My Profile'] as $guestRoute => $guestLabel)
                            <a href="{{ route($guestRoute) }}" @class(['guest-resort-link', 'is-active' => request()->routeIs($guestRoute) || ($guestRoute === 'resources.index' && request()->routeIs('resources.show', 'home', 'customer.resource'))]) @if(request()->routeIs($guestRoute)) aria-current="page" @endif><x-icon :name="['resources.index' => 'resource', 'my-booking' => 'booking', 'my-payments' => 'payment', 'customer.notifications' => 'bell', 'profile.edit' => 'user'][$guestRoute]" />{{ $guestLabel }}</a>
                        @endforeach
                    </nav>
                @endif
            @endauth

            <main>
                @auth
                    @if (session('status'))
                        <div class="page-wrap">
                            <div class="flash-message success">{{ session('status') }}</div>
                        </div>
                    @endif
                    @if ($errors->any())
                        <div class="page-wrap">
                            <div class="flash-message error">
                                @foreach ($errors->all() as $error)
                                    <span>{{ $error }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endauth

                @yield('content')
            </main>
        </div>
    </div>

    @auth
        <script>
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const sidebarMenu = document.getElementById('sidebarMenu');
            const profileButton = document.querySelector('.profile-button');
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', () => {
                    const open = document.body.classList.toggle('sidebar-open');
                    sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            }
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', () => {
                    document.body.classList.remove('sidebar-open');
                    if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
                });
            }
            if (profileButton) {
                profileButton.addEventListener('click', () => {
                    const expanded = profileButton.getAttribute('aria-expanded') === 'true';
                    profileButton.setAttribute('aria-expanded', (!expanded).toString());
                });
            }
            if (sidebarMenu) {
                sidebarMenu.querySelectorAll('a').forEach(link => {
                    link.addEventListener('click', () => document.body.classList.remove('sidebar-open'));
                });
            }
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    document.body.classList.remove('sidebar-open');
                    if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
                }
            });
        </script>
    @endauth
</body>
</html>
