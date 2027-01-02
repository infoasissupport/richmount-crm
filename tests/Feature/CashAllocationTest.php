<?php

namespace Tests\Feature;

use App\Models\CompanyCard;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferApprovalRequestedNotification;
use App\Notifications\TransferDecidedNotification;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CashAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private User $engineer;

    private User $otherEngineer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->engineer = User::where('name', 'Ramesh Nair')->firstOrFail();
        $this->otherEngineer = User::where('name', 'Faisal Ahmed')->firstOrFail();
    }

    private function allocate(float $amount = 2000): Transfer
    {
        $this->actingAs($this->accountant)->post('/transfers', [
            'from_user_id' => '',
            'to_user_id' => $this->engineer->id,
            'amount' => $amount,
            'payment_method' => 'cash',
            'notes' => 'Site float for December',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Transfer::where('notes', 'Site float for December')->latest('id')->firstOrFail();
    }

    public function test_accountant_allocation_waits_for_receipt_without_crediting_the_engineer(): void
    {
        Notification::fake();
        $balanceBefore = (float) $this->engineer->cash_balance;

        $transfer = $this->allocate(2000);

        $this->assertNull($transfer->from_user_id);
        $this->assertEquals($this->accountant->id, $transfer->created_by_id);
        $this->assertEquals('pending', $transfer->status);
        $this->assertTrue($transfer->isCashAllocation());
        $this->assertEquals('Pending Receipt', $transfer->statusLabel());
        $this->assertEquals(2000, (float) $transfer->original_amount);
        $this->assertEquals($balanceBefore, (float) $this->engineer->fresh()->cash_balance);
        Notification::assertSentTo($this->engineer, TransferApprovalRequestedNotification::class);

        $this->actingAs($this->engineer)->get('/expenses')
            ->assertOk()
            ->assertViewHas('transfersAwaitingMyApproval', fn ($transfers) => $transfers->contains('id', $transfer->id));
    }

    public function test_allocation_form_is_shown_to_the_accountant(): void
    {
        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('Engineer Cash Allocation')
            ->assertSee('Main Float / Company');
    }

    public function test_engineer_confirming_receipt_credits_their_balance_and_records_it(): void
    {
        $transfer = $this->allocate(2000);
        $balanceBefore = (float) $this->engineer->fresh()->cash_balance;
        Notification::fake();

        $this->actingAs($this->engineer)->post(route('finance.transfers.approve', $transfer), [
            'remarks' => 'Envelope received at site office.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals('Cash Received', $transfer->statusLabel());
        $this->assertEquals($this->engineer->id, $transfer->receiver_approved_by_id);
        $this->assertNotNull($transfer->receiver_approved_at);
        $this->assertEquals($balanceBefore + 2000, (float) $this->engineer->fresh()->cash_balance);
        Notification::assertSentTo($this->accountant, TransferDecidedNotification::class);

        $details = $transfer->detailsPayload($this->accountant);
        $this->assertSame('Main Float / Company', $details['from']);
        $this->assertSame($this->accountant->name, $details['initiatedBy']);
        $this->assertNotNull($details['receivedAt']);
        $this->assertSame($transfer->created_at->toIso8601String(), $details['submittedAtIso']);
        $this->assertSame($transfer->receiver_approved_at->toIso8601String(), $details['receivedAtIso']);
        $this->assertSame($transfer->receiver_approved_at->toIso8601String(), $details['acceptedAtIso']);

        $confirmation = collect($details['history'])->firstWhere('action', 'approved');
        $this->assertSame($this->engineer->name, $confirmation['by']);
        $this->assertSame('Envelope received at site office.', $confirmation['remarks']);
        $this->assertSame('Approved', $confirmation['to']);
        $this->assertNotEmpty($confirmation['atIso']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\+00:00|Z)$/', $confirmation['atIso']);
    }

    public function test_engineer_rejecting_leaves_their_balance_unchanged(): void
    {
        $transfer = $this->allocate(2000);
        $balanceBefore = (float) $this->engineer->fresh()->cash_balance;

        $this->actingAs($this->engineer)->post(route('finance.transfers.reject', $transfer), [
            'reason' => 'Cash not received.',
        ])->assertRedirect();

        $transfer->refresh();
        $this->assertEquals('rejected', $transfer->status);
        $this->assertEquals('Cash not received.', $transfer->rejection_reason);
        $this->assertEquals($balanceBefore, (float) $this->engineer->fresh()->cash_balance);
    }

    public function test_only_the_receiving_engineer_can_confirm_or_reject(): void
    {
        $transfer = $this->allocate();

        foreach ([$this->accountant, $this->otherEngineer, User::where('role_name', 'super_admin')->firstOrFail()] as $user) {
            $this->actingAs($user)->post(route('finance.transfers.approve', $transfer))->assertForbidden();
            $this->actingAs($user)->post(route('finance.transfers.reject', $transfer), ['reason' => 'x'])->assertForbidden();
        }

        $this->assertEquals('pending', $transfer->fresh()->status);
        $this->assertNotContains(true, $transfer->detailsPayload($this->otherEngineer)['can']);
        $this->assertTrue($transfer->detailsPayload($this->engineer)['can']['approve']);
    }

    public function test_allocation_must_go_to_an_active_engineer(): void
    {
        $this->actingAs($this->accountant)->post('/transfers', [
            'to_user_id' => $this->accountant->id,
            'amount' => 500,
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('to_user_id');

        $this->engineer->update(['is_active' => false]);

        $this->actingAs($this->accountant)->post('/transfers', [
            'to_user_id' => $this->engineer->id,
            'amount' => 500,
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('to_user_id');
    }

    public function test_pending_allocations_are_not_in_the_accounts_approval_feed(): void
    {
        $transfer = $this->allocate();

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertViewHas('pendingTransfers', fn ($transfers) => ! $transfers->contains('id', $transfer->id));
    }

    public function test_expenses_page_includes_local_datetime_formatter(): void
    {
        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('window.formatLocalDateTime', false)
            ->assertSee('submittedAtIso', false);
    }

    public function test_credit_card_bill_payment_validates_cash_method_current_year_date_and_saved_card(): void
    {
        $card = CompanyCard::create(['card_name' => 'FAB', 'last_four' => '2616', 'is_active' => true]);

        $this->actingAs($this->accountant)->post('/transfers', [
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'payment_method' => 'bank_transfer',
            'date' => now()->toDateString(),
            'amount' => 500,
        ])->assertSessionHasErrors(['company_card_id', 'payment_method']);

        $this->actingAs($this->accountant)->post('/transfers', [
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'company_card_id' => $card->id,
            'payment_method' => 'cash',
            'date' => now()->addDay()->toDateString(),
            'amount' => 500,
        ])->assertSessionHasErrors('date');

        $this->actingAs($this->accountant)->post('/transfers', [
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'company_card_id' => $card->id,
            'payment_method' => 'cash',
            'date' => now()->subYear()->toDateString(),
            'amount' => 500,
        ])->assertSessionHasErrors('date');
    }

    public function test_accountant_credit_card_bill_payment_auto_approves_deducts_cash_and_renders_cleanly(): void
    {
        $card = CompanyCard::create(['card_name' => 'FAB', 'last_four' => '2616', 'is_active' => true]);
        $this->accountant->update(['cash_balance' => 25000]);

        $this->actingAs($this->accountant)->post('/transfers', [
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'company_card_id' => $card->id,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'amount' => 20000,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer = Transfer::where('transfer_type', Transfer::TYPE_CARD_BILL_PAYMENT)->latest('id')->firstOrFail();
        $this->assertNull($transfer->to_user_id);
        $this->assertEquals($this->accountant->id, $transfer->from_user_id);
        $this->assertEquals($card->id, $transfer->company_card_id);
        $this->assertEquals('cash', $transfer->payment_method);
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals(5000.0, (float) $this->accountant->fresh()->cash_balance);

        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('Credit Card Bill Payment')
            ->assertSee($card->displayLabel());

        $ledger = app(ReportService::class)->engineerCashLedger($this->accountant->fresh());
        $entry = collect($ledger['entries'])->firstWhere('ref', $transfer->transfer_number);
        $this->assertNotNull($entry);
        $this->assertEquals(20000.0, (float) $entry['out']);
        $this->assertSame('Card Bill Payment', $entry['type_label']);
    }

    public function test_engineer_credit_card_bill_payment_waits_for_accountant_approval_then_deducts_cash(): void
    {
        $card = CompanyCard::create(['card_name' => 'ADCB', 'last_four' => '9728', 'is_active' => true]);
        $this->engineer->update(['cash_balance' => 3000]);

        $this->actingAs($this->engineer)->post('/transfers', [
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'company_card_id' => $card->id,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'amount' => 1200,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer = Transfer::where('company_card_id', $card->id)->latest('id')->firstOrFail();
        $this->assertEquals('pending', $transfer->status);
        $this->assertEquals(3000.0, (float) $this->engineer->fresh()->cash_balance);

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertSee($transfer->transfer_number)
            ->assertSee($card->displayLabel());

        $this->actingAs($this->accountant)->post(route('finance.transfers.approve', $transfer), [
            'remarks' => 'Paid bank statement confirmed.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals('approved', $transfer->fresh()->status);
        $this->assertEquals(1800.0, (float) $this->engineer->fresh()->cash_balance);

        $cardTwo = CompanyCard::create(['card_name' => 'CITI', 'last_four' => '1685', 'is_active' => true]);
        $token = $this->accountant->createToken('test-device')->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/v1/transfers', [
                'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
                'company_card_id' => $cardTwo->id,
                'payment_method' => 'cash',
                'date' => now()->toDateString(),
                'amount' => 450,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('transfer.transfer_type', Transfer::TYPE_CARD_BILL_PAYMENT)
            ->assertJsonPath('transfer.company_card_id', $cardTwo->id)
            ->assertJsonPath('transfer.to_user_id', null);
    }
}
