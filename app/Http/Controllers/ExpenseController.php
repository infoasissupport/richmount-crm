<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ExpenseService;
use App\Services\ReceiptScannerService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    /** Rows per page in the Internal Transfers and Cash in Hand tables. */
    private const TABLE_ROWS_PER_PAGE = 10;

    public function __construct(
        protected ExpenseService $expenseService,
        protected ReportService $reportService
    ) {}

    /**
     * Display a listing of expenses, cash in hand, transfers, and payments.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authorize('viewAny', Expense::class);
        $user = $request->user();

        $tab = $request->get('tab', 'all');

        // 1. Expenses Query
        $expensesQuery = Expense::accessibleBy($user)
            ->with(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy'])
            ->when($tab === 'cash', fn ($q) => $q->where('type', 'cash'))
            ->when($tab === 'card', fn ($q) => $q->where('type', 'card'))
            ->when(in_array($tab, ['pending', 'approved', 'rejected']), fn ($q) => $q->where('status', $tab))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($sq) use ($term) {
                    $sq->where('expense_number', 'like', $term)
                        ->orWhere('vendor_name', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->latest('date')
            ->latest('id');

        $expenses = $expensesQuery->paginate(15);

        // 2. Cash in Hand by Engineer (full list for the transfer form and totals; the table pages through it below)
        $engineersQuery = User::where('role_name', 'engineer')
            ->when(! $user->all_branches && ! $user->isSuperAdmin() && ! $user->isAccountant(), fn ($q) => $q->where('id', $user->id))
            ->with('branch');
        $engineers = (clone $engineersQuery)->get();

        // Engineers who can receive a cash transfer: same branch unless the user sees every branch
        $transferRecipients = User::where('role_name', 'engineer')
            ->where('is_active', true)
            ->when(! $user->all_branches && ! $user->isSuperAdmin() && ! $user->isAccountant(), fn ($q) => $q->where('branch_id', $user->branch_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        // 3. Internal Transfers — those waiting for this user's approval always come first, however old
        $transfersAwaitingMyApproval = Transfer::with(['fromUser.branch', 'toUser.branch', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
            ->where('status', 'pending')
            ->where('to_user_id', $user->id)
            ->where(fn ($q) => $q->engineerToEngineer()->orWhere(fn ($q) => $q->cashAllocation()))
            ->oldest('date')
            ->get();

        // 4. Customer Payments
        $payments = InvoicePayment::with(['invoice.project', 'recordedBy'])
            ->latest('payment_date')
            ->take(10)
            ->get();

        // 5. KPIs
        $baseExpense = Expense::accessibleBy($user);
        $kpis = [
            'cash_in_hand' => $engineers->sum('cash_balance'),
            'cash_expense' => (clone $baseExpense)->where('type', 'cash')->where('status', 'approved')->sum('grand_total'),
            'card_expense' => (clone $baseExpense)->where('type', 'card')->where('status', 'approved')->sum('grand_total'),
            'transfers' => Transfer::accessibleBy($user)->where('status', 'approved')->sum('amount'),
        ];

        $branches = Branch::active()->get();
        $openProjects = Project::accessibleBy($user)->whereIn('status', ['open', 'inprogress'])->get();
        $vehicles = Vehicle::active()->orderBy('registration_number')->get();

        if ($request->wantsJson()) {
            $transfers = $transfersAwaitingMyApproval->concat(
                Transfer::accessibleBy($user)
                    ->with(['fromUser.branch', 'toUser.branch', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
                    ->whereNotIn('id', $transfersAwaitingMyApproval->pluck('id'))
                    ->latest('date')
                    ->latest('id')
                    ->take(15)
                    ->get()
            );

            return response()->json([
                'kpis' => $kpis,
                'expenses' => $expenses,
                'engineers' => $engineers,
                'transfers' => $transfers,
            ]);
        }

        // Tables on the page page through on their own parameters and jump back to their section.
        // Transfers waiting for this user's approval are listed first, then the rest newest first.
        $awaitingIds = $transfersAwaitingMyApproval->pluck('id')->map(fn ($id) => (int) $id);
        $transfers = Transfer::accessibleBy($user)
            ->with(['fromUser.branch', 'toUser.branch', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
            ->when($awaitingIds->isNotEmpty(), fn ($q) => $q->orderByRaw('CASE WHEN id IN ('.$awaitingIds->implode(',').') THEN 0 ELSE 1 END'))
            ->latest('date')
            ->latest('id')
            ->paginate(self::TABLE_ROWS_PER_PAGE, ['*'], 'transfers_page')
            ->withQueryString()
            ->fragment('transfersTable');

        $engineerBalances = $engineersQuery
            ->orderBy('name')
            ->paginate(self::TABLE_ROWS_PER_PAGE, ['*'], 'cash_page')
            ->withQueryString()
            ->fragment('cashTable');

        return view('expenses.index', compact(
            'expenses',
            'engineers',
            'engineerBalances',
            'transferRecipients',
            'transfersAwaitingMyApproval',
            'transfers',
            'payments',
            'kpis',
            'branches',
            'openProjects',
            'vehicles',
            'tab'
        ));
    }

    /**
     * Scan an uploaded receipt (or parse OCR text) and return extracted fields.
     */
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

    /**
     * Store new expense (with receipt upload).
     */
    public function store(StoreExpenseRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $decodedOcr = null;
        if (! empty($data['ocr_data']) && is_string($data['ocr_data'])) {
            $parsed = json_decode($data['ocr_data'], true);
            if (is_array($parsed)) {
                $decodedOcr = $parsed;
            }
        }

        if ($request->hasFile('receipt')) {
            $data['receipt_file'] = $request->file('receipt')->store('receipts', 'public');
            $data['ocr_data'] = array_merge($decodedOcr ?? [
                'merchant' => $data['vendor_name'] ?? 'Vendor',
                'amount' => $data['subtotal'],
            ], [
                'scanned_at' => now()->toIso8601String(),
            ]);
        } elseif ($decodedOcr !== null) {
            $data['ocr_data'] = $decodedOcr;
        } else {
            unset($data['ocr_data']);
        }

        $expense = $this->expenseService->createExpense($data, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Expense {$expense->expense_number} recorded successfully.",
                'expense' => $expense,
            ], 201);
        }

        return redirect()->back()->with('toast_success', "Expense {$expense->expense_number} recorded.");
    }

    /**
     * Update a pending expense (receipt is kept unless a new one is uploaded).
     */
    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $decodedOcr = null;
        if (! empty($data['ocr_data']) && is_string($data['ocr_data'])) {
            $parsed = json_decode($data['ocr_data'], true);
            if (is_array($parsed)) {
                $decodedOcr = $parsed;
            }
        }

        if ($request->hasFile('receipt')) {
            $data['receipt_file'] = $request->file('receipt')->store('receipts', 'public');
            $data['ocr_data'] = array_merge($decodedOcr ?? [
                'merchant' => $data['vendor_name'] ?? 'Vendor',
                'amount' => $data['subtotal'],
            ], [
                'scanned_at' => now()->toIso8601String(),
            ]);
        } elseif ($decodedOcr !== null) {
            $data['ocr_data'] = $decodedOcr;
        } else {
            unset($data['ocr_data']);
        }

        $expense = $this->expenseService->updateExpense($expense, $data, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Expense {$expense->expense_number} updated.",
                'expense' => $expense,
            ]);
        }

        return redirect()->back()->with('toast_success', "Expense {$expense->expense_number} updated.");
    }

    /**
     * Get Cash Ledger for an engineer (JSON).
     */
    public function ledger(User $user): JsonResponse
    {
        $ledger = $this->reportService->engineerCashLedger($user);

        return response()->json([
            'success' => true,
            'ledger' => $ledger,
        ]);
    }
}
