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
use Illuminate\View\View;

class FinanceController extends Controller
{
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

        // 1. Pending Expense Approvals
        $pendingExpensesQuery = Expense::with(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items'])
            ->where('status', 'pending')
            ->latest('date');

        // 1b. Decided bills waiting for Accounts to confirm, and the most recently confirmed ones
        $awaitingVerificationQuery = Expense::with(['project', 'branch', 'user', 'approvedBy'])
            ->awaitingVerification()
            ->latest('approved_at');

        $verifiedExpensesQuery = Expense::with(['project', 'branch', 'user', 'approvedBy', 'verifiedBy'])
            ->verified()
            ->latest('verified_at');

        // 2. Transfers waiting for Accounts: company-float transfers to approve, and engineer-to-engineer
        //    transfers the receiver has accepted, to verify. Engineer-to-engineer transfers still with
        //    the receiving engineer are not shown here.
        $pendingTransfersQuery = Transfer::with(['fromUser.branch', 'toUser.branch', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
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
        $pendingExpenses = $pendingExpensesQuery
            ->paginate(self::CARDS_PER_PAGE, ['*'], 'pending_page')->withQueryString()->fragment('pendingExpensesTable');
        $awaitingVerificationExpenses = $awaitingVerificationQuery
            ->paginate(self::CARDS_PER_PAGE, ['*'], 'awaiting_page')->withQueryString()->fragment('pendingExpensesTable');
        $verifiedExpenses = $verifiedExpensesQuery
            ->paginate(self::CARDS_PER_PAGE, ['*'], 'confirmed_page')->withQueryString()->fragment('pendingExpensesTable');
        $pendingTransfers = $pendingTransfersQuery
            ->paginate(self::CARDS_PER_PAGE, ['*'], 'transfers_page')->withQueryString()->fragment('pendingTransfersTable');

        return view('finance.index', compact(
            'pendingExpenses',
            'awaitingVerificationExpenses',
            'verifiedExpenses',
            'pendingTransfers',
            'kpis',
            'branches',
            'openProjects',
            'vehicles'
        ));
    }

    /**
     * Approve Expense.
     */
    public function approveExpense(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $expense);

        $this->expenseService->approveExpense($expense, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Expense {$expense->expense_number} approved."]);
        }

        return redirect()->back()->with('toast_success', "Expense {$expense->expense_number} approved & cleared.");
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
     * Confirm and verify an approved or rejected bill.
     */
    public function verifyExpense(Expense $expense, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('verify', $expense);

        $this->expenseService->verifyExpense($expense, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Bill {$expense->expense_number} confirmed."]);
        }

        return redirect()->back()->with('toast_success', "Bill {$expense->expense_number} confirmed & verified.");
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
