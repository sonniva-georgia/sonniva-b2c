<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

trait ReturnsToPreviousPage
{
    protected function rememberPreviousPage(): void
    {
        $previous = url()->previous();

        if (Str::startsWith($previous, config('app.url')) && ! Str::contains($previous, ['/login', '/register', '/forgot-password'])) {
            session(['previous_page' => $previous]);
        }
    }

    protected function redirectToPreviousPage(string $default): RedirectResponse
    {
        return redirect()->intended(session()->pull('previous_page', $default));
    }
}
