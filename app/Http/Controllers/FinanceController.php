<?php

namespace App\Http\Controllers;

use App\Http\Requests\Transfer\AdjustTransferRequest;
use App\Http\Requests\Transfer\VerifyTransferRequest;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\Vehicle;
use App\Services\ExpenseService;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FinanceController extends Controller
{
    /**
     * Status choices for the Pending Internal Transfers filter, keyed by the pending_transfer_status query value.
     *
     * @var array<string, string>
     */
    public const PENDING_TRANSFER_STATUS_FILTERS = [
        'all' => 'All Pending',
        'pending' => 'Pending',
        Transfer::STATUS_RECEIVER_APPROVED => 'Pending Accountant Verification',
    ];

    /** Cards shown per page in each Finance list (expense bill tabs, pending transfers). */
    private const CARDS_PER_PAGE = 3;

    public function __construct(
        protected ExpenseService $expenseService,
        protected TransferService $transferService
    ) {}

    /**
     * Display Finance Approval Feed & Center.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('transactions.view') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized access to Finance Approval Center.');
        }

        // 1. Expense bills: pending approval, awaiting confirmation, confirmed
        [
            'pending' => $pendingExpensesQuery,
            'awaiting' => $awaitingVerificationQuery,
            'confirmed' => $verifiedExpensesQuery,
        ] = $this->expenseService->billQueueQueries();

        // 2. Transfers waiting for Accounts: company-float transfers to approve, and engineer-to-engineer
        //    transfers the receiver has accepted, to verify. Engineer-to-engineer transfers still with
        //    the receiving engineer are not shown here.
        $pendingTransfersQuery = Transfer::with(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
            ->where(fn ($q) => $q->where('status', Transfer::STATUS_RECEIVER_APPROVED)
                ->orWhere(fn ($q) => $q->where('status', 'pending')->approvedByAccounts()))
            ->latest('date');

        // 3. Financial KPIs
        $kpis = [
            'pending_approvals' => (clone $pendingExpensesQuery)->count() + (clone $pendingTransfersQuery)->count(),
            'total_expenses' => Expense::where('status', 'approved')->sum('grand_total'),
            'total_invoiced' => Invoice::whereNotIn('status', ['draft', 'void'])->sum('grand_total'),
            'awaiting_activation' => Project::where('status', 'popending')->count(),
        ];

        $branches = Branch::active()->get();

        // Options for the Edit Expense popup
        $openProjects = Project::accessibleBy($user)->whereIn('status', ['open', 'inprogress'])->get();
        $vehicles = Vehicle::active()->orderBy('registration_number')->get();
        $vendors = $this->expenseService->vendorOptionsFor($user);

        if ($request->wantsJson()) {
            return response()->json([
                'kpis' => $kpis,
                'pending_expenses' => $pendingExpensesQuery->get(),
                'awaiting_verification_expenses' => $awaitingVerificationQuery->get(),
                'verified_expenses' => $verifiedExpensesQuery->take(100)->get(),
                'pending_transfers' => $pendingTransfersQuery->get(),
                'invoices' => Invoice::with(['project', 'branch'])
                    ->latest('invoice_date')
                    ->take(15)
                    ->get(),
            ]);
        }

        // Card lists on the page: each paginates on its own page parameter and jumps back to its section
        // accountants work the Expense Bills on the Expenses page instead
        // Accountants approve bills on the Expenses page and keep the expense history here instead.
        $accountantSections = $user->usesAccountantFinanceLayout()
            ? [
                'expenses' => $this->expenseService->expenseHistory($user, $request->only(['tab', 'branch_id', 'search', 'period', 'expense_sort'])),
                'tab' => $request->get('tab', 'all'),
            ]
            : $this->expenseService->paginatedBillQueues($request->query('bill_search'), $request->query('bill_status'));
        // the Pending Internal Transfers card's own search and status filter (the KPI above counts them all)
        $pendingTransferSearch = trim((string) $request->query('pending_transfer_search'));
        $pendingTransferStatus = (string) $request->query('pending_transfer_status', 'all');
        $pendingTransfers = $pendingTransfersQuery
            ->when($pendingTransferSearch !== '', function ($q) use ($pendingTransferSearch) {
                $term = '%'.$pendingTransferSearch.'%';
                $q->where(fn ($sq) => $sq->where('transfer_number', 'like', $term)
                    ->orWhere('notes', 'like', $term)
                    ->orWhereHas('fromUser', fn ($uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('toUser', fn ($uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('companyCard', fn ($cq) => $cq->where('card_name', 'like', $term)->orWhere('last_four', 'like', $term)));
            })
            ->when(array_key_exists($pendingTransferStatus, self::PENDING_TRANSFER_STATUS_FILTERS) && $pendingTransferStatus !== 'all',
                fn ($q) => $q->where('status', $pendingTransferStatus))
            ->paginate(self::CARDS_PER_PAGE, ['*'], 'transfers_page')->withQueryString()->fragment('pendingTransfersTable');

        return view('finance.index', $accountantSections + compact(
            'pendingTransfers',
            'kpis',
            'branches',
            'openProjects',
            'vehicles',
            'vendors'
        ));
    }

    /**
     * Approve Expense.
     */
    public function approveExpense(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $expense);

        $validated = $request->validate([
            'vendor_id' => [
                Rule::prohibitedIf(fn () => $request->boolean('create_vendor')),
                'nullable',
                'integer',
                Rule::exists('vendors', 'id'),
            ],
            'create_vendor' => ['nullable', 'boolean'],
            'vendor_name' => [
                'nullable',
                'string',
                'max:150',
                Rule::when($request->boolean('create_vendor'), ['required', Rule::unique('vendors', 'name')]),
            ],
            'vendor_trn' => ['nullable', 'string', 'max:50'],
            'vendor_address' => ['nullable', 'string', 'max:500'],
        ], [
            'vendor_name.required' => "Enter the new vendor's name.",
            'vendor_name.unique' => 'This vendor is already in the vendor list. Select it from the list instead.',
        ]);

        $expense = $this->expenseService->assignVendorForApproval($expense, $validated, $request->user());
        $this->expenseService->approveExpense($expense, $request->user());

        // "Approve" on a pending bill: the physical bill is in hand and correct, so verify it in the same step.
        // "Confirm & Verify" (no verify_bill) approves only; the bill then waits in Confirmed (Awaiting Bills).
        if ($request->boolean('verify_bill')) {
            $this->authorize('verify', $expense->refresh());
            $this->expenseService->verifyExpense($expense, $request->user());
            $message = "Expense {$expense->expense_number} approved & bill received.";
        } else {
            $message = "Expense {$expense->expense_number} confirmed, awaiting physical bill.";
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Reject Expense.
     */
    public function rejectExpense(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $expense);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->expenseService->rejectExpense($expense, $request->reason, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Expense {$expense->expense_number} rejected."]);
        }

        return redirect()->back()->with('toast_info', "Expense {$expense->expense_number} rejected.");
    }

    /**
     * Attach the scanned physical bill to an expense.
     */
    public function attachPhysicalBill(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('attachPhysicalBill', $expense);

        $request->validate([
            'physical_bill' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,webp', 'max:20480'],
        ]);

        $this->expenseService->attachPhysicalBill($expense, $request->file('physical_bill'));

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Physical bill attached to {$expense->expense_number}."]);
        }

        return redirect()->back()->with('toast_success', "Physical bill attached to {$expense->expense_number}.");
    }

    /**
     * Confirm and verify the bill of an approved expense.
     */
    public function verifyExpense(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('verify', $expense);

        $this->expenseService->verifyExpense($expense, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Expense {$expense->expense_number} approved & bill received."]);
        }

        return redirect()->back()->with('toast_success', "Expense {$expense->expense_number} approved & bill received.");
    }

    /**
     * Accountant verification, optional amount correction and final approval of an engineer-to-engineer transfer.
     */
    public function verifyTransfer(Transfer $transfer, VerifyTransferRequest $request): RedirectResponse|JsonResponse
    {
        $this->transferService->verifyTransfer(
            $transfer,
            $request->user(),
            (float) $request->validated('amount'),
            $request->validated('correction_reason'),
            $request->validated('verification_remarks'),
        );

        $message = "Transfer {$transfer->transfer_number} verified & final approved for AED ".number_format((float) $transfer->amount, 2).'.';

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Accountant adjustment of an approved transfer: moves only the difference and keeps the history.
     */
    public function adjustTransfer(Transfer $transfer, AdjustTransferRequest $request): RedirectResponse|JsonResponse
    {
        $previousAmount = (float) $transfer->amount;

        $this->transferService->adjustTransfer(
            $transfer,
            $request->user(),
            (float) $request->validated('amount'),
            $request->validated('adjustment_reason'),
        );

        $message = sprintf(
            'Transfer %s adjusted from AED %s to AED %s.',
            $transfer->transfer_number,
            number_format($previousAmount, 2),
            number_format((float) $transfer->amount, 2)
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Approve Transfer.
     */
    public function approveTransfer(Transfer $transfer, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $transfer);

        $request->validate(['remarks' => ['nullable', 'string', 'max:500']]);
        $this->transferService->approveTransfer($transfer, $request->user(), $request->input('remarks'));

        $message = $transfer->status === Transfer::STATUS_RECEIVER_APPROVED
            ? "Transfer {$transfer->transfer_number} approved and sent to the Accountant for verification."
            : "Transfer {$transfer->transfer_number} approved & cash balance credited.";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('toast_success', $message);
    }

    /**
     * Reject Transfer.
     */
    public function rejectTransfer(Transfer $transfer, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('reject', $transfer);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transferService->rejectTransfer($transfer, $request->reason, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Transfer {$transfer->transfer_number} rejected."]);
        }

        return redirect()->back()->with('toast_info', "Transfer {$transfer->transfer_number} rejected.");
    }
}
