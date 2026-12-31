<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the user profile.
     */
    public function edit(): View
    {
        $user = Auth::user()->load('branch');
        $permissions = $user->getAllPermissions();
        $impersonatorId = session('impersonator_super_admin_id');
        $impersonatorAdmin = $impersonatorId ? User::where('is_active', true)->find($impersonatorId) : null;
        if ($impersonatorAdmin && ! $impersonatorAdmin->isSuperAdmin()) {
            $impersonatorAdmin = null;
        }
        $demoUsers = $user->isSuperAdmin()
            ? User::with('branch')
                ->where('is_active', true)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$user->id])
                ->orderBy('name')
                ->get()
            : collect();

        return view('profile.index', compact('user', 'permissions', 'demoUsers', 'impersonatorAdmin'));
    }

    /**
     * Update basic user details.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $old = $user->only(['name', 'phone']);
        $user->update($validated);

        AuditService::log('updated', $user, 'Updated profile details', $old, $validated);

        return redirect()->route('profile.edit')->with('toast_success', 'Profile details updated.');
    }

    /**
     * Save a new profile picture, replacing the old one.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'], // 2 MB
        ]);

        $oldPath = $user->photo_path;
        $user->update(['photo_path' => $request->file('photo')->store('profile_photos', 'public')]);
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        AuditService::log('updated', $user, 'Updated profile picture');

        return redirect()->route('profile.edit')->with('toast_success', 'Profile picture updated.');
    }

    /**
     * Remove the profile picture; the initials are shown again.
     */
    public function destroyPhoto(): RedirectResponse
    {
        $user = Auth::user();

        if ($user->photo_path) {
            $oldPath = $user->photo_path;
            $user->update(['photo_path' => null]);
            Storage::disk('public')->delete($oldPath);

            AuditService::log('updated', $user, 'Removed profile picture');
        }

        return redirect()->route('profile.edit')->with('toast_success', 'Profile picture removed.');
    }

    /**
     * Update the user password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        AuditService::log('password_reset', $user, 'User changed account password');

        return redirect()->route('profile.edit')->with('toast_success', 'Password updated successfully.');
    }
}
