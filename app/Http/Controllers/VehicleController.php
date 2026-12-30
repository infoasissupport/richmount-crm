<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleRequest;
use App\Models\CompanyCard;
use App\Models\Vehicle;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VehicleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->isAccountant()), 403);

        $vehicles = Vehicle::orderBy('registration_number')->paginate(20);
        $companyCards = CompanyCard::orderBy('card_name')->get();

        return view('vehicles.index', compact('vehicles', 'companyCards'));
    }

    public function store(VehicleRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $validated['name'] = ($validated['name'] ?? '') ?: $validated['registration_number'];
        $validated['ownership'] = ($validated['ownership'] ?? null) ?: 'company';
        $vehicle = Vehicle::create($validated + [
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditService::log('created', $vehicle, "Added vehicle {$vehicle->registration_number}", null, $vehicle->toArray());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'vehicle' => $vehicle], 201);
        }

        return redirect()->route('vehicles.index')->with('toast_success', "Vehicle {$vehicle->registration_number} added.");
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $oldValues = $vehicle->toArray();
        $validated = $request->validated();
        $validated['name'] = ($validated['name'] ?? '') ?: $validated['registration_number'];
        $vehicle->update($validated + [
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditService::log('updated', $vehicle, "Updated vehicle {$vehicle->registration_number}", $oldValues, $vehicle->fresh()->toArray());

        return redirect()->route('vehicles.index')->with('toast_success', "Vehicle {$vehicle->registration_number} updated.");
    }

    public function destroy(Request $request, Vehicle $vehicle): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isSuperAdmin(), 403);

        $oldValues = $vehicle->toArray();
        $label = $vehicle->display_label;
        $vehicle->delete();

        AuditService::log('deleted', $vehicle, "Deleted vehicle {$label}", $oldValues, null);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Vehicle {$label} deleted.",
            ]);
        }

        return redirect()->route('vehicles.index')->with('toast_success', "Vehicle {$label} deleted.");
    }
}
