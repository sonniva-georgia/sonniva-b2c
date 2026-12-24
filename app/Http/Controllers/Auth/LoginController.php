<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Concerns\ReturnsToPreviousPage;
use App\Http\Controllers\Controller;
use App\Services\Auth\LoginService;
use App\Services\Cart\GuestCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class LoginController extends Controller
{
    use ReturnsToPreviousPage;

    protected LoginService $loginService;

    public function __construct(LoginService $loginService)
    {
        $this->loginService = $loginService;
    }

    public function showLoginForm()
    {
        $this->rememberPreviousPage();

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request, GuestCartService $guestCart)
    {
        $credentials = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string|min:6',
        ]);

        // Service handles: phone format, rate limit, auth attempt, last_login_at update
        $result = $this->loginService->attemptLogin(
            $credentials['login'],
            $credentials['password'],
            $request->boolean('remember'),
        );

        if (! $result['success']) {
            return back()->withErrors(['message' => $result['message']]);
        }

        $request->session()->regenerate();

        $user = $result['user'];
        $guestCart->moveToAccount($user, (array) $request->input('guest_cart'));

        if ($user->can('access-admin')) {
            return to_route('admin.index');
        }

        return $this->redirectToPreviousPage(route('home'));
    }

    /*
    |--------------------------------------------------------------------------
    | Logout
    |--------------------------------------------------------------------------
    */

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
