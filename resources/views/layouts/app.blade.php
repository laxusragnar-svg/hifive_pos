<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('img/hifive.png') }}">
    <title>@yield('title', 'Dashboard') - HIFIVE HARDWARE & CONSTRUCTION SUPPLIES</title>
    @if (request()->routeIs('pos.*'))
        <link rel="manifest" href="{{ route('pos.manifest', [], false) }}">
        <link rel="apple-touch-icon" href="{{ rtrim(request()->getBaseUrl(), '/') }}/pwa-icons/apple-touch-icon.png">
        <meta name="theme-color" content="#111827">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="HiFive POS">
        @php
            $pwaSwUrl = route('pos.serviceWorker', [], false);
        @endphp
        <script>
            window.deferredPrompt = null;

            window.addEventListener('beforeinstallprompt', function (event) {
                event.preventDefault();
                window.deferredPrompt = event;
            });

            window.addEventListener('appinstalled', function () {
                window.deferredPrompt = null;
                var button = document.getElementById('posInstallAppBtn');
                if (button) button.hidden = true;
            });

            if ('serviceWorker' in navigator && window.isSecureContext) {
                navigator.serviceWorker.getRegistrations()
                    .then(function (registrations) {
                        return Promise.all(registrations.map(function (registration) {
                            var worker = registration.active || registration.waiting || registration.installing;

                            if (worker && worker.scriptURL.indexOf('/pos-service-worker.js') !== -1) {
                                return registration.unregister();
                            }

                            return true;
                        }));
                    })
                    .catch(function () {})
                    .then(function () {
                        return navigator.serviceWorker.register(@json($pwaSwUrl), { scope: '/' });
                    })
                    .catch(function (error) {
                        console.warn('Service worker registration failed:', error);
                    });
            }
        </script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="app-shell">
        @php
            $role = auth()->user()->role;
            $roleLabel = ['admin' => 'Administrator', 'pos' => 'Cashier / POS', 'inventory' => 'Inventory Staff', 'sales' => 'Sales Staff', 'sales_reporter' => 'Sales Reporter'][$role] ?? ucfirst($role);
        @endphp

        <header class="app-navbar">
            <a href="{{ route('dashboard') }}" class="brand" title="HIFIVE Hardware & Construction Supplies">
                <span class="brand-mark"><img src="{{ asset('img/hifive.png') }}" alt="HIFIVE Hardware & Construction Supplies"></span>
                <span class="brand-text"><x-brand-name /></span>
            </a>

            <nav class="app-nav" aria-label="Main navigation">
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" title="Dashboard">
                    <span class="nav-icon"><x-icon name="dashboard" size="18" /></span><span class="nav-text">Dashboard</span>
                </a>

                @if (auth()->user()->hasRole('pos') || auth()->user()->hasRole('sales'))
                    <a href="{{ route('pos.index') }}" class="nav-link {{ request()->routeIs('pos.*') ? 'active' : '' }}" title="Point of Sale">
                        <span class="nav-icon"><x-icon name="cart" size="18" /></span><span class="nav-text">Point of Sale</span>
                    </a>
                    <a href="{{ route('sales.index') }}" class="nav-link {{ request()->routeIs('sales.*') ? 'active' : '' }}" title="Sales">
                        <span class="nav-icon"><x-icon name="chart" size="18" /></span><span class="nav-text">Sales</span>
                    </a>
                    <a href="{{ route('orders.index') }}" class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}" title="Orders">
                        <span class="nav-icon"><x-icon name="receipt" size="18" /></span><span class="nav-text">Orders</span>
                    </a>
                @endif

                @if (auth()->user()->hasRole('inventory'))
                    <a href="{{ route('inventory.index') }}" class="nav-link {{ request()->routeIs('inventory.*') && ! request()->routeIs('inventory.physical.*') && ! request()->routeIs('inventory.receipts.*') && ! request()->routeIs('inventory.deliveries.*') ? 'active' : '' }}" title="Inventory">
                        <span class="nav-icon"><x-icon name="layers" size="18" /></span><span class="nav-text">Inventory</span>
                    </a>
                    <a href="{{ route('inventory.physical.index') }}" class="nav-link {{ request()->routeIs('inventory.physical.*') ? 'active' : '' }}" title="Physical Inventory">
                        <span class="nav-icon"><x-icon name="package" size="18" /></span><span class="nav-text">Physical Inventory</span>
                    </a>
                    <a href="{{ route('inventory.receipts.index') }}" class="nav-link {{ request()->routeIs('inventory.receipts.*') ? 'active' : '' }}" title="Inventory Receipts">
                        <span class="nav-icon"><x-icon name="receipt" size="18" /></span><span class="nav-text">Receipts</span>
                    </a>
                    <a href="{{ route('inventory.deliveries.index') }}" class="nav-link {{ request()->routeIs('inventory.deliveries.*') ? 'active' : '' }}" title="Inventory Deliveries">
                        <span class="nav-icon"><x-icon name="restock" size="18" /></span><span class="nav-text">Deliveries</span>
                    </a>
                @endif

                @if (auth()->user()->hasRole('inventory') || auth()->user()->hasRole('sales'))
                    <a href="{{ route('expenses.index') }}" class="nav-link {{ request()->routeIs('expenses.*') ? 'active' : '' }}" title="Expenses">
                        <span class="nav-icon"><x-icon name="peso" size="18" /></span><span class="nav-text">Expenses</span>
                    </a>
                @endif
            </nav>

            <div class="topnav-user">
                <div class="user-chip" title="{{ auth()->user()->name }}">
                    <span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                    <div class="user-chip-text">
                        <strong>{{ auth()->user()->name }}</strong>
                        <span>{{ $roleLabel }}</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn-logout" title="Sign out"><x-icon name="logout" /> <span class="nav-text">Sign out</span></button>
                </form>
            </div>
        </header>

        <div class="main-column">
            <header class="topbar">
                <div>
                    <h1>@yield('heading', 'Dashboard')</h1>
                    <p>@yield('subheading', 'HIFIVE Hardware & Construction Supplies workspace')</p>
                </div>
                <div class="topbar-right">
                    @yield('actions')
                    <div class="topbar-clock" aria-live="polite">
                        <span id="topbarClockTime">--:--:-- --</span>
                        <small id="topbarClockDate">Loading...</small>
                    </div>
                    <span class="role-badge">{{ $roleLabel }}</span>
                </div>
            </header>

            <main class="content">
                @yield('content')
            </main>
        </div>
    </div>

    @if (session('swal'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                Swal.fire(@json(session('swal')));
            });
        </script>
    @endif

    @if ($errors->any())
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const list = document.createElement('ul');
                list.style.textAlign = 'left';
                list.style.paddingLeft = '20px';
                list.style.margin = '0';
                @json($errors->all()).forEach(function (message) {
                    const item = document.createElement('li');
                    item.textContent = message;
                    list.appendChild(item);
                });
                Swal.fire({
                    icon: 'error',
                    title: 'Please check the form',
                    html: list,
                });
            });
        </script>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const fullscreenButtons = document.querySelectorAll('[data-fullscreen-toggle]');
            const fullscreenTarget = document.documentElement;
            const topbarClockTime = document.getElementById('topbarClockTime');
            const topbarClockDate = document.getElementById('topbarClockDate');

            if (topbarClockTime && topbarClockDate) {
                const tick = () => {
                    const now = new Date();
                    topbarClockTime.textContent = now.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
                    topbarClockDate.textContent = now.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
                };
                tick();
                setInterval(tick, 1000);
            }

            function syncFullscreenState() {
                const active = document.fullscreenElement !== null;
                document.body.classList.toggle('pos-fullscreen', active);

                fullscreenButtons.forEach(function (button) {
                    const enterIcon = button.querySelector('.enter-icon');
                    const exitIcon = button.querySelector('.exit-icon');
                    const label = button.querySelector('[data-fullscreen-label]');

                    if (enterIcon) enterIcon.style.display = active ? 'none' : '';
                    if (exitIcon) exitIcon.style.display = active ? '' : 'none';
                    if (label) label.textContent = active ? 'Exit full screen' : 'Full screen';
                });
            }

            fullscreenButtons.forEach(function (button) {
                button.addEventListener('click', async function () {
                    try {
                        if (document.fullscreenElement) {
                            await document.exitFullscreen();
                        } else if (fullscreenTarget.requestFullscreen) {
                            await fullscreenTarget.requestFullscreen();
                        }
                    } catch (error) {
                        Swal.fire({ icon: 'error', title: 'Full screen unavailable', text: 'Your browser blocked the full screen request.' });
                    }
                });
            });

            document.addEventListener('fullscreenchange', syncFullscreenState);
            syncFullscreenState();

            document.addEventListener('click', function (e) {
                const a = e.target.closest('a[href]');
                if (!a || !document.fullscreenElement) return;
                if (a.target === '_blank' || a.hasAttribute('download')) return;
                const url = new URL(a.href, window.location.href);
                if (url.origin === window.location.origin) {
                    sessionStorage.setItem('posRestoreFullscreen', '1');
                }
            });
            document.addEventListener('submit', function (e) {
                if (document.fullscreenElement && e.target.method !== 'dialog') {
                    sessionStorage.setItem('posRestoreFullscreen', '1');
                }
            });

            if (sessionStorage.getItem('posRestoreFullscreen') === '1') {
                sessionStorage.removeItem('posRestoreFullscreen');
                if (!document.fullscreenElement && fullscreenTarget.requestFullscreen) {
                    fullscreenTarget.requestFullscreen().catch(() => {});
                }
            }
        });
    </script>

    @if (request()->routeIs('pos.*'))
        <script>
            (function () {
                function setupPwa() {
                    const button = document.getElementById('posInstallAppBtn');
                    if (button) {
                        button.addEventListener('click', async function () {
                            const prompt = window.deferredPrompt;

                            if (prompt) {
                                prompt.prompt();
                                const choice = await prompt.userChoice.catch(() => null);
                                window.deferredPrompt = null;

                                if (choice && choice.outcome === 'accepted') {
                                    button.hidden = true;
                                }

                                return;
                            }

                            const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
                            if (isStandalone) {
                                Swal.fire({ icon: 'info', title: 'App already installed', text: 'You are using the installed app.' });
                                return;
                            }

                            const secure = window.isSecureContext;
                            const sw = ('serviceWorker' in navigator);
                            let reason = '';
                            if (!secure) {
                                reason = 'Install requires HTTPS (or http://localhost). Current URL is not secure: ' + window.location.origin;
                            } else if (!sw) {
                                reason = 'Service workers are not supported in this browser.';
                            } else {
                                reason = 'Install prompt not ready. Open this POS page on HTTPS, then use browser menu: “Install app” / “Add to Home screen”. Also make sure it is not already installed.';
                            }

                            Swal.fire({
                                icon: 'info',
                                title: 'Install app',
                                text: reason,
                            });
                        });
                    }
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', setupPwa);
                } else {
                    setupPwa();
                }
            })();
        </script>
    @endif

    <div id="page-scripts">
        @stack('scripts')
    </div>
</body>
</html>
