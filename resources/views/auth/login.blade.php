<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-950 antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Sign In — Construction Client Tracker v2</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4 sm:p-6 bg-gradient-to-br from-slate-950 via-slate-900 to-slate-950">
    <div class="w-full max-w-md">
        <div class="text-center mb-6">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-brand-600 text-white font-bold text-lg flex items-center justify-center shadow-lg shadow-brand-600/30">
                CCT
            </div>
            <h1 class="mt-4 text-2xl font-bold text-white tracking-tight">Construction Client Tracker</h1>
            <p class="mt-1 text-sm text-slate-400">v2 Suite &middot; Sign in to continue</p>
        </div>

        <div class="rounded-2xl bg-white p-6 sm:p-8 shadow-2xl border border-slate-200/80">
            @if (session('status'))
                <div class="mb-5 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm font-medium text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm font-medium text-rose-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="login" class="block text-sm font-semibold text-slate-700 mb-1.5">
                        Username or Email
                    </label>
                    <input id="login"
                           name="login"
                           type="text"
                           value="{{ old('login') }}"
                           required
                           autofocus
                           autocomplete="username"
                           placeholder="e.g. admin"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none transition">
                </div>

                <div>
                    <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">
                        Password
                    </label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autocomplete="current-password"
                           placeholder="Enter your password"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none transition">
                </div>

                <div class="flex items-center justify-between">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-600 cursor-pointer select-none">
                        <input type="checkbox"
                               name="remember"
                               value="1"
                               @checked(old('remember', true))
                               class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        <span>Keep me signed in</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-semibold py-2.5 px-4 shadow-sm transition cursor-pointer">
                    Sign In
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-xs text-slate-500">
            Authorized team access only &middot; Laravel {{ app()->version() }}
        </p>
    </div>
</body>
</html>
