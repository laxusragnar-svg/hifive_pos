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
        <link rel="apple-touch-icon" href="{{ asset('pwa-icons/apple-touch-icon.png') }}">
       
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
            window.pwaInstallPromptSeen = false;

            window.addEventListener('beforeinstallprompt', function (event) {
                event.preventDefault();
                window.deferredPrompt = event;
                window.pwaInstallPromptSeen = true;
            });

            window.addEventListener('appinstalled', function () {
                window.deferredPrompt = null;
                window.pwaInstallPromptSeen = true;
                var button = document.getElementById('posInstallAppBtn');
                if (button) button.hidden = true;
            });

            // Register service worker (no aggressive unregister loop)
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function () {
                    if (!window.isSecureContext) {
                        console.warn('PWA: Service worker requires a secure context (HTTPS or localhost).');
                        return;
                    }
                    navigator.serviceWorker.register(@json($pwaSwUrl), { scope: '/' })
                        .then(function (registration) {
                            console.log('PWA: Service worker registered', registration.scope);
                        })
                        .catch(function (error) {
                            console.warn('PWA: Service worker registration failed:', error);
                        });
                });
            }
        </script>
    @endif
     <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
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
                    var button = document.getElementById('posInstallAppBtn');
                    if (!button) return;

                    function isStandaloneMode() {
                        return (window.matchMedia && (window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: window-controls-overlay)').matches))
                            || (window.navigator && window.navigator.standalone === true);
                    }

                    button.addEventListener('click', async function () {
                        if (window.deferredPrompt) {
                            try {
                                await window.deferredPrompt.prompt();
                                var choice = await window.deferredPrompt.userChoice.catch(function () { return null; });
                                window.deferredPrompt = null;
                                if (choice && choice.outcome === 'accepted') {
                                    button.hidden = true;
                                }
                            } catch (err) {
                                console.warn('PWA prompt failed:', err);
                                Swal.fire({ icon: 'error', title: 'Install failed', text: 'Could not open the install prompt. Use your browser menu: Install app / Add to Home screen.' });
                            }
                            return;
                        }

                        if (isStandaloneMode()) {
                            Swal.fire({ icon: 'info', title: 'App already installed', text: 'You are already using the installed (standalone) app.' });
                            return;
                        }

                        var secure = window.isSecureContext;
                        var isLocalhost = /^localhost$|^127\.0\.0\.1$|^\[::1\]$/i.test(window.location.hostname);
                        var ua = navigator.userAgent || '';
                        var isIOS = /iPad|iPhone|iPod/.test(ua);
                        var isAndroid = /Android/i.test(ua);

                        if (!secure && !isLocalhost) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'HTTPS required',
                                html: '<p>Install prompts require a secure context.</p>'
                                    + '<p>Open this POS page over <strong>https://</strong> (or <code>http://localhost</code> for local development), then try again.</p>'
                                    + '<p style="margin-top:8px;font-size:13px;color:#6b7280;">Current origin: ' + String(window.location.origin).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</p>',
                            });
                            return;
                        }

                        if (!('serviceWorker' in navigator)) {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Not supported',
                                text: 'This browser does not support service workers, so the app cannot be installed as a PWA.',
                            });
                            return;
                        }

                        var instructionsHtml = '';
                        if (isIOS) {
                            instructionsHtml = '<p>On iOS (Safari), install from the Share menu:</p>'
                                + '<ol style="text-align:left;padding-left:1.2rem;margin:8px 0;">'
                                + '<li>Tap <strong>Share</strong> (square with arrow).</li>'
                                + '<li>Tap <strong>Add to Home Screen</strong>.</li>'
                                + '<li>Confirm by tapping <strong>Add</strong>.</li>'
                                + '</ol>'
                                + '<p style="font-size:13px;color:#6b7280;">Use Safari on HTTPS. If you do not see the option, you may already be running the installed app.</p>';
                        } else if (isAndroid) {
                            instructionsHtml = '<p>On Android (Chrome/Edge):</p>'
                                + '<ol style="text-align:left;padding-left:1.2rem;margin:8px 0;">'
                                + '<li>Open the browser menu (&#8942;).</li>'
                                + '<li>Tap <strong>Install app</strong> or <strong>Add to Home screen</strong>.</li>'
                                + '</ol>'
                                + '<p style="font-size:13px;color:#6b7280;">If the option is missing, ensure HTTPS, a valid manifest, and an active service worker (Chrome may wait for engagement criteria).</p>';
                        } else {
                            instructionsHtml = '<p>If the automatic install prompt did not appear:</p>'
                                + '<ol style="text-align:left;padding-left:1.2rem;margin:8px 0;">'
                                + '<li>Confirm you are on <strong>HTTPS</strong> (not already installed).</li>'
                                + '<li>Chrome/Edge: menu → <strong>Install HiFive POS…</strong> or <strong>Install app</strong>.</li>'
                                + '<li>Or use the install icon in the address bar if shown.</li>'
                                + '</ol>'
                                + '<p style="font-size:13px;color:#6b7280;">In DevTools → Application: check Manifest (no errors, 192×192 and 512×512 icons load) and Service Worker is registered/active. <code>beforeinstallprompt</code> only fires when installability criteria are met.</p>';
                        }

                        Swal.fire({
                            icon: 'info',
                            title: 'Install app',
                            html: instructionsHtml,
                            width: 560,
                        });
                    });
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
