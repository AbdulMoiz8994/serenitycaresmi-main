@extends('layouts.fullscreen-layout')

@section('content')
    <div class="relative z-1 bg-white p-6 sm:p-0">
        <div class="flex min-h-screen w-full flex-col justify-center sm:p-0 lg:flex-row">
            <!-- Form -->
            <div class="flex w-full flex-1 flex-col lg:w-1/2 pb-5">
                <div class="mx-auto w-full max-w-md pt-10">
                    <a href="{{ route('signin') }}"
                        class="inline-flex items-center text-sm text-gray-500 transition-colors hover:text-gray-700">
                        <svg class="stroke-current" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
                            <path d="M12.7083 5L7.5 10.2083L12.7083 15.4167" stroke="" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        Back to sign in
                    </a>
                </div>
                <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                    <div class="mb-5 sm:mb-8 text-center lg:text-left">
                        <div class="mb-5 flex justify-center lg:justify-start">
                            <a href="{{ route('home') }}">
                                <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-14 w-14 rounded-full shadow-md bg-white">
                            </a>
                        </div>
                        <h1 class="text-title-sm sm:text-title-md mb-2 font-semibold text-gray-800">
                            Forgot Your Password?
                        </h1>
                        <p class="text-sm text-gray-500">
                            Enter the email address linked to your Serenity Cares account, and we'll send you a link to reset your password.
                        </p>
                    </div>
                    <div>
                        @if (session('status'))
                            <div class="mb-4 rounded-lg bg-success-50 p-4 text-sm text-success-800">
                                {{ session('status') }}
                            </div>
                        @endif

                        <form method="POST" action="{{ route('password.email') }}">
                            @csrf
                            <div class="space-y-5">
                                <div>
                                    <x-form.input label="Email" type="email" name="email" id="email"
                                        placeholder="Enter your email" value="{{ old('email') }}" required autofocus />
                                </div>

                                <div>
                                    <button type="submit"
                                        class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition">
                                        Send Reset Link
                                    </button>
                                </div>
                            </div>
                        </form>
                        <div class="mt-5">
                            <p class="text-center text-sm font-normal text-gray-700 sm:text-start">
                                Wait, I remember my password...
                                <a href="{{ route('signin') }}" class="text-brand-500 hover:text-brand-600">Click here</a>
                            </p>
                        </div>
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
