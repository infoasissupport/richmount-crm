<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Models\ZohoSyncLog;
use App\Services\ZohoService;
use App\Support\DateSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ZohoController extends Controller
{
    public function __construct(protected ZohoService $zohoService) {}

    /**
     * Display Zoho Books status, OAuth connection setup, live preview, and sync logs.
     */
    public function index(Request $request): View|JsonResponse|RedirectResponse
    {
        $this->authorize('viewAny', ZohoSyncLog::class);

        // Support OAuth callback directly on /zoho?code=... if Redirect URI points to /zoho
        if ($request->filled('code') && $request->user()?->can('sync', ZohoSyncLog::class)) {
            return $this->processOAuthCallback($request, route('zoho.index'));
        }

        $tab = $request->get('tab', 'all');
        $status = $this->zohoService->getConnectionStatus();
        $redirectUri = config('zoho.redirect_uri') ?: route('zoho.callback');

        $liveResource = $request->get('pull');
        $liveItems = [];
        $liveError = null;
        if ($liveResource && $status['connected'] && ! $status['is_mock']) {
            try {
                $liveItems = $this->zohoService->fetchLiveData($liveResource);
                if ($liveResource === 'expenses' && $pullSort = DateSort::direction('pull_sort', null)) {
                    $liveItems = DateSort::rows($liveItems, $pullSort);
                }
            } catch (\Throwable $e) {
                $liveError = $e->getMessage();
            }
        }

        $query = ZohoSyncLog::query()
            ->when($tab === 'failed', fn ($q) => $q->where('status', 'failed'))
            ->when($tab === 'queued', fn ($q) => $q->whereIn('status', ['queued', 'syncing']))
            ->when($tab === 'synced', fn ($q) => $q->where('status', 'synced'))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($sq) use ($term) {
                    $sq->where('reference', 'like', $term)
                        ->orWhere('entity_type', 'like', $term)
                        ->orWhere('action', 'like', $term)
                        ->orWhere('message', 'like', $term);
                });
            })
            ->orderBy('id', DateSort::direction('log_sort'));

        $logs = $query->paginate(15)->withQueryString();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'status' => $status,
                'logs' => $logs,
            ]);
        }

        return view('zoho.index', compact('status', 'logs', 'tab', 'redirectUri', 'liveResource', 'liveItems', 'liveError'));
    }

    /**
     * Redirect user to Zoho Books OAuth2 consent screen.
     */
    public function connect(Request $request): RedirectResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        $redirectUri = config('zoho.redirect_uri') ?: route('zoho.callback');

        try {
            $authUrl = $this->zohoService->getAuthorizationUrl(
                $redirectUri,
                $request->input('client_id'),
                $request->input('client_secret'),
                $request->input('accounts_server')
            );

            return redirect()->away($authUrl);
        } catch (\Throwable $e) {
            return redirect()->route('zoho.index')->with('toast_error', $e->getMessage());
        }
    }

    /**
     * Handle Zoho OAuth2 callback and persist tokens in database.
     */
    public function callback(Request $request): RedirectResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        if ($request->filled('error')) {
            return redirect()->route('zoho.index')->with('toast_error', 'Zoho authorization declined: '.$request->get('error'));
        }

        if (! $request->filled('code')) {
            return redirect()->route('zoho.index')->with('toast_error', 'Missing Zoho authorization code.');
        }

        return $this->processOAuthCallback($request, config('zoho.redirect_uri') ?: route('zoho.callback'));
    }

    protected function processOAuthCallback(Request $request, string $redirectUri): RedirectResponse
    {
        try {
            $conn = $this->zohoService->handleCallback(
                (string) $request->get('code'),
                $request->get('accounts-server'),
                $redirectUri,
                $request->user()
            );

            return redirect()->route('zoho.index')->with(
                'toast_success',
                'Connected to Zoho Books'.($conn->organization_name ? " ({$conn->organization_name})" : '').'.'
            );
        } catch (\Throwable $e) {
            return redirect()->route('zoho.index')->with('toast_error', $e->getMessage());
        }
    }

    /**
     * Switch active Zoho Books organization.
     */
    public function selectOrganization(Request $request): RedirectResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        $request->validate(['organization_id' => ['required', 'string']]);

        try {
            $this->zohoService->selectOrganization($request->input('organization_id'));

            return redirect()->route('zoho.index')->with('toast_success', 'Active Zoho Books organization updated.');
        } catch (\Throwable $e) {
            return redirect()->route('zoho.index')->with('toast_error', $e->getMessage());
        }
    }

    /**
     * Disconnect / reset Zoho OAuth tokens.
     */
    public function disconnect(): RedirectResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        $this->zohoService->disconnect();

        return redirect()->route('zoho.index')->with('toast_success', 'Disconnected from Zoho Books.');
    }

    /**
     * Trigger immediate synchronization of all pending/failed records.
     */
    public function syncNow(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        try {
            $syncedCount = $this->zohoService->syncAllPending();
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('toast_error', $e->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Zoho Books sync completed. {$syncedCount} item(s) processed.",
            ]);
        }

        return redirect()->back()->with('toast_success', "Zoho Books sync completed. {$syncedCount} item(s) processed.");
    }

    /**
     * Retry a specific failed sync log item.
     */
    public function retry(ZohoSyncLog $log, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('sync', ZohoSyncLog::class);

        $this->zohoService->retrySync($log);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Item {$log->reference} re-queued and synchronized with Zoho Books.",
            ]);
        }

        return redirect()->back()->with('toast_success', "Item {$log->reference} re-queued and synchronized.");
    }

    /**
     * Pull latest Vendor contacts from Zoho Books into the local vendor list.
     */
    public function syncVendors(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->can('expenses.approve') && ! $user->can('zoho.sync'))) {
            abort(403);
        }

        try {
            $count = $this->zohoService->pullVendorsFromZoho(true);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('toast_error', $e->getMessage());
        }

        $vendors = Vendor::orderBy('name')
            ->get(['id', 'name', 'trn', 'address', 'zoho_contact_id'])
            ->map(fn (Vendor $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'trn' => $v->trn,
                'address' => $v->address,
                'zoho_contact_id' => $v->zoho_contact_id,
                'label' => $v->displayLabel(),
            ])
            ->values();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'count' => $count,
                'message' => $count > 0
                    ? "Synced {$count} vendor(s) from Zoho Books."
                    : 'Vendor list is up to date with Zoho Books.',
                'vendors' => $vendors,
            ]);
        }

        return redirect()->back()->with('toast_success', "Synced {$count} vendor(s) from Zoho Books.");
    }
}
