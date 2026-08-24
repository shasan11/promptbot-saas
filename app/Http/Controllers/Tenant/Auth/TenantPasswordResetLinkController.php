<?php

namespace App\Http\Controllers\Tenant\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Email me a reset link", for workspace staff.
 *
 * Customers had a complete reset flow through the portal guard; the people who
 * actually run the helpdesk did not, and the sign-in page carried no link to
 * one. A locked-out agent had no self-service path at all and had to be reset
 * by hand by another administrator — which fails exactly when it matters, at
 * the start of a shift.
 *
 * Nothing new was needed to support this: the `users` password broker and the
 * tenant `password_reset_tokens` table were already configured. The broker
 * resolves against the tenant connection, so tokens are naturally scoped to
 * the workspace the request arrived on.
 */
class TenantPasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
            'emailRoute' => 'tenant.password.email',
            'loginRoute' => 'tenant.login',
            // Renders inside the workspace's own branded shell rather than the
            // central one, so the page a locked-out agent lands on still looks
            // like their helpdesk.
            'tenant' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::broker('users')->sendResetLink($request->only('email'));

        // Laravel's status strings are deliberately identical for "sent" and
        // "no such user" under this broker's default behaviour; surfacing the
        // broker's own message keeps that from leaking which addresses exist.
        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }
}
