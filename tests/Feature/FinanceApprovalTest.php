<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_accountant_can_view_finance_approval_feed(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $response = $this->get('/finance');
        $response->assertOk();
        $response->assertViewHas(['pendingTransfers', 'kpis']);
        $response->assertViewMissing('pendingExpenses');
        $response->assertDontSee('id="pendingExpensesTable"', false);
    }

    public function test_accountant_reviews_expense_bills_but_not_expense_history_on_the_expenses_page(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();

        $this->actingAs($accountant)->get('/expenses')
            ->assertOk()
            ->assertViewHas(['pendingExpenses', 'awaitingVerificationExpenses', 'verifiedExpenses'])
            ->assertSee('id="pendingExpensesTable"', false)
            ->assertDontSee('id="expensesTable"', false);
    }

    public function test_accountant_sees_expense_history_on_finance_with_search(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        [$wanted, $other] = Expense::orderBy('id')->take(2)->get()->all();

        $this->actingAs($accountant)->get('/finance')
            ->assertOk()
            ->assertSee('id="expensesTable"', false)
            ->assertViewHas('expenses', fn ($expenses) => $expenses->total() === Expense::count());

        $this->actingAs($accountant)->get('/finance?search='.$wanted->expense_number)
            ->assertOk()
            ->assertViewHas('expenses', fn ($expenses) => $expenses->contains($wanted) && ! $expenses->contains($other));
    }

    public function test_super_admin_shares_the_accountant_layout_bills_on_expenses_and_history_on_finance(): void
    {
        $admin = User::where('role_name', 'super_admin')->first();

        $this->actingAs($admin)->get('/expenses')
            ->assertOk()
            ->assertViewHas('pendingExpenses')
            ->assertSee('id="pendingExpensesTable"', false)
            ->assertDontSee('id="expensesTable"', false);

        $this->actingAs($admin)->get('/finance')
            ->assertOk()
            ->assertViewMissing('pendingExpenses')
            ->assertDontSee('id="pendingExpensesTable"', false)
            ->assertSee('id="expensesTable"', false);
    }

    public function test_accountant_can_approve_cash_expense_and_debit_engineer_cash(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingCashExpense = Expense::where('status', 'pending')
            ->where('type', 'cash')
            ->first();

        $this->assertNotNull($pendingCashExpense);
        $engineer = $pendingCashExpense->user;
        $initialBalance = (float) $engineer->cash_balance;
        $expenseAmount = (float) $pendingCashExpense->grand_total;

        $response = $this->post("/finance/expenses/{$pendingCashExpense->id}/approve");
        $response->assertRedirect();

        $pendingCashExpense->refresh();
        $this->assertEquals('approved', $pendingCashExpense->status);
        $this->assertEquals($accountant->id, $pendingCashExpense->approved_by_id);

        $engineer->refresh();
        $this->assertEquals($initialBalance - $expenseAmount, (float) $engineer->cash_balance);
    }

    public function test_accountant_can_reject_expense_with_mandatory_reason(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingExpense = Expense::where('status', 'pending')->first();
        $this->assertNotNull($pendingExpense);

        $response = $this->post("/finance/expenses/{$pendingExpense->id}/reject", [
            'reason' => 'Receipt is illegible. Please re-upload high-resolution photo.',
        ]);
        $response->assertRedirect();

        $pendingExpense->refresh();
        $this->assertEquals('rejected', $pendingExpense->status);
        $this->assertEquals('Receipt is illegible. Please re-upload high-resolution photo.', $pendingExpense->rejection_reason);
    }

    public function test_accountant_can_approve_engineer_top_up_request_and_credit_engineer_cash(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer)->post('/transfers', [
            'to_user_id' => $engineer->id,
            'amount' => 1200,
            'payment_method' => 'cash',
            'notes' => 'Top-up request',
        ])->assertSessionHasNoErrors();

        $pendingTransfer = Transfer::where('notes', 'Top-up request')->firstOrFail();
        $initialBalance = (float) $engineer->fresh()->cash_balance;

        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant)->post("/finance/transfers/{$pendingTransfer->id}/approve")->assertRedirect();

        $pendingTransfer->refresh();
        $this->assertEquals('approved', $pendingTransfer->status);
        $this->assertEquals($accountant->id, $pendingTransfer->approved_by_id);
        $this->assertEquals($initialBalance + 1200, (float) $engineer->fresh()->cash_balance);
    }

    public function test_accountant_can_edit_submitted_transfer_before_approval(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingTransfer = Transfer::where('status', 'pending')->first();
        $this->assertNotNull($pendingTransfer);

        $response = $this->put("/transfers/{$pendingTransfer->id}", [
            'amount' => 1950.00,
            'payment_method' => 'bank_transfer',
            'notes' => 'Adjusted amount per monthly branch budget ceiling.',
        ]);
        $response->assertRedirect();

        $pendingTransfer->refresh();
        $this->assertEquals(1950.00, (float) $pendingTransfer->amount);
        $this->assertEquals('Adjusted amount per monthly branch budget ceiling.', $pendingTransfer->notes);
    }

    public function test_accountant_can_attach_physical_bill_to_pending_expense(): void
    {
        Storage::fake('public');
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingExpense = Expense::where('status', 'pending')->first();

        $response = $this->post(route('finance.expenses.physical-bill', $pendingExpense), [
            'physical_bill' => UploadedFile::fake()->create('bill.pdf', 200, 'application/pdf'),
        ]);
        $response->assertRedirect();

        $pendingExpense->refresh();
        $this->assertNotNull($pendingExpense->physical_bill_file);
        Storage::disk('public')->assertExists($pendingExpense->physical_bill_file);
    }

    public function test_physical_bill_upload_rejects_non_document_files(): void
    {
        Storage::fake('public');
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingExpense = Expense::where('status', 'pending')->first();

        $response = $this->post(route('finance.expenses.physical-bill', $pendingExpense), [
            'physical_bill' => UploadedFile::fake()->create('script.exe', 10),
        ]);
        $response->assertSessionHasErrors('physical_bill');
        $this->assertNull($pendingExpense->fresh()->physical_bill_file);
    }

    public function test_rejected_bill_leaves_the_bill_tabs_and_cannot_be_confirmed(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $expense = Expense::where('status', 'pending')->first();
        $this->post(route('finance.expenses.reject', $expense), ['reason' => 'Duplicate bill.']);

        $this->get('/expenses')
            ->assertViewHas('pendingExpenses', fn ($bills) => ! $bills->contains($expense))
            ->assertViewHas('awaitingVerificationExpenses', fn ($bills) => ! $bills->contains($expense))
            ->assertViewHas('verifiedExpenses', fn ($bills) => ! $bills->contains($expense));

        $this->post(route('finance.expenses.verify', $expense))->assertForbidden();
        $this->assertNull($expense->fresh()->verified_at);

        // still listed in the accountant's expense history
        $this->get(route('finance.index', ['tab' => 'rejected']))
            ->assertOk()
            ->assertViewHas('expenses', fn ($rows) => $rows->contains($expense));
    }

    public function test_approve_with_bill_in_hand_moves_it_straight_to_bills_received(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = Expense::where('status', 'pending')->first();

        $this->actingAs($accountant)
            ->post(route('finance.expenses.approve', $expense), ['verify_bill' => 1])
            ->assertRedirect()
            ->assertSessionHas('toast_success', "Expense {$expense->expense_number} approved & bill received.");

        $expense->refresh();
        $this->assertEquals('approved', $expense->status);
        $this->assertEquals($accountant->id, $expense->verified_by_id);

        $this->get('/expenses')
            ->assertViewHas('awaitingVerificationExpenses', fn ($bills) => ! $bills->contains($expense))
            ->assertViewHas('verifiedExpenses', fn ($bills) => $bills->contains($expense));
    }

    public function test_confirm_with_late_bill_leaves_it_awaiting_bills(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = Expense::where('status', 'pending')->first();

        $this->actingAs($accountant)->post(route('finance.expenses.approve', $expense))->assertRedirect();

        $this->assertNull($expense->refresh()->verified_at);
    }

    public function test_approving_bill_awaiting_physical_copy_moves_it_to_bills_received(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = Expense::where('status', 'pending')->first();
        $this->actingAs($accountant)->post(route('finance.expenses.approve', $expense));

        $this->get('/expenses')->assertSee('data-confirm-title="Approve expense?"', false);

        $this->post(route('finance.expenses.verify', $expense))
            ->assertRedirect()
            ->assertSessionHas('toast_success', "Expense {$expense->expense_number} approved & bill received.");

        $this->get('/expenses')
            ->assertViewHas('awaitingVerificationExpenses', fn ($bills) => ! $bills->contains($expense))
            ->assertViewHas('verifiedExpenses', fn ($bills) => $bills->contains($expense));
    }

    public function test_expense_bills_search_narrows_every_tab(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        [$wanted, $other] = Expense::where('status', 'pending')->orderBy('id')->take(2)->get()->all();

        $this->actingAs($accountant)->get('/expenses?bill_search='.$wanted->expense_number)
            ->assertOk()
            ->assertViewHas('pendingExpenses', fn ($bills) => $bills->contains($wanted) && ! $bills->contains($other))
            ->assertViewHas('awaitingVerificationExpenses', fn ($bills) => $bills->isEmpty())
            ->assertViewHas('verifiedExpenses', fn ($bills) => $bills->isEmpty());
    }

    public function test_expense_bills_status_filter_narrows_every_tab(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = Expense::where('status', 'pending')->first();
        $this->actingAs($accountant)->post(route('finance.expenses.approve', $expense));

        $this->get('/expenses?bill_status=approved')
            ->assertOk()
            ->assertViewHas('pendingExpenses', fn ($bills) => $bills->isEmpty())
            ->assertViewHas('awaitingVerificationExpenses', fn ($bills) => $bills->contains($expense)
                && $bills->every(fn ($bill) => $bill->status === 'approved'));
    }

    public function test_pending_or_already_confirmed_bills_cannot_be_confirmed(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $pendingExpense = Expense::where('status', 'pending')->first();
        $this->post(route('finance.expenses.verify', $pendingExpense))->assertForbidden();

        $this->post(route('finance.expenses.approve', $pendingExpense));
        $this->post(route('finance.expenses.verify', $pendingExpense))->assertRedirect();
        $this->post(route('finance.expenses.verify', $pendingExpense))->assertForbidden();
    }

    public function test_engineer_cannot_attach_physical_bill_or_confirm_bills(): void
    {
        Storage::fake('public');
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $expense = Expense::where('status', 'pending')->first();
        $expense->update(['status' => 'approved', 'approved_at' => now()]);

        $this->post(route('finance.expenses.physical-bill', $expense), [
            'physical_bill' => UploadedFile::fake()->create('bill.pdf', 200, 'application/pdf'),
        ])->assertForbidden();

        $this->post(route('finance.expenses.verify', $expense))->assertForbidden();
    }

    public function test_engineer_cannot_approve_expenses_or_transfers(): void
    {
        $pendingTransfer = Transfer::where('status', 'pending')->first();
        $engineer = User::where('role_name', 'engineer')->where('id', '!=', $pendingTransfer->to_user_id)->firstOrFail();
        $this->actingAs($engineer);

        $pendingExpense = Expense::where('status', 'pending')->first();

        $res1 = $this->post("/finance/expenses/{$pendingExpense->id}/approve");
        $res1->assertForbidden();

        $res2 = $this->post("/finance/transfers/{$pendingTransfer->id}/approve");
        $res2->assertForbidden();
    }

    public function test_pending_internal_transfers_filter_by_search_and_status(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        [$engineer, $otherEngineer] = User::where('role_name', 'engineer')->take(2)->get()->all();
        $transfer = fn (string $number, string $notes) => Transfer::create([
            'transfer_number' => $number,
            'from_user_id' => $engineer->id,
            'to_user_id' => $otherEngineer->id,
            'branch_id' => $engineer->branch_id,
            'amount' => 100,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => Transfer::STATUS_RECEIVER_APPROVED,
            'notes' => $notes,
        ]);
        $match = $transfer('TRF-FIN-MATCH', 'Scaffolding float');
        $other = $transfer('TRF-FIN-OTHER', 'Paint float');
        $numbers = fn ($response) => $response->viewData('pendingTransfers')->getCollection()->pluck('transfer_number')->all();

        $searched = $this->actingAs($accountant)->get(route('finance.index', ['pending_transfer_search' => 'scaffolding']));
        $searched->assertOk()->assertSee('name="pending_transfer_search"', false);
        $this->assertContains($match->transfer_number, $numbers($searched));
        $this->assertNotContains($other->transfer_number, $numbers($searched));

        $pendingOnly = $this->actingAs($accountant)->get(route('finance.index', ['pending_transfer_status' => 'pending']));
        $this->assertNotContains($match->transfer_number, $numbers($pendingOnly));

        $this->actingAs($accountant)->get(route('finance.index', ['pending_transfer_search' => 'no-such-transfer']))
            ->assertSee('No pending transfers match your search.');
    }

    public function test_accountant_approved_expense_bill_cards_open_detailed_view_modal(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $expense = Expense::where('status', 'pending')->firstOrFail();

        $this->actingAs($accountant)
            ->post(route('finance.expenses.approve', $expense), ['verify_bill' => 1])
            ->assertRedirect();

        $this->actingAs($accountant)
            ->get('/expenses')
            ->assertOk()
            ->assertSee('id="expenseViewModal"', false)
            ->assertSee('onExpenseBillViewClick(event, this)', false)
            ->assertSee('View Details')
            ->assertSee('data-expense-view=', false);
    }
}
