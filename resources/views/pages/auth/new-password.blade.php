@extends('layouts.fullscreen-layout')

@section('content')
    <div class="z-1 bg-white p-6 sm:p-0 dark:bg-gray-900">
        <div class="relative flex h-screen w-full flex-col justify-center sm:p-0 lg:flex-row dark:bg-gray-900">
            <!-- Form -->
            <div class="flex w-full flex-1 flex-col lg:w-1/2">
                <div class="mx-auto w-full max-w-md pt-10">
                    <a href="/ecommerce"
                        class="inline-flex items-center text-sm text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300">
                        <svg class="stroke-current" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
                            <path d="M12.7083 5L7.5 10.2083L12.7083 15.4167" stroke="" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        Back to dashboard
                    </a>
                </div>
                <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                    <div class="mb-5 sm:mb-8">
                        <h1 class="text-title-sm sm:text-title-md mb-2 font-semibold text-gray-800 dark:text-white/90">
                            Reset Password
                        </h1>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Enter your new password below.
                        </p>
                    </div>
                    <div>
                        @if (session('status'))
                            <div
                                class="mb-4 rounded-lg bg-success-50 p-4 text-sm text-success-800 dark:bg-success-900/20 dark:text-success-400">
                                {{ session('status') }}
                            </div>
                        @endif

                        <!-- Error Handling -->
                        @if ($errors->has('email') || $errors->has('token'))
                            <div class="mb-5">
                                @if ($errors->has('email'))
                                    <x-ui.alert variant="error" title="Error" message="{{ $errors->first('email') }}" />
                                @endif
                                @if ($errors->has('token'))
                                    <x-ui.alert variant="error" title="Error" message="{{ $errors->first('token') }}" />
                                @endif
                            </div>
                        @endif

                        <form method="POST" action="{{ route('password.update') }}">
                            @csrf
                            <input type="hidden" name="token" value="{{ $token }}">
                            <input type="hidden" name="email" value="{{ $email }}">

                            <div class="space-y-5">
                                <!-- Password -->
                                <div>
                                    <x-form.input label="Password" type="password" name="password"
                                        placeholder="Enter your new password" required autofocus />
                                </div>

                                <!-- Confirm Password -->
                                <div>
                                    <x-form.input label="Confirm Password" type="password" name="password_confirmation"
                                        placeholder="Confirm your new password" required />
                                </div>

                                <!-- Button -->
                                <div>
                                    <button
                                        class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition">
                                        Reset Password
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="bg-brand-950 relative hidden h-full w-full items-center lg:grid lg:w-1/2 dark:bg-white/5">
                <div class="z-1 flex items-center justify-center">
                    <!-- ===== Common Grid Shape Start ===== -->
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
