@extends('layouts.fullscreen-layout')

@section('content')
    <div class="relative z-1 bg-white p-6 sm:p-0" x-data="{ view: 'agency', loading: false, showPassword: false }">
        <div class="flex min-h-screen w-full flex-col justify-center sm:p-0 lg:flex-row">
            <!-- Form -->
            <div class="flex w-full flex-1 flex-col lg:w-1/2 pb-5">
                <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                    <div class="mb-5 sm:mb-8 text-center lg:text-left">
                        <div class="mb-5 flex justify-center lg:justify-start">
                            <a href="{{ route('home') }}">
                                <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-14 w-14 rounded-full shadow-md bg-white">
                            </a>
                        </div>
                        <h1 class="text-title-sm sm:text-title-md mb-2 font-semibold text-gray-800">
                            Sign In
                        </h1>
                        <p class="text-sm text-gray-500">
                            Enter your email and password to sign in to Serenity Cares.
                        </p>
                    </div>

                    <div class="mb-5 grid grid-cols-2 gap-1 rounded-xl bg-gray-100 p-1" role="tablist" aria-label="Account type">
                        <button type="button" role="tab"
                            @click="view = 'agency'"
                            :class="view === 'agency' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'"
                            class="rounded-lg px-3 py-2 text-sm font-semibold transition-all">
                            Agency
                        </button>
                        <button type="button" role="tab"
                            @click="view = 'caregiver'"
                            :class="view === 'caregiver' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'"
                            class="rounded-lg px-3 py-2 text-sm font-semibold transition-all">
                            Caregiver
                        </button>
                    </div>

                    <div class="w-full max-w-md mx-auto" x-show="view === 'agency'" x-cloak>
                        @if (session('error'))
                            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</div>
                        @endif
                        @if (session('success'))
                            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ session('success') }}</div>
                        @endif

                        <form action="{{ route('signin.store') }}" method="POST" @submit="loading = true">
                            @csrf
                            <div class="space-y-5">
                                <x-form.input label="Email" type="email" name="email" id="email"
                                    placeholder="you@youragency.com" value="{{ old('email') }}" required />

                                <div>
                                    <div class="mb-1.5 flex items-center justify-between">
                                        <label for="password" class="text-sm font-medium text-gray-700">Password</label>
                                        <a href="{{ route('password.request') }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Forgot password?</a>
                                    </div>
                                    <div class="relative">
                                        <input :type="showPassword ? 'text' : 'password'" name="password" id="password"
                                            autocomplete="current-password" required
                                            class="shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 pr-11 text-sm text-gray-800 placeholder:text-gray-400 focus:ring-3 focus:outline-hidden">
                                        <button type="button" @click="showPassword = !showPassword"
                                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                                            aria-label="Toggle password visibility">
                                            <svg x-show="!showPassword" class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" clip-rule="evenodd" d="M10.0002 13.8619C7.23361 13.8619 4.86803 12.1372 3.92328 9.70241C4.86804 7.26761 7.23361 5.54297 10.0002 5.54297C12.7667 5.54297 15.1323 7.26762 16.0771 9.70243C15.1323 12.1372 12.7667 13.8619 10.0002 13.8619ZM10.0002 4.04297C6.48191 4.04297 3.49489 6.30917 2.4155 9.4593C2.3615 9.61687 2.3615 9.78794 2.41549 9.94552C3.49488 13.0957 6.48191 15.3619 10.0002 15.3619C13.5184 15.3619 16.5055 13.0957 17.5849 9.94555C17.6389 9.78797 17.6389 9.6169 17.5849 9.45932C16.5055 6.30919 13.5184 4.04297 10.0002 4.04297ZM9.99151 7.84413C8.96527 7.84413 8.13333 8.67606 8.13333 9.70231C8.13333 10.7286 8.96527 11.5605 9.99151 11.5605H10.0064C11.0326 11.5605 11.8646 10.7286 11.8646 9.70231C11.8646 8.67606 11.0326 7.84413 10.0064 7.84413H9.99151Z"/></svg>
                                            <svg x-show="showPassword" x-cloak class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" clip-rule="evenodd" d="M4.63803 3.57709C4.34513 3.2842 3.87026 3.2842 3.57737 3.57709C3.28447 3.86999 3.28447 4.34486 3.57737 4.63775L4.85323 5.91362C3.74609 6.84199 2.89363 8.06395 2.4155 9.45936C2.3615 9.61694 2.3615 9.78801 2.41549 9.94558C3.49488 13.0957 6.48191 15.3619 10.0002 15.3619C11.255 15.3619 12.4422 15.0737 13.4994 14.5598L15.3625 16.4229C15.6554 16.7158 16.1302 16.7158 16.4231 16.4229C16.716 16.13 16.716 15.6551 16.4231 15.3622L4.63803 3.57709ZM12.3608 13.4212L10.4475 11.5079C10.3061 11.5423 10.1584 11.5606 10.0064 11.5606H9.99151C8.96527 11.5606 8.13333 10.7286 8.13333 9.70237C8.13333 9.5461 8.15262 9.39434 8.18895 9.24933L5.91885 6.97923C5.03505 7.69015 4.34057 8.62704 3.92328 9.70247C4.86803 12.1373 7.23361 13.8619 10.0002 13.8619C10.8326 13.8619 11.6287 13.7058 12.3608 13.4212ZM16.0771 9.70249C15.7843 10.4569 15.3552 11.1432 14.8199 11.7311L15.8813 12.7925C16.6329 11.9813 17.2187 11.0143 17.5849 9.94561C17.6389 9.78803 17.6389 9.61696 17.5849 9.45938C16.5055 6.30925 13.5184 4.04303 10.0002 4.04303C9.13525 4.04303 8.30244 4.17999 7.52218 4.43338L8.75139 5.66259C9.1556 5.58413 9.57311 5.54303 10.0002 5.54303C12.7667 5.54303 15.1323 7.26768 16.0771 9.70249Z"/></svg>
                                        </button>
                                    </div>
                                    @error('password')
                                        <p class="mt-1.5 text-sm text-error-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="flex items-center justify-between">
                                    <div x-data="{ checkboxToggle: {{ old('remember') ? 'true' : 'false' }} }">
                                        <label for="remember"
                                            class="flex cursor-pointer items-center text-sm font-normal text-gray-700 select-none">
                                            <div class="relative">
                                                <input type="checkbox" name="remember" id="remember" value="1" class="sr-only" @checked(old('remember'))
                                                    @change="checkboxToggle = !checkboxToggle" />
                                                <div :class="checkboxToggle ? 'border-brand-500 bg-brand-500' : 'bg-transparent border-gray-300'"
                                                    class="mr-3 flex h-5 w-5 items-center justify-center rounded-md border-[1.25px] transition-colors">
                                                    <span :class="checkboxToggle ? '' : 'opacity-0'">
                                                        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                            <path d="M11.6666 3.5L5.24992 9.91667L2.33325 7" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                        </svg>
                                                    </span>
                                                </div>
                                            </div>
                                            Keep me signed in
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <button type="submit" :disabled="loading"
                                        class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition-all active:scale-[0.98] disabled:opacity-70 disabled:cursor-not-allowed">
                                        <svg x-show="loading" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" x-cloak>
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span x-text="loading ? 'Signing In...' : 'Sign In'"></span>
                                    </button>
                                </div>

                                <p class="text-center text-sm text-gray-500">
                                    New office staff? Use the activation link from your invite email.
                                </p>
                            </div>
                        </form>
                    </div>

                    <div class="w-full max-w-md mx-auto rounded-2xl border border-gray-100 bg-gray-50 p-6" x-show="view === 'caregiver'" x-cloak>
                        <span class="inline-flex rounded-full bg-[#EBF8F9] px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-[#0F766E]">Coming soon</span>
                        <h2 class="mt-3 text-lg font-bold text-gray-800">Caregivers will sign in on the Serenity Cares app.</h2>
                        <p class="mt-2 text-sm text-gray-500">Clock in, check-in questions, pay stubs and documents will live in the caregiver app. Until then, please contact your agency's office.</p>
                        <button type="button" @click="view = 'agency'"
                            class="mt-5 bg-brand-500 hover:bg-brand-600 w-full rounded-lg px-4 py-3 text-sm font-medium text-white transition-all">
                            Go to agency sign in
                        </button>
                    </div>
                </div>
            </div>

            <!-- Right Panel -->
            <div class="bg-brand-950 relative hidden min-h-screen w-full items-center lg:grid lg:w-1/2">
                <div class="z-1 flex items-center justify-center">
                    <x-common.common-grid-shape />
                    <div class="flex max-w-xs flex-col items-center">
                        <div class="mb-4 block">
                            <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-20 w-20 rounded-full shadow-lg bg-white">
                        </div>
                        <h2 class="text-2xl font-bold text-white mb-2 text-center">Serenity Cares</h2>
                        <p class="text-center text-gray-400">
                            Home Help with Heart — Michigan care administration
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
