<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferApprovalRequestedNotification;
use App\Notifications\TransferDecidedNotification;
use App\Notifications\TransferVerificationRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EngineerTransferApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $receiver;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->sender = User::where('name', 'Ali Khan')->firstOrFail();
        $this->receiver = User::where('name', 'Ramesh Nair')->firstOrFail();
        $this->accountant = User::where('role_name', 'accountant')->firstOrFail();
    }

    private function sendTransfer(float $amount = 600): Transfer
    {
        $this->actingAs($this->sender)->post('/transfers', [
            'from_user_id' => $this->sender->id,
            'to_user_id' => $this->receiver->id,
            'amount' => $amount,
            'payment_method' => 'cash',
            'notes' => 'Site cash handover',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Transfer::where('notes', 'Site cash handover')->latest('id')->firstOrFail();
    }

    private function sendAndAccept(float $amount = 600): Transfer
    {
        $transfer = $this->sendTransfer($amount);
        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer))->assertRedirect();

        return $transfer->fresh();
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function balances(): array
    {
        return [(float) $this->sender->fresh()->cash_balance, (float) $this->receiver->fresh()->cash_balance];
    }

    public function test_engineer_transfer_waits_for_receiver_and_notifies_them(): void
    {
        Notification::fake();

        $transfer = $this->sendTransfer();

        $this->assertEquals('pending', $transfer->status);
        $this->assertEquals(600, (float) $transfer->original_amount);
        Notification::assertSentTo($this->receiver, TransferApprovalRequestedNotification::class);

        $this->actingAs($this->receiver)->get('/expenses')
            ->assertOk()
            ->assertViewHas('transfersAwaitingMyApproval', fn ($transfers) => $transfers->contains('id', $transfer->id));
    }

    public function test_expenses_page_pages_transfers_with_ones_awaiting_me_first(): void
    {
        $awaitingTransfer = $this->sendTransfer();

        foreach (range(1, 11) as $index) {
            Transfer::create([
                'transfer_number' => 'TRF-PAGE-'.$index,
                'from_user_id' => $this->receiver->id,
                'to_user_id' => $this->sender->id,
                'branch_id' => $this->receiver->branch_id,
                'amount' => 10,
                'payment_method' => 'cash',
                'date' => now()->addDay()->toDateString(),
                'status' => 'approved',
            ]);
        }

        $this->actingAs($this->receiver)->get('/expenses')
            ->assertOk()
            ->assertViewHas('transfers', fn ($transfers) => $transfers->count() === 10
                && $transfers->total() > 10
                && $transfers->first()->id === $awaitingTransfer->id)
            ->assertSee('transfers_page=2', false);
    }

    public function test_internal_transfers_can_be_searched_and_filtered_by_status(): void
    {
        $pending = Transfer::create([
            'transfer_number' => 'TRF-FIND-ME',
            'from_user_id' => $this->sender->id,
            'to_user_id' => $this->receiver->id,
            'branch_id' => $this->sender->branch_id,
            'amount' => 25,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($this->accountant)->get('/expenses?transfer_search=FIND-ME')
            ->assertOk()
            ->assertViewHas('transfers', fn ($transfers) => $transfers->total() === 1 && $transfers->first()->is($pending));

        $this->actingAs($this->accountant)->get('/expenses?transfer_status=approved')
            ->assertOk()
            ->assertViewHas('transfers', fn ($transfers) => $transfers->isNotEmpty()
                && $transfers->every(fn ($transfer) => $transfer->status === 'approved'));
    }

    public function test_cash_in_hand_table_can_be_searched_and_filtered_by_branch(): void
    {
        $this->actingAs($this->accountant)->get('/expenses?cash_search=Ramesh')
            ->assertOk()
            ->assertViewHas('engineerBalances', fn ($engineers) => $engineers->total() === 1 && $engineers->first()->is($this->receiver));

        $this->actingAs($this->accountant)->get('/expenses?cash_branch='.$this->sender->branch_id)
            ->assertOk()
            ->assertViewHas('engineerBalances', fn ($engineers) => $engineers->isNotEmpty()
                && $engineers->every(fn ($engineer) => $engineer->branch_id === $this->sender->branch_id));
    }

    public function test_receiver_approval_moves_transfer_to_accountant_without_touching_balances(): void
    {
        Notification::fake();
        $transfer = $this->sendTransfer(600);
        $before = $this->balances();

        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer))->assertRedirect();

        $transfer->refresh();
        $this->assertEquals(Transfer::STATUS_RECEIVER_APPROVED, $transfer->status);
        $this->assertEquals($this->receiver->id, $transfer->receiver_approved_by_id);
        $this->assertNotNull($transfer->receiver_approved_at);
        $this->assertEquals($before, $this->balances());
        Notification::assertSentTo($this->accountant, TransferVerificationRequestedNotification::class);
        Notification::assertSentTo($this->sender, TransferDecidedNotification::class);

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertViewHas('pendingTransfers', fn ($transfers) => $transfers->contains('id', $transfer->id));
    }

    public function test_accountant_final_approval_moves_the_submitted_amount(): void
    {
        $transfer = $this->sendAndAccept(600);
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->actingAs($this->accountant)->post(route('finance.transfers.verify', $transfer), [
            'amount' => 600,
            'verification_remarks' => 'Checked handover slip.',
            'confirm' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals($this->accountant->id, $transfer->approved_by_id);
        $this->assertEquals('Checked handover slip.', $transfer->verification_remarks);
        $this->assertFalse($transfer->wasCorrected());
        $this->assertEquals([$senderBefore - 600, $receiverBefore + 600], $this->balances());
    }

    public function test_accountant_correction_keeps_original_and_moves_corrected_amount(): void
    {
        $transfer = $this->sendAndAccept(5000);
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->actingAs($this->accountant)->post(route('finance.transfers.verify', $transfer), [
            'amount' => 500,
            'correction_reason' => 'Only AED 500 was handed over.',
            'confirm' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertEquals(5000, (float) $transfer->original_amount);
        $this->assertEquals(500, (float) $transfer->amount);
        $this->assertEquals(4500, $transfer->amountDifference());
        $this->assertEquals('Only AED 500 was handed over.', $transfer->correction_reason);
        $this->assertEquals($this->accountant->id, $transfer->corrected_by_id);
        $this->assertNotNull($transfer->corrected_at);
        $this->assertEquals([$senderBefore - 500, $receiverBefore + 500], $this->balances());
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'entity_id' => $transfer->id, 'user_id' => $this->accountant->id]);
    }

    public function test_changing_the_amount_requires_a_correction_reason_and_confirmation(): void
    {
        $transfer = $this->sendAndAccept(5000);
        $before = $this->balances();

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.verify', $transfer), ['amount' => 500])
            ->assertSessionHasErrors(['correction_reason', 'confirm']);

        $this->assertEquals(Transfer::STATUS_RECEIVER_APPROVED, $transfer->fresh()->status);
        $this->assertEquals($before, $this->balances());
    }

    public function test_final_approval_is_blocked_when_sender_lacks_cash(): void
    {
        $this->sender->update(['cash_balance' => 300]);
        $transfer = $this->sendAndAccept(600);

        $this->actingAs($this->accountant)->post(route('finance.transfers.verify', $transfer), [
            'amount' => 600,
            'confirm' => '1',
        ])->assertSessionHasErrors('amount');

        $this->assertEquals(Transfer::STATUS_RECEIVER_APPROVED, $transfer->fresh()->status);
        $this->assertEquals(300, (float) $this->sender->fresh()->cash_balance);
    }

    public function test_receiver_rejection_keeps_both_balances(): void
    {
        Notification::fake();
        $transfer = $this->sendTransfer(600);
        $before = $this->balances();

        $this->actingAs($this->receiver)
            ->post(route('finance.transfers.reject', $transfer), ['reason' => 'Not needed this week.'])
            ->assertRedirect();

        $transfer->refresh();
        $this->assertEquals('rejected', $transfer->status);
        $this->assertEquals('Not needed this week.', $transfer->rejection_reason);
        $this->assertEquals($this->receiver->id, $transfer->approved_by_id);
        $this->assertEquals($before, $this->balances());
        Notification::assertSentTo($this->sender, TransferDecidedNotification::class);
    }

    public function test_accountant_can_reject_during_verification_without_touching_balances(): void
    {
        $transfer = $this->sendAndAccept(600);
        $before = $this->balances();

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.reject', $transfer), ['reason' => 'No handover proof.'])
            ->assertRedirect();

        $this->assertEquals('rejected', $transfer->fresh()->status);
        $this->assertEquals($before, $this->balances());
    }

    public function test_other_engineers_cannot_decide_a_transfer_waiting_for_the_receiver(): void
    {
        $transfer = $this->sendTransfer();

        foreach ([$this->sender, User::where('name', 'Faisal Ahmed')->firstOrFail()] as $notReceiver) {
            $this->actingAs($notReceiver)->post(route('finance.transfers.approve', $transfer))->assertForbidden();
            $this->actingAs($notReceiver)->post(route('finance.transfers.reject', $transfer), ['reason' => 'x'])->assertForbidden();
        }

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.verify', $transfer), ['amount' => 600, 'confirm' => '1'])
            ->assertForbidden();

        $this->assertEquals('pending', $transfer->fresh()->status);
    }

    public function test_engineers_cannot_verify_and_approved_transfers_are_locked(): void
    {
        $transfer = $this->sendAndAccept(600);

        foreach ([$this->sender, $this->receiver] as $engineer) {
            $this->actingAs($engineer)
                ->post(route('finance.transfers.verify', $transfer), ['amount' => 1, 'confirm' => '1'])
                ->assertForbidden();
        }

        $this->actingAs($this->accountant)->post(route('finance.transfers.verify', $transfer), ['amount' => 600, 'confirm' => '1']);
        $before = $this->balances();

        $this->actingAs($this->accountant)->post(route('finance.transfers.verify', $transfer), ['amount' => 600, 'confirm' => '1'])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('finance.transfers.reject', $transfer), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->accountant)->put("/transfers/{$transfer->id}", ['amount' => 1, 'payment_method' => 'cash'])->assertForbidden();

        $this->assertEquals($before, $this->balances());
    }

    private function approvedTransfer(float $amount): Transfer
    {
        $transfer = $this->sendAndAccept($amount);
        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.verify', $transfer), ['amount' => $amount, 'confirm' => '1'])
            ->assertSessionHasNoErrors();

        return $transfer->fresh();
    }

    public function test_accountant_can_reduce_an_approved_transfer_and_only_the_difference_moves(): void
    {
        $transfer = $this->approvedTransfer(600);
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->assertTrue($transfer->detailsPayload($this->accountant)['can']['adjust']);
        $this->assertFalse($transfer->detailsPayload($this->receiver)['can']['adjust']);

        $this->actingAs($this->accountant)->post(route('finance.transfers.adjust', $transfer), [
            'amount' => 450,
            'adjustment_reason' => 'Receiver returned AED 150 unused.',
            'confirm' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals(450, (float) $transfer->amount);
        $this->assertEquals(600, (float) $transfer->original_amount);
        $this->assertEquals('Receiver returned AED 150 unused.', $transfer->correction_reason);
        $this->assertEquals($this->accountant->id, $transfer->corrected_by_id);
        $this->assertEquals([$senderBefore + 150, $receiverBefore - 150], $this->balances());
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'entity_id' => $transfer->id, 'user_id' => $this->accountant->id]);
    }

    public function test_increasing_an_approved_transfer_needs_sender_cash(): void
    {
        $transfer = $this->approvedTransfer(600);
        $this->sender->update(['cash_balance' => 100]);

        $this->actingAs($this->accountant)->post(route('finance.transfers.adjust', $transfer), [
            'amount' => 800,
            'adjustment_reason' => 'Extra AED 200 was handed over.',
            'confirm' => '1',
        ])->assertSessionHasErrors('amount');

        $this->assertEquals(600, (float) $transfer->fresh()->amount);
        $this->assertEquals(100, (float) $this->sender->fresh()->cash_balance);
    }

    public function test_adjustment_requires_reason_and_engineers_cannot_adjust(): void
    {
        $transfer = $this->approvedTransfer(600);

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.adjust', $transfer), ['amount' => 500, 'confirm' => '1'])
            ->assertSessionHasErrors('adjustment_reason');

        foreach ([$this->sender, $this->receiver] as $engineer) {
            $this->actingAs($engineer)->post(route('finance.transfers.adjust', $transfer), [
                'amount' => 500,
                'adjustment_reason' => 'x',
                'confirm' => '1',
            ])->assertForbidden();
        }

        $this->assertEquals(600, (float) $transfer->fresh()->amount);
    }

    public function test_only_approved_transfers_can_be_adjusted(): void
    {
        $transfer = $this->sendAndAccept(600);

        $this->actingAs($this->accountant)->post(route('finance.transfers.adjust', $transfer), [
            'amount' => 500,
            'adjustment_reason' => 'x',
            'confirm' => '1',
        ])->assertForbidden();
    }

    public function test_engineer_transfers_still_with_receiver_are_not_in_the_accountant_feed(): void
    {
        $transfer = $this->sendTransfer();

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertViewHas('pendingTransfers', fn ($transfers) => ! $transfers->contains('id', $transfer->id));
    }

    public function test_accountant_can_give_final_approval_before_the_receiver_accepts(): void
    {
        $transfer = $this->sendTransfer(600);
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->assertTrue($transfer->detailsPayload($this->accountant)['can']['approve']);

        $this->actingAs($this->accountant)->post(route('finance.transfers.approve', $transfer), [
            'remarks' => 'Approved by Accounts.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals($this->accountant->id, $transfer->approved_by_id);
        $this->assertEquals([$senderBefore - 600, $receiverBefore + 600], $this->balances());
    }

    public function test_accountant_approval_before_the_receiver_needs_sender_cash(): void
    {
        $transfer = $this->sendTransfer(600);
        $this->sender->update(['cash_balance' => 100]);

        $this->actingAs($this->accountant)->post(route('finance.transfers.approve', $transfer))
            ->assertSessionHasErrors('amount');

        $this->assertEquals('pending', $transfer->fresh()->status);
        $this->assertEquals(100, (float) $this->sender->fresh()->cash_balance);
    }

    public function test_accountant_can_reject_before_the_receiver_accepts(): void
    {
        $transfer = $this->sendTransfer();
        $before = $this->balances();

        $this->actingAs($this->accountant)->post(route('finance.transfers.reject', $transfer), ['reason' => 'Duplicate request'])
            ->assertRedirect();

        $this->assertEquals('rejected', $transfer->fresh()->status);
        $this->assertEquals($before, $this->balances());
    }

    public function test_popup_actions_follow_the_viewers_role(): void
    {
        $transfer = $this->sendTransfer();

        $this->assertSame(
            ['approve' => true, 'reject' => true, 'verify' => false, 'adjust' => false, 'edit' => false],
            $transfer->detailsPayload($this->receiver)['can']
        );
        $this->assertNotContains(true, $transfer->detailsPayload($this->sender)['can']);

        $transfer = $this->sendAndAccept();

        $accountantActions = $transfer->detailsPayload($this->accountant)['can'];
        $this->assertTrue($accountantActions['verify']);
        $this->assertTrue($accountantActions['reject']);
        $this->assertNotContains(true, $transfer->detailsPayload($this->receiver)['can']);
    }

    public function test_transfer_tables_open_the_details_popup_instead_of_direct_decision_buttons(): void
    {
        $transfer = $this->sendTransfer();

        $this->actingAs($this->receiver)->get('/expenses')
            ->assertOk()
            ->assertSee('onTransferRowClick(event, this)', false)
            ->assertSee('View &amp; Action', false)
            ->assertDontSee('action="'.route('finance.transfers.approve', $transfer).'"', false);

        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer))->assertRedirect();

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertSee('onTransferRowClick(event, this)', false)
            ->assertSee('id="trDetailsModal"', false)
            ->assertDontSee('openVerifyTransferModal(', false)
            ->assertDontSee('openRejectTransferModal(', false);
    }

    public function test_decisions_record_role_remarks_and_status_change_in_the_audit_trail(): void
    {
        $transfer = $this->sendTransfer();

        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer), [
            'remarks' => 'Cash received on site.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $history = $transfer->fresh()->detailsPayload($this->accountant)['history'];
        $approval = collect($history)->firstWhere('action', 'approved');

        $this->assertNotNull($approval);
        $this->assertSame($this->receiver->name, $approval['by']);
        $this->assertSame($this->receiver->role_label, $approval['role']);
        $this->assertSame('Pending', $approval['from']);
        $this->assertSame('Pending Accountant Verification', $approval['to']);
        $this->assertSame('Cash received on site.', $approval['remarks']);
        $this->assertNotNull($approval['at']);
    }

    public function test_engineer_cannot_send_another_engineers_cash(): void
    {
        $this->actingAs($this->receiver)->post('/transfers', [
            'from_user_id' => $this->sender->id,
            'to_user_id' => $this->receiver->id,
            'amount' => 600,
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('from_user_id');

        $this->assertDatabaseMissing('transfers', ['from_user_id' => $this->sender->id, 'to_user_id' => $this->receiver->id]);
    }
}
