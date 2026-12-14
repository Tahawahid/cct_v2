@extends('layouts.app')

@section('title', 'Change Password — Construction Client Tracker v2')
@section('heading', 'My Account & Password')

@section('content')
@php
    $accessible = $user->accessibleModules();
@endphp

<div class="max-w-2xl space-y-6">
    {{-- Account Overview --}}
    <section class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-slate-900">{{ $user->display_name }}</h2>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    @if ($user->username)
                        <span class="font-mono rounded-lg bg-slate-100 text-slate-700 px-2 py-0.5">{{ '@' . $user->username }}</span>
                    @endif
                    <span>{{ $user->email ?: 'Username login' }}</span>
                </div>
            </div>
            <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $user->isAdmin() ? 'bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-600/20' : 'bg-slate-100 text-slate-700' }}">
                {{ $user->isAdmin() ? 'Administrator' : 'Team Member' }}
            </span>
        </div>

        <div class="mt-4 pt-4 border-t border-slate-100">
            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Your Module Access</div>
            <div class="flex flex-wrap gap-1.5">
                @if ($user->isAdmin())
                    <span class="inline-flex items-center rounded-lg bg-brand-50 text-brand-800 px-2.5 py-1 text-xs font-medium">
                        Full Suite Access + User Management
                    </span>
                @else
                    @foreach ($accessible as $key)
                        <span class="inline-flex items-center rounded-lg bg-slate-100 text-slate-700 px-2.5 py-1 text-xs font-medium">
                            {{ $modules[$key] ?? $key }}
                        </span>
                    @endforeach
                @endif
            </div>
        </div>
    </section>

    {{-- Change Password Form --}}
    <section class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <h2 class="text-base font-bold text-slate-900">Change Password</h2>
        <p class="mt-1 text-xs text-slate-500">Enter your current password, then choose a new password (at least 6 characters).</p>

        @if ($errors->any())
            <div class="mt-4 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm font-medium text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('account.password.update') }}" class="mt-5 space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-sm font-semibold text-slate-700 mb-1.5">
                    Current Password
                </label>
                <input id="current_password"
                       name="current_password"
                       type="password"
                       required
                       autocomplete="current-password"
                       placeholder="Enter your current password"
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none transition">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">
                        New Password
                    </label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           minlength="6"
                           autocomplete="new-password"
                           placeholder="At least 6 characters"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none transition">
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-semibold text-slate-700 mb-1.5">
                        Confirm New Password
                    </label>
                    <input id="password_confirmation"
                           name="password_confirmation"
                           type="password"
                           required
                           minlength="6"
                           autocomplete="new-password"
                           placeholder="Re-enter new password"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none transition">
                </div>
            </div>

            <div class="pt-2 flex items-center justify-end gap-3">
                <a href="{{ $user->firstAccessibleUrl() }}"
                   class="rounded-xl bg-slate-100 hover:bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition">
                    Cancel
                </a>
                <button type="submit"
                        class="rounded-xl bg-brand-600 hover:bg-brand-700 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition cursor-pointer">
                    Update Password
                </button>
            </div>
        </form>
    </section>
</div>
@endsection
