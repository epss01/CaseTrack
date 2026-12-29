<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOwnPasswordRequest;
use App\Services\AccountCredentialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.passwords.change', [
            'forced' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(UpdateOwnPasswordRequest $request, AccountCredentialService $credentials): RedirectResponse
    {
        $credentials->changeOwnPassword(
            $request->user(),
            (string) $request->validated('password'),
            $request->session()->getId()
        );

        $request->session()->regenerate();

        return redirect()
            ->route('home')
            ->with('status', __('Password updated.'));
    }
}
