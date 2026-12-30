<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Http\Requests\VehicleRequest;
use App\Models\CompanyCard;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\AuditService;
use App\Services\ExpenseService;
use App\Services\ReceiptScannerService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseApiController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected ReportService $reportService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);
        $user = $request->user();
        $tab = $request->get('tab', 'all');

        $baseQuery = Expense::accessibleBy($user);

        $expenses = (clone $baseQuery)
            ->with(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy'])
            ->when(array_key_exists((string) $tab, Expense::PAYMENT_TYPES), fn ($q) => $q->where('type', $tab))
            ->when(in_array($tab, ['pending', 'approved', 'rejected', 'void'], true), fn ($q) => $q->where('status', $tab))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(fn ($sq) => $sq->where('expense_number', 'like', $term)
                    ->orWhere('vendor_name', 'like', $term)
                    ->orWhere('bill_number', 'like', $term)
                    ->orWhere('description', 'like', $term));
            })
            ->latest('date')
            ->latest('id')
            ->paginate((int) $request->get('per_page', 20));

        $engineers = User::whereIn('role_name', User::pettyCashRoleNames())
            ->when(! $user->isSuperAdmin() && ! $user->isAccountant(), fn ($q) => $q->where('id', $user->id))
            ->with('branch')
            ->get(['id', 'name', 'role_name', 'branch_id', 'cash_balance']);

        $isTransferLocked = $user->hasOverduePendingTransfer();
        $expenses->getCollection()->transform(function (Expense $expense) use ($user, $isTransferLocked) {
            $arr = $expense->toArray();
            $arr['can_edit'] = ! $isTransferLocked && $user->can('update', $expense);
            $arr['can_void'] = ! $isTransferLocked && $user->can('void', $expense);
            $arr['view_payload'] = $expense->viewPayload();
            $arr['edit_payload'] = $expense->editPayload();

            return $arr;
        });

        return response()->json([
            'success' => true,
            'kpis' => [
                'cash_in_hand' => (float) $engineers->sum('cash_balance'),
                'cash_expense' => (float) (clone $baseQuery)->where('type', 'cash')->where('status', 'approved')->sum('grand_total'),
                'card_expense' => (float) (clone $baseQuery)->where('type', 'card')->where('status', 'approved')->sum('grand_total'),
                'pending_count' => (int) (clone $baseQuery)->where('status', 'pending')->count(),
                'transfers' => (float) Transfer::accessibleBy($user)->where('status', 'approved')->sum('amount'),
            ],
            'data' => $expenses,
        ]);
    }

    public function meta(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);
        $user = $request->user();

        $projects = Project::accessibleBy($user)
            ->whereIn('status', ['open', 'inprogress'])
            ->orderBy('project_number')
            ->get(['id', 'project_number', 'name', 'branch_id']);

        $vehicles = Vehicle::active()
            ->orderBy('registration_number')
            ->get(['id', 'name', 'registration_number', 'ownership']);

        $cards = CompanyCard::active()
            ->orderBy('card_name')
            ->get()
            ->map(fn (CompanyCard $c) => [
                'id' => $c->id,
                'card_name' => $c->card_name,
                'last_four' => $c->last_four,
                'label' => $c->displayLabel(),
            ]);

        $recipients = User::whereIn('role_name', User::pettyCashRoleNames())
            ->where('is_active', true)
            ->when(! $user->all_branches && ! $user->isSuperAdmin() && ! $user->isAccountant(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderBy('name')
            ->get(['id', 'name', 'role_name', 'branch_id', 'cash_balance']);

        $vendors = $this->expenseService->vendorOptionsFor($user, $request->boolean('sync_vendors'))
            ->map(fn (Vendor $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'trn' => $v->trn,
                'address' => $v->address,
                'zoho_contact_id' => $v->zoho_contact_id,
                'label' => $v->displayLabel(),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'projects' => $projects,
            'vehicles' => $vehicles,
            'company_cards' => $cards,
            'transfer_recipients' => $recipients,
            'vendors' => $vendors,
        ]);
    }

    public function scanReceipt(Request $request, ReceiptScannerService $scanner): JsonResponse
    {
        $this->authorize('create', Expense::class);

        $validated = $request->validate([
            'receipt' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg,webp', 'max:20480'],
            'ocr_text' => ['nullable', 'string', 'max:50000'],
        ]);

        $result = $scanner->scan(
            $request->file('receipt'),
            $validated['ocr_text'] ?? null
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function store(StoreExpenseRequest $request): JsonResponse
    {
        $data = $request->validated();
        $decodedOcr = $this->decodeOcrData($data['ocr_data'] ?? null);

        if ($request->hasFile('receipt')) {
            $data['receipt_file'] = $request->file('receipt')->store('receipts', 'public');
            $data['ocr_data'] = array_merge($decodedOcr ?? [
                'merchant' => $data['vendor_name'] ?? 'Vendor',
                'amount' => $data['grand_total'] ?? $data['subtotal'] ?? 0,
            ], [
                'scanned_at' => now()->toIso8601String(),
            ]);
        } elseif ($decodedOcr !== null) {
            $data['ocr_data'] = $decodedOcr;
        } else {
            unset($data['ocr_data']);
        }

        $expense = $this->expenseService->createExpense($data, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Expense {$expense->expense_number} recorded successfully.",
            'expense' => $expense->load(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items']),
        ], 201);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): JsonResponse
    {
        $data = $request->validated();
        $decodedOcr = $this->decodeOcrData($data['ocr_data'] ?? null);

        if ($request->hasFile('receipt')) {
            $data['receipt_file'] = $request->file('receipt')->store('receipts', 'public');
            $data['ocr_data'] = array_merge($decodedOcr ?? [
                'merchant' => $data['vendor_name'] ?? 'Vendor',
                'amount' => $data['grand_total'] ?? $data['subtotal'] ?? 0,
            ], [
                'scanned_at' => now()->toIso8601String(),
            ]);
        } elseif ($decodedOcr !== null) {
            $data['ocr_data'] = $decodedOcr;
        } else {
            unset($data['ocr_data']);
        }

        $wasRejected = $expense->status === 'rejected';
        $updated = $this->expenseService->updateExpense($expense, $data, $request->user());
        $message = $wasRejected
            ? "Expense {$updated->expense_number} resubmitted for approval."
            : "Expense {$updated->expense_number} updated.";

        return response()->json([
            'success' => true,
            'message' => $message,
            'expense' => $updated->load(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items']),
        ]);
    }

    public function show(Expense $expense): JsonResponse
    {
        $this->authorize('view', $expense);

        $expense->load(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy']);

        return response()->json([
            'success' => true,
            'expense' => $expense,
            'can_void' => ! request()->user()->hasOverduePendingTransfer() && request()->user()->can('void', $expense),
            'view_payload' => $expense->viewPayload(),
            'edit_payload' => $expense->editPayload(),
        ]);
    }

    public function void(Request $request, Expense $expense): JsonResponse
    {
        $this->authorize('void', $expense);

        $voided = $this->expenseService->voidExpense($expense, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Expense {$voided->expense_number} voided.",
            'expense' => $voided->load(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy']),
        ]);
    }

    public function ledger(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);
        $user = $request->user();
        $ledger = $this->reportService->engineerCashLedger($user);

        return response()->json([
            'success' => true,
            'ledger' => $ledger,
        ]);
    }

    public function storeVehicle(VehicleRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['name'] = ($validated['name'] ?? '') ?: $validated['registration_number'];
        $validated['ownership'] = ($validated['ownership'] ?? null) ?: 'company';
        $vehicle = Vehicle::create($validated + [
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditService::log('created', $vehicle, "Added vehicle {$vehicle->registration_number}", null, $vehicle->toArray());

        return response()->json(['success' => true, 'vehicle' => $vehicle], 201);
    }

    public function storeCompanyCard(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperAdmin() && ! $user->isAccountant())) {
            abort(403);
        }

        $validated = $request->validate([
            'card_name' => ['required', 'string', 'max:100'],
            'last_four' => ['nullable', 'string', 'max:4', 'regex:/^\d{0,4}$/'],
        ]);

        $card = CompanyCard::create([
            'card_name' => trim($validated['card_name']),
            'last_four' => isset($validated['last_four']) && trim($validated['last_four']) !== ''
                ? trim($validated['last_four'])
                : null,
            'is_active' => true,
        ]);

        AuditService::log('created', $card, 'Added company card '.$card->displayLabel().'.', null, $card->toArray());

        return response()->json([
            'success' => true,
            'card' => [
                'id' => $card->id,
                'card_name' => $card->card_name,
                'last_four' => $card->last_four,
                'label' => $card->displayLabel(),
            ],
        ], 201);
    }

    public function destroyVehicle(Request $request, Vehicle $vehicle): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isSuperAdmin(), 403);

        $oldValues = $vehicle->toArray();
        $label = $vehicle->display_label;
        $vehicle->delete();

        AuditService::log('deleted', $vehicle, "Deleted vehicle {$label}", $oldValues, null);

        return response()->json([
            'success' => true,
            'message' => "Vehicle {$label} deleted.",
        ]);
    }

    public function destroyCompanyCard(Request $request, CompanyCard $companyCard): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isSuperAdmin(), 403);

        $oldValues = $companyCard->toArray();
        $label = $companyCard->displayLabel();
        $companyCard->delete();

        AuditService::log('deleted', $companyCard, 'Deleted company card '.$label.'.', $oldValues, null);

        return response()->json([
            'success' => true,
            'message' => "Company card {$label} deleted.",
        ]);
    }

    protected function decodeOcrData(mixed $raw): ?array
    {
        if (! empty($raw) && is_string($raw)) {
            $parsed = json_decode($raw, true);

            return is_array($parsed) ? $parsed : null;
        }

        return null;
    }
}
