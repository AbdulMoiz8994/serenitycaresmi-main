@extends('layouts.fullscreen-layout')

@section('content')
    <div class="z-1 bg-white p-6 sm:p-0 dark:bg-gray-900">
        <div class="relative flex h-screen w-full flex-col justify-center sm:p-0 lg:flex-row dark:bg-gray-900">
            <!-- Form -->
            <div class="flex w-full flex-1 flex-col lg:w-1/2">
                <div class="mx-auto w-full max-w-md pt-10">
                    <a href="/ecommerce"
                        class="inline-flex items-center text-sm text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300">
                        <svg class="stroke-current" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                            viewBox="0 0 20 20" fill="none">
                            <path d="M12.7083 5L7.5 10.2083L12.7083 15.4167" stroke="" stroke-width="1.5"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        Back to dashboard
                    </a>
                </div>
                <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center">
                    <div class="mb-5 sm:mb-8">
                        <h1 class="text-title-sm sm:text-title-md mb-2 font-semibold text-gray-800 dark:text-white/90">
                            Two Step Verification
                        </h1>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            A verification code has been sent to your {{ session('2fa_method') ?? 'device' }}. Please enter
                            it in the field below.
                        </p>
                    </div>
                    <div x-data="{ loading: false }">
                        <form action="{{ route('two-factor.verify') }}" method="POST" id="otp-form" @submit="loading = true">
                            @csrf
                            <input type="hidden" name="otp" id="full-otp">
                            <div class="space-y-5">
                                <!-- Email -->
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                                        Type your 6 digits security code
                                    </label>
                                    <div class="flex gap-2 sm:gap-4" id="otp-container">
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                        <input type="text" maxlength="1" class="dark:bg-dark-900 otp-input shadow-theme-xs ... h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-center text-xl font-semibold text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" required />
                                    </div>

                                    @if(config('app.debug') && session('debug_otp'))
                                        <div class="mt-4 p-3 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 text-sm">
                                            <p class="font-bold flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                Debug Mode: OTP Code
                                            </p>
                                            <p class="mt-1 font-mono text-lg tracking-widest">{{ session('debug_otp') }}</p>
                                        </div>
                                    @endif
                                </div>

                                <!-- Button -->
                                <div>
                                    <button
                                        type="submit" :disabled="loading"
                                        class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition disabled:opacity-70 disabled:cursor-not-allowed">
                                        <svg x-show="loading" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" x-cloak>
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span x-text="loading ? 'Verifying...' : 'Verify My Account'"></span>
                                    </button>
                                </div>
                            </div>
                        </form>
                        <div class="mt-5">
                            <p class="text-center text-sm font-normal text-gray-700 sm:text-start dark:text-gray-400">
                                Code expires in: <span id="otp-timer" class="font-bold text-brand-500">30:00</span>
                            </p>
                            <p class="mt-2 text-center text-sm font-normal text-gray-700 sm:text-start dark:text-gray-400">
                                Didn’t get the code?
                                <form action="{{ route('two-factor.resend') }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" id="resend-btn" class="text-brand-500 hover:text-brand-600 dark:text-brand-400 font-medium opacity-50 cursor-not-allowed" disabled>Resend</button>
                                </form>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="bg-brand-950 relative hidden min-h-screen w-full items-center lg:grid lg:w-1/2">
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
<script>
    //Otp
    document.addEventListener("DOMContentLoaded", () => {
        const otpInputs = document.querySelectorAll("#otp-container .otp-input");
        const otpForm = document.getElementById("otp-form");
        const fullOtpInput = document.getElementById("full-otp");
        let isSubmitting = false;

        function submitOtpIfComplete() {
            if (isSubmitting) {
                return;
            }

            const fullOtp = Array.from(otpInputs).map((input) => input.value).join("");

            if (fullOtp.length === otpInputs.length) {
                isSubmitting = true;
                fullOtpInput.value = fullOtp;
                otpForm.requestSubmit();
            }
        }

        otpInputs.forEach((input, index) => {
            input.addEventListener("input", (e) => {
                const value = e.target.value;

                // If a number is entered, move to the next input
                if (value && index < otpInputs.length - 1) {
                    otpInputs[index + 1].focus();
                }

                // If the last input is filled, blur the input
                if (index === otpInputs.length - 1 && value) {
                    e.target.blur();
                }

                submitOtpIfComplete();
            });

            input.addEventListener("keydown", (e) => {
                if (e.key === "Backspace") {
                    if (!e.target.value && index > 0) {
                        // If backspace is pressed on an empty input, move to the previous input
                        otpInputs[index - 1].focus();
                    }
                } else if (e.key === "ArrowLeft" && index > 0) {
                    // Navigate left
                    otpInputs[index - 1].focus();
                } else if (e.key === "ArrowRight" && index < otpInputs.length - 1) {
                    // Navigate right
                    otpInputs[index + 1].focus();
                }
            });

            input.addEventListener("paste", (e) => {
                e.preventDefault();

                // Paste the OTP value across all inputs
                const pasteData = e.clipboardData
                    .getData("text")
                    .slice(0, otpInputs.length);
                otpInputs.forEach((input, i) => {
                    input.value = pasteData[i] || "";
                });

                // Focus the last filled input
                const lastFilledIndex = pasteData.length - 1;
                if (lastFilledIndex >= 0 && lastFilledIndex < otpInputs.length) {
                    otpInputs[lastFilledIndex].focus();
                }

                submitOtpIfComplete();
            });
        });

        otpForm.addEventListener("submit", (e) => {
            let fullOtp = "";
            otpInputs.forEach((input) => {
                fullOtp += input.value;
            });
            fullOtpInput.value = fullOtp;
        });

        // Timer Logic
        const expiryTime = {{ auth()->user()->two_factor_expires_at->timestamp }} * 1000;
        const timerDisplay = document.getElementById("otp-timer");
        const resendBtn = document.getElementById("resend-btn");

        function updateTimer() {
            const now = new Date().getTime();
            const distance = expiryTime - now;

            if (distance < 0) {
                timerDisplay.innerHTML = "EXPIRED";
                resendBtn.disabled = false;
                resendBtn.classList.remove("opacity-50", "cursor-not-allowed");
                return;
            }

            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);

            timerDisplay.innerHTML = (minutes < 10 ? "0" : "") + minutes + ":" + (seconds < 10 ? "0" : "") + seconds;
        }

        setInterval(updateTimer, 1000);
        updateTimer();
    });
</script>
