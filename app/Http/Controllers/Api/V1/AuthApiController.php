<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthApiController extends Controller
{
    /**
     * Authenticate mobile client and issue a Sanctum token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with('branch')->where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'account_locked' => true,
                'message' => EnsureUserIsActive::LOCKED_MESSAGE,
            ], 403);
        }

        $device = $request->header('User-Agent', 'Flutter-Mobile-App');
        $token = $user->createToken($device)->plainTextToken;

        AuditService::log('api_login', $user, 'API login from device: ' . substr($device, 0, 50), null, null, $user->id);

        return response()->json([
            'success' => true,
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->serializeUser($user),
        ]);
    }

    /**
     * Get authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('branch');

        return response()->json([
            'success' => true,
            'user' => $this->serializeUser($user),
        ]);
    }

    /**
     * Update authenticated user's basic profile details.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $old = $user->only(['name', 'phone']);
        $user->update($validated);
        AuditService::log('updated', $user, 'Updated profile via mobile API', $old, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Profile details updated.',
            'user' => $this->serializeUser($user->fresh()->load('branch')),
        ]);
    }

    /**
     * Update authenticated user's password.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::defaults(), 'confirmed'],
        ]);

        $user->update(['password' => Hash::make($validated['password'])]);
        AuditService::log('password_reset', $user, 'Changed account password via mobile API');

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeUser(User $user): array
    {
        $overdue = $user->overduePendingTransfers();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role_name,
            'role_label' => $user->role_label,
            'engineer_code' => $user->engineer_code,
            'branch_id' => $user->branch_id,
            'branch' => $user->branch ? [
                'id' => $user->branch->id,
                'name' => $user->branch->name,
                'code' => $user->branch->code,
            ] : null,
            'all_branches' => (bool) $user->all_branches,
            'cash_balance' => (float) $user->cash_balance,
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'transfer_lock' => [
                'locked' => $overdue->isNotEmpty(),
                'count' => $overdue->count(),
                'transfer_numbers' => $overdue->pluck('transfer_number')->values()->all(),
                'message' => $overdue->isNotEmpty()
                    ? 'Other actions are locked because pending internal transfer (' . $overdue->pluck('transfer_number')->implode(', ') . ') was not accepted within 24 hours. Approve or reject it in Expenses -> Transfers to unlock.'
                    : null,
            ],
        ];
    }

    /**
     * Revoke current mobile device token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $user->currentAccessToken()->delete();
            AuditService::log('api_logout', $user, 'API session terminated', null, null, $user->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }
}
