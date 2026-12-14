@extends('layouts.app')

@section('title', 'Users & Access — Construction Client Tracker v2')
@section('heading', 'Users & Module Access')

@section('content')
@php
    $adminCount = $users->where('is_admin', true)->count();
    $staffCount = $users->where('is_admin', false)->count();
    $allModuleKeys = array_keys($modules);
@endphp

<div class="space-y-6"
     x-data="{
        showCreate: {{ $errors->any() && old('_form') === 'create' ? 'true' : 'false' }},
        createIsAdmin: {{ old('is_admin') ? 'true' : 'false' }},
        editingUser: null,
        editForm: {
            id: null,
            name: '',
            username: '',
            email: '',
            password: '',
            is_admin: false,
            module_access: [],
            action: ''
        },
        openEdit(user) {
            this.editingUser = user.id;
            this.editForm = {
                id: user.id,
                name: user.name || '',
                username: user.username || '',
                email: user.email || '',
                password: '',
                is_admin: !!user.is_admin,
                module_access: [...(user.accessible_modules || [])],
                action: user.update_url
            };
        },
        closeEdit() {
            this.editingUser = null;
        },
        toggleEditModule(key) {
            if (this.editForm.module_access.includes(key)) {
                this.editForm.module_access = this.editForm.module_access.filter(k => k !== key);
            } else {
                this.editForm.module_access.push(key);
            }
        }
     }">

    @if ($errors->any())
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm font-medium text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Top Summary + Add Button --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="grid grid-cols-3 gap-3 flex-1 max-w-xl">
            <div class="rounded-2xl bg-white border border-slate-200 px-4 py-3 shadow-xs">
                <div class="text-xs font-medium text-slate-500">Total Users</div>
                <div class="mt-0.5 text-2xl font-bold text-slate-900">{{ $users->count() }}</div>
            </div>
            <div class="rounded-2xl bg-white border border-slate-200 px-4 py-3 shadow-xs">
                <div class="text-xs font-medium text-slate-500">Admins</div>
                <div class="mt-0.5 text-2xl font-bold text-brand-700">{{ $adminCount }}</div>
            </div>
            <div class="rounded-2xl bg-white border border-slate-200 px-4 py-3 shadow-xs">
                <div class="text-xs font-medium text-slate-500">Team Members</div>
                <div class="mt-0.5 text-2xl font-bold text-emerald-700">{{ $staffCount }}</div>
            </div>
        </div>

        <button type="button"
                @click="showCreate = !showCreate"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 hover:bg-brand-700 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
            </svg>
            <span x-text="showCreate ? 'Hide Form' : 'Add User'"></span>
        </button>
    </div>

    {{-- Create User Panel --}}
    <section x-show="showCreate" x-cloak class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
        <h2 class="text-base font-bold text-slate-900">Create Team Account</h2>
        <p class="mt-0.5 text-xs text-slate-500">Users sign in with their username (or optional email) and password. Admins automatically get full access to every module.</p>

        <form method="POST" action="{{ route('users.store') }}" class="mt-5 space-y-5">
            @csrf
            <input type="hidden" name="_form" value="create">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Dave"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Username *</label>
                    <input type="text" name="username" value="{{ old('username') }}" required placeholder="e.g. dave"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email (optional)</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="dave@company.com"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Password * (min 6 chars)</label>
                    <input type="password" name="password" required minlength="6" placeholder="••••••••"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                </div>
            </div>

            <div class="pt-2 border-t border-slate-100">
                <label class="inline-flex items-center gap-2.5 text-sm font-semibold text-slate-800 cursor-pointer">
                    <input type="checkbox" name="is_admin" value="1" x-model="createIsAdmin"
                           class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span>Administrator (Full access to all modules &amp; User Management)</span>
                </label>

                <div x-show="!createIsAdmin" class="mt-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Allowed Modules</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        @foreach ($modules as $key => $label)
                            <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 hover:border-brand-300 px-3 py-2 text-sm text-slate-700 cursor-pointer transition">
                                <input type="checkbox" name="module_access[]" value="{{ $key }}"
                                       @checked(in_array($key, (array) old('module_access', ['dashboard', 'entries']), true))
                                       class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" @click="showCreate = false"
                        class="rounded-xl bg-slate-100 hover:bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit"
                        class="rounded-xl bg-brand-600 hover:bg-brand-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition cursor-pointer">
                    Create User
                </button>
            </div>
        </form>
    </section>

    {{-- Users List --}}
    <section class="rounded-2xl bg-white border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-base font-bold text-slate-900">Team Accounts</h2>
            <p class="text-xs text-slate-500">Manage credentials, admin status, and module-level permissions.</p>
        </div>

        <div class="divide-y divide-slate-100">
            @foreach ($users as $account)
                @php
                    $accModules = $account->accessibleModules();
                    $editPayload = [
                        'id'                 => $account->id,
                        'name'               => $account->name,
                        'username'           => $account->username,
                        'email'              => $account->email,
                        'is_admin'           => $account->isAdmin(),
                        'accessible_modules' => $accModules,
                        'update_url'         => route('users.update', $account),
                    ];
                @endphp
                <div class="px-5 py-4 hover:bg-slate-50/70 transition flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900">{{ $account->display_name }}</span>
                            @if ($account->username)
                                <span class="text-xs font-mono rounded-lg bg-slate-100 text-slate-700 px-2 py-0.5">{{ '@' . $account->username }}</span>
                            @endif
                            @if ($account->isAdmin())
                                <span class="inline-flex items-center rounded-full bg-brand-50 text-brand-700 ring-1 ring-inset ring-brand-600/20 px-2.5 py-0.5 text-xs font-semibold">
                                    Administrator
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-slate-100 text-slate-700 px-2.5 py-0.5 text-xs font-medium">
                                    Team Member
                                </span>
                            @endif
                            @if (auth()->id() === $account->id)
                                <span class="inline-flex items-center rounded-full bg-emerald-50 text-emerald-700 px-2 py-0.5 text-xs font-semibold">
                                    You
                                </span>
                            @endif
                        </div>

                        <div class="mt-1 text-xs text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                            <span>{{ $account->email ?: 'No email (username login)' }}</span>
                            @if ($account->assigned_clients_count > 0)
                                <span>&middot;</span>
                                <span>{{ $account->assigned_clients_count }} assigned {{ \Illuminate\Support\Str::plural('client', $account->assigned_clients_count) }}</span>
                            @endif
                        </div>

                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            @if ($account->isAdmin())
                                <span class="inline-flex items-center rounded-lg bg-brand-50/70 text-brand-800 px-2 py-0.5 text-xs font-medium">
                                    All Suite Modules + User Management
                                </span>
                            @elseif ($accModules !== [])
                                @foreach ($accModules as $mKey)
                                    <span class="inline-flex items-center rounded-lg bg-slate-100 text-slate-700 px-2 py-0.5 text-xs font-medium">
                                        {{ $modules[$mKey] ?? $mKey }}
                                    </span>
                                @endforeach
                            @else
                                <span class="inline-flex items-center rounded-lg bg-rose-50 text-rose-700 px-2 py-0.5 text-xs font-medium">
                                    No modules assigned
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button"
                                @click='openEdit(@json($editPayload))'
                                class="rounded-xl bg-slate-100 hover:bg-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-800 transition cursor-pointer">
                            Edit Access
                        </button>

                        @if (auth()->id() !== $account->id)
                            <form method="POST" action="{{ route('users.destroy', $account) }}"
                                  onsubmit="return confirm('Delete user {{ addslashes($account->display_name) }}? Their created clients and notes will be preserved.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        title="Delete user"
                                        aria-label="Delete user {{ $account->display_name }}"
                                        class="w-9 h-9 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200/80 hover:border-rose-600 inline-flex items-center justify-center transition cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Edit User Modal --}}
    <div x-show="editingUser !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="closeEdit()"></div>
        <div class="relative z-10 w-full max-w-2xl rounded-2xl bg-white border border-slate-200 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Edit User &amp; Permissions</h3>
                    <p class="text-xs text-slate-500">Leave password blank to keep the existing password.</p>
                </div>
                <button type="button" @click="closeEdit()"
                        class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 inline-flex items-center justify-center cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" :action="editForm.action" class="p-6 space-y-5 overflow-y-auto">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                        <input type="text" name="name" x-model="editForm.name" required
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Username *</label>
                        <input type="text" name="username" x-model="editForm.username" required
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email (optional)</label>
                        <input type="email" name="email" x-model="editForm.email"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Reset Password (optional)</label>
                        <input type="password" name="password" x-model="editForm.password" minlength="6" placeholder="Leave blank to keep current"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 outline-none">
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <label class="inline-flex items-center gap-2.5 text-sm font-semibold text-slate-800 cursor-pointer">
                        <input type="checkbox" name="is_admin" value="1" x-model="editForm.is_admin"
                               class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                        <span>Administrator (Full access to all modules &amp; User Management)</span>
                    </label>

                    <div x-show="!editForm.is_admin" class="mt-4">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Allowed Modules</span>
                            <div class="flex items-center gap-2 text-xs">
                                <button type="button" @click='editForm.module_access = @json($allModuleKeys)'
                                        class="text-brand-600 hover:underline font-semibold cursor-pointer">Select All</button>
                                <span class="text-slate-300">&middot;</span>
                                <button type="button" @click="editForm.module_access = []"
                                        class="text-slate-500 hover:underline font-semibold cursor-pointer">Clear</button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach ($modules as $key => $label)
                                <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 hover:border-brand-300 px-3 py-2 text-sm text-slate-700 cursor-pointer transition">
                                    <input type="checkbox"
                                           name="module_access[]"
                                           value="{{ $key }}"
                                           :checked="editForm.module_access.includes('{{ $key }}')"
                                           @change="toggleEditModule('{{ $key }}')"
                                           class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="closeEdit()"
                            class="rounded-xl bg-slate-100 hover:bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-xl bg-brand-600 hover:bg-brand-700 px-4 py-2 text-sm font-semibold text-white shadow-xs transition cursor-pointer">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
