<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Concerns\ReturnsToPreviousPage;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\RecaptchaV3;
use App\Services\Auth\RegisterService;
use App\Services\Cart\GuestCartService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class RegisterController extends Controller
{
    use ReturnsToPreviousPage;

    protected RegisterService $registerService;

    public function __construct(RegisterService $registerService)
    {
        $this->registerService = $registerService;
    }

    /*
    |--------------------------------------------------------------------------
    | Show Forms
    |--------------------------------------------------------------------------
    */

    public function showRegisterForm()
    {
        $this->rememberPreviousPage();

        return Inertia::render('Auth/Register');
    }

    public function showRegisterVerifyPhone()
    {
        return Inertia::render('Auth/RegisterVerifyPhone', [
            'success' => 'Verification code sent!',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Step 1 — Validate, format phone, send OTP, store in session
    |--------------------------------------------------------------------------
    */

    public function register(Request $request)
    {
        $isForeignResident = $request->boolean('is_foreign_resident');

        $validated = $request->validate([
            'user_type' => 'required|string|max:20',
            'is_foreign_resident' => 'sometimes|boolean',
            'tax_id' => ['required', 'string', ...User::taxIdRules($request->input('user_type'), $isForeignResident), Rule::unique(User::class, 'tax_id')],
            'name' => 'required|string|max:30',
            'lastname' => 'required_if:user_type,individual|max:30',
            'phone_country' => 'required|string',
            'phone' => 'required|phone:phone_country|unique:users,phone',
            'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'address' => 'required|string|max:100',
            'password' => 'required|string|min:6|confirmed',
            'captcha_token' => array_filter([
                'required',
                app()->environment('testing') ? null : new RecaptchaV3('signup'),
            ]),
        ],
            [
                'lastname.required_if' => __('The lastname field is required when user type is individual.'),
                'tax_id.unique' => __('This tax ID is already registered to another customer.'),
            ]);

        $phone = $this->registerService->formatPhone($request->phone, $request->phone_country);

        if ($this->registerService->phoneExists($phone)) {
            return back()->withErrors(['phone' => __('This phone number is already registered.')]);
        }

        $result = $this->registerService->generateAndSendOtp($phone);

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        // Web uses session to hold OTP and registration data between steps
        session([
            'register_data' => [
                'user_type' => $validated['user_type'],
                'tax_id' => $validated['tax_id'],
                'is_foreign_resident' => $isForeignResident,
                'name' => $validated['name'],
                'lastname' => $validated['lastname'] ?? null,
                'phone_country' => $validated['phone_country'],
                'phone' => $phone,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'],
                'password' => $validated['password'], // hash later
            ],
            'phone' => $phone,
            'otp' => $result['otp'],
            'otp_expires_at' => now()->addMinutes(15)->toDateTimeString(),
        ]);

        return to_route('register.verify-phone.show')->with([
            'success' => $result['message'],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Step 2 — Resend OTP
    |--------------------------------------------------------------------------
    */

    public function resendCode()
    {
        $phone = session('phone');

        if (! $phone) {
            return back()->withErrors(['message' => __('Session expired. Please try again.')]);
        }

        $result = $this->registerService->generateAndSendOtp($phone);

        if (! $result['success']) {
            return back()->withErrors(['message' => $result['message']]);
        }

        // Refresh OTP in session
        session([
            'otp' => $result['otp'],
            'otp_expires_at' => now()->addMinutes(15)->toDateTimeString(),
        ]);

        return back()->with('message', $result['message']);
    }

    /*
    |--------------------------------------------------------------------------
    | Step 3 — Verify OTP, create user, sync BC, log in
    |--------------------------------------------------------------------------
    */

    public function verifyCode(Request $request, GuestCartService $guestCart)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $registerData = session('register_data');
        $phone = session('phone');

        if (session('otp')) {
            // Verify OTP from session
            $verification = $this->registerService->verifyOtpFromSession(
                sessionOtp: session('otp'),
                sessionExpiresAt: session('otp_expires_at'),
                submittedOtp: $request->otp,
            );
        } else {
            return back()->withErrors(['message' => 'Session expired. Please try resend code.']);
        }

        if (! $verification['valid']) {
            if (str_contains($verification['message'], 'expired')) {
                session()->forget(['otp', 'otp_expires_at', 'register_data', 'phone']);
            }

            return back()->withErrors(['message' => $verification['message']]);
        }

        $alreadyRegistered = $this->registerService->alreadyRegisteredMessage($registerData, $phone);

        if ($alreadyRegistered) {
            session()->forget(['otp', 'otp_expires_at', 'phone', 'register_data']);

            return back()->withErrors(['message' => $alreadyRegistered]);
        }

        try {
            $user = $this->registerService->registerUser($registerData, $phone);
        } catch (UniqueConstraintViolationException) {
            session()->forget(['otp', 'otp_expires_at', 'phone', 'register_data']);

            return back()->withErrors(['message' => __('This phone number is already registered.')]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['message' => __('Registration could not be completed. Please try again.')]);
        }

        // Log in via session (web)
        Auth::login($user);
        $request->session()->regenerate();

        $guestCart->moveToAccount($user, (array) $request->input('guest_cart'));

        // Clean up session
        session()->forget(['otp', 'otp_expires_at', 'phone', 'register_data']);

        return $this->redirectToPreviousPage(route('account.index'));
    }
}
