<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    /**
     * Show the login screen.
     */
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $canRegisterSuperAdmin = ! User::where('role_name', 'super_admin')->exists();

        return view('auth.login', compact('canRegisterSuperAdmin'));
    }

    /**
     * Process authentication request.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $user = Auth::user();

            if (! $user->is_active) {
                Auth::logout();

                return back()
                    ->withInput($request->only('email', 'remember'))
                    ->withErrors(['email' => EnsureUserIsActive::LOCKED_MESSAGE]);
            }

            $request->session()->regenerate();

            AuditService::log('login', $user, 'User signed in successfully', null, null, $user->id);

            $this->forgetInaccessibleIntendedPage($user);

            return redirect()->intended(route('dashboard'))
                ->with('toast_success', 'Welcome back, '.$user->name);
        }

        return back()
            ->withInput($request->only('email', 'remember'))
            ->withErrors(['email' => 'These credentials do not match our records.']);
    }

    /**
     * After signing in, go to the Dashboard instead of a leads or quotations page the user cannot open
     * (e.g. the page another user type was on when the session expired).
     */
    private function forgetInaccessibleIntendedPage(User $user): void
    {
        $path = (string) parse_url((string) session('url.intended'), PHP_URL_PATH);

        foreach (['leads' => 'leads.view', 'quotations' => 'quotes.view'] as $section => $permission) {
            if (preg_match('#/'.$section.'(/|$)#', $path) && ! $user->can($permission)) {
                session()->forget('url.intended');
            }
        }
    }

    /**
     * Fast demo switcher (for reviewing roles in pairing/demo sessions).
     */
    public function switchUser(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $impersonatorId = session('impersonator_super_admin_id');
        $impersonator = $impersonatorId ? User::where('is_active', true)->find($impersonatorId) : null;

        abort_unless($actor?->isSuperAdmin() || $impersonator?->isSuperAdmin(), 403);

        $request->validate(['user_id' => 'required|exists:users,id']);

        $originAdminId = $actor->isSuperAdmin() ? $actor->id : $impersonator->id;
        $user = User::findOrFail($request->user_id);

        if (! $user->is_active) {
            return redirect()->back()->with('toast_error', "Cannot switch to {$user->name}: account is locked.");
        }

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->id === $originAdminId) {
            $request->session()->forget('impersonator_super_admin_id');
        } else {
            $request->session()->put('impersonator_super_admin_id', $originAdminId);
        }

        AuditService::log('switch_user', $user, 'Switched to demo role: '.$user->role_name, null, null, $user->id);

        $message = 'Switched to '.$user->name.' ('.$user->role_label.')';

        // The switcher can be triggered from /settings or /users; redirect to Dashboard if the target role lacks access there.
        $previousPath = (string) parse_url(url()->previous(), PHP_URL_PATH);
        if (
            (! $user->isSuperAdmin() && str_starts_with($previousPath, '/users'))
            || (! $user->can('settings.view') && ! $user->isSuperAdmin())
        ) {
            return redirect()->route('dashboard')->with('toast_info', $message);
        }

        return redirect()->back()->with('toast_info', $message);
    }

    /**
     * Switch back to the original Super Admin account after previewing another user.
     */
    public function switchBackToAdmin(Request $request): RedirectResponse
    {
        $adminId = session('impersonator_super_admin_id');
        $admin = $adminId ? User::where('is_active', true)->find($adminId) : null;

        abort_unless($admin && $admin->isSuperAdmin(), 403);

        Auth::login($admin);
        $request->session()->forget('impersonator_super_admin_id');
        $request->session()->regenerate();

        AuditService::log('switch_user', $admin, 'Returned to Super Admin: '.$admin->name, null, null, $admin->id);

        return redirect()->back()->with('toast_info', 'Returned to '.$admin->name.' ('.$admin->role_label.')');
    }

    /**
     * Destroy user session.
     */
    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            AuditService::log('logout', $user, 'User signed out', null, null, $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('toast_info', 'You have been signed out.');
    }
}
