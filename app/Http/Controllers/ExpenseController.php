<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Models\Branch;
use App\Models\CompanyCard;
use App\Models\Expense;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ExpenseService;
use App\Services\ReceiptScannerService;
use App\Services\ReportService;
use App\Support\DateSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    /** Rows per page in the Internal Transfers and Cash in Hand tables. */
    private const TABLE_ROWS_PER_PAGE = 10;

    /**
     * Status choices for the Internal Transfers filter, keyed by the transfer_status query value.
     *
     * @var array<string, string>
     */
    public const TRANSFER_STATUS_FILTERS = [
        'all' => 'All Transfers',
        'awaiting' => 'All Pending',
        'pending' => 'Pending',
        'receiver_approved' => 'Pending Accountant Verification',
        'approved' => 'Approved / Received',
        'rejected' => 'Rejected',
    ];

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

        // 1. Expense History (shown on Finance instead of here for accountants)
        $expenses = $this->expenseService->expenseHistory($user, $request->only(['tab', 'branch_id', 'search', 'period', 'expense_sort']));

        // 2. Cash in Hand by staff (Accountant & Super Admin see all petty cash holders; others see only themselves)
        $pettyCashRoles = User::pettyCashRoleNames();
        $engineersQuery = User::whereIn('role_name', $pettyCashRoles)
            ->when(! $user->isSuperAdmin() && ! $user->isAccountant(), fn ($q) => $q->where('id', $user->id))
            ->with('branch');
        $engineers = (clone $engineersQuery)->get();

        // Active staff with petty cash access who can receive a cash transfer (across all branches)
        $transferRecipients = User::whereIn('role_name', $pettyCashRoles)
            ->where('is_active', true)
            ->with('branch:id,name,short_name')
            ->orderBy('name')
            ->get(['id', 'name', 'role_name', 'branch_id']);

        // 3. Internal Transfers — those waiting for this user's approval always come first, however old
        $transfersAwaitingMyApproval = Transfer::with(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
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
        $companyCards = CompanyCard::active()->orderBy('card_name')->get();
        $vendors = $this->expenseService->vendorOptionsFor($user);

        if ($request->wantsJson()) {
            $transfers = $transfersAwaitingMyApproval->concat(
                Transfer::accessibleBy($user)
                    ->with(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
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
            ->with(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
            ->when($request->filled('transfer_search'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->query('transfer_search')).'%';
                $q->where(fn ($sq) => $sq->where('transfer_number', 'like', $term)
                    ->orWhere('notes', 'like', $term)
                    ->orWhereHas('fromUser', fn ($uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('toUser', fn ($uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('companyCard', fn ($cq) => $cq->where('card_name', 'like', $term)->orWhere('last_four', 'like', $term)));
            })
            ->when(
                $request->query('transfer_status', 'all') !== 'all' && array_key_exists((string) $request->query('transfer_status'), self::TRANSFER_STATUS_FILTERS),
                fn ($q) => $request->query('transfer_status') === 'awaiting'
                    ? $q->awaitingApproval()
                    : $q->where('status', $request->query('transfer_status'))
            )
            ->when($awaitingIds->isNotEmpty(), fn ($q) => $q->orderByRaw('CASE WHEN id IN ('.$awaitingIds->implode(',').') THEN 0 ELSE 1 END'))
            ->orderBy('date', DateSort::direction('transfer_sort'))
            ->orderBy('id', DateSort::direction('transfer_sort'))
            ->paginate(self::TABLE_ROWS_PER_PAGE, ['*'], 'transfers_page')
            ->withQueryString()
            ->fragment('transfersTable');

        $engineerBalances = $engineersQuery
            ->when($request->filled('cash_search'), function ($q) use ($request, $user) {
                $term = '%'.trim((string) $request->query('cash_search')).'%';
                $q->where(fn ($sq) => $sq->where('name', 'like', $term)
                    ->when(! $user->isEngineer(), fn ($zq) => $zq->orWhere('zoho_petty_cash_account_id', 'like', $term)));
            })
            ->when($request->filled('cash_branch'), fn ($q) => $q->where('branch_id', $request->query('cash_branch')))
            ->orderBy('name')
            ->paginate(self::TABLE_ROWS_PER_PAGE, ['*'], 'cash_page')
            ->withQueryString()
            ->fragment('cashTable');

        /** Accountants and super admins review expense bills on this page instead of on Finance. */
        $billQueues = $user->usesAccountantFinanceLayout() ? $this->expenseService->paginatedBillQueues($request->query('bill_search'), $request->query('bill_status')) : [];

        return view('expenses.index', $billQueues + compact(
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
            'companyCards',
            'vendors',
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
        $expense = $this->expenseService->updateExpense($expense, $data, $request->user());
        $message = $wasRejected
            ? "Expense {$expense->expense_number} resubmitted for approval."
            : "Expense {$expense->expense_number} updated.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'expense' => $expense,
            ]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Void a rejected expense instead of resubmitting it.
     */
    public function void(Request $request, Expense $expense): RedirectResponse|JsonResponse
    {
        $this->authorize('void', $expense);

        $voided = $this->expenseService->voidExpense($expense, $request->user());
        $message = "Expense {$voided->expense_number} voided.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'expense' => $voided,
            ]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Get Cash Ledger for an engineer (JSON).
     */
    public function ledger(User $user): JsonResponse
    {
        $authUser = request()->user();
        if (! $authUser->isSuperAdmin() && ! $authUser->isAccountant() && $authUser->id !== $user->id) {
            abort(403);
        }

        $ledger = $this->reportService->engineerCashLedger($user);

        return response()->json([
            'success' => true,
            'ledger' => $ledger,
        ]);
    }
}
