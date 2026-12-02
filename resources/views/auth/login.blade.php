<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('img/hifive.png') }}">
    <title>Sign in - HIFIVE HARDWARE & CONSTRUCTION SUPPLIES</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
    <div class="login-card">
        <div class="login-brand">
            <span class="brand-mark"><img src="{{ asset('img/hifive.png') }}" alt="HIFIVE Hardware & Construction Supplies"></span>
            <div>
                <x-brand-name />
                <p>Sign in to your workspace</p>
            </div>
        </div>

        <form method="POST" action="{{ route('login') }}">
            @csrf
            <div class="form-group">
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="username" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" class="input" placeholder="Your password" autocomplete="current-password" required>
                    <button type="button" class="password-toggle" id="passwordToggle" aria-label="Show password" title="Show password">
                        <x-icon name="eye" class="show-icon" />
                        <x-icon name="eye-off" class="hide-icon" style="display:none;" />
                    </button>
                </div>
            </div>
            <label class="checkbox-label">
                <input type="checkbox" name="remember" value="1">
                Remember me
            </label>
            <div style="margin-top: 20px;">
                <button type="submit" class="btn btn-primary btn-block"><x-icon name="sign-in" /> Sign in</button>
            </div>
        </form>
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
                Swal.fire({
                    icon: 'error',
                    title: 'Sign in failed',
                    text: {{ json_encode($errors->first()) }},
                });
            });
        </script>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const passwordInput = document.getElementById('password');
            const passwordToggle = document.getElementById('passwordToggle');

            passwordToggle.addEventListener('click', function () {
                const show = passwordInput.type === 'password';
                passwordInput.type = show ? 'text' : 'password';
                passwordToggle.querySelector('.show-icon').style.display = show ? 'none' : '';
                passwordToggle.querySelector('.hide-icon').style.display = show ? '' : 'none';
                passwordToggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                passwordToggle.setAttribute('title', show ? 'Hide password' : 'Show password');
            });
        });
    </script>
</body>
</html>
