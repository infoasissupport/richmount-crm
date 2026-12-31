<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferApprovalRequestedNotification;
use App\Notifications\TransferDecidedNotification;
use App\Notifications\TransferVerificationRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
        Storage::fake('public');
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

    private function sendAwaitingVerification(float $amount = 600): Transfer
    {
        $transfer = $this->sendTransfer($amount);
        $transfer->update([
            'status' => Transfer::STATUS_RECEIVER_APPROVED,
            'receiver_approved_by_id' => $this->receiver->id,
            'receiver_approved_at' => now(),
        ]);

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

    public function test_engineer_gets_the_cash_in_hand_search_without_the_branch_filter(): void
    {
        $this->actingAs($this->sender)->get('/expenses')
            ->assertOk()
            ->assertSee('name="cash_search"', false)
            ->assertDontSee('name="cash_branch"', false);

        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('name="cash_search"', false)
            ->assertSee('name="cash_branch"', false);
    }

    public function test_receiver_approval_completes_transfer_immediately_without_accountant_verification(): void
    {
        Notification::fake();
        $transfer = $this->sendTransfer(600);
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer))->assertRedirect();

        $transfer->refresh();
        $this->assertEquals('approved', $transfer->status);
        $this->assertEquals($this->receiver->id, $transfer->receiver_approved_by_id);
        $this->assertEquals($this->receiver->id, $transfer->approved_by_id);
        $this->assertNotNull($transfer->receiver_approved_at);
        $this->assertNotNull($transfer->approved_at);
        $this->assertEquals([$senderBefore - 600, $receiverBefore + 600], $this->balances());
        Notification::assertNotSentTo($this->accountant, TransferVerificationRequestedNotification::class);
        Notification::assertSentTo($this->sender, TransferDecidedNotification::class);

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertViewHas('pendingTransfers', fn ($transfers) => ! $transfers->contains('id', $transfer->id));
    }

    public function test_accountant_final_approval_moves_the_submitted_amount(): void
    {
        $transfer = $this->sendAwaitingVerification(600);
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
        $transfer = $this->sendAwaitingVerification(5000);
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
        $transfer = $this->sendAwaitingVerification(5000);
        $before = $this->balances();

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.verify', $transfer), ['amount' => 500])
            ->assertSessionHasErrors(['correction_reason', 'confirm']);

        $this->assertEquals(Transfer::STATUS_RECEIVER_APPROVED, $transfer->fresh()->status);
        $this->assertEquals($before, $this->balances());
    }

    public function test_receiver_can_approve_transfer_even_when_sender_has_zero_or_low_cash(): void
    {
        $this->sender->update(['cash_balance' => 0]);
        $receiverBefore = (float) $this->receiver->fresh()->cash_balance;
        $transfer = $this->sendTransfer(3000);

        $this->actingAs($this->receiver)->post(route('finance.transfers.approve', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals('approved', $transfer->fresh()->status);
        $this->assertEquals(-3000.0, (float) $this->sender->fresh()->cash_balance);
        $this->assertEquals($receiverBefore + 3000.0, (float) $this->receiver->fresh()->cash_balance);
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
        $transfer = $this->sendAwaitingVerification(600);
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
        $transfer = $this->sendAwaitingVerification(600);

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
        return $this->sendAndAccept($amount);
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
        $transfer = $this->sendTransfer(600);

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

    public function test_accountant_approval_before_the_receiver_works_when_sender_has_low_cash(): void
    {
        $transfer = $this->sendTransfer(600);
        $this->sender->update(['cash_balance' => 100]);
        $receiverBefore = (float) $this->receiver->fresh()->cash_balance;

        $this->actingAs($this->accountant)->post(route('finance.transfers.approve', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals('approved', $transfer->fresh()->status);
        $this->assertEquals(-500.0, (float) $this->sender->fresh()->cash_balance);
        $this->assertEquals($receiverBefore + 600.0, (float) $this->receiver->fresh()->cash_balance);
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
            ['approve' => true, 'reject' => true, 'verify' => false, 'adjust' => false, 'edit' => false, 'resubmit' => false],
            $transfer->detailsPayload($this->receiver)['can']
        );
        $this->assertNotContains(true, $transfer->detailsPayload($this->sender)['can']);

        $transfer = $this->sendAndAccept();

        $accountantActions = $transfer->detailsPayload($this->accountant)['can'];
        $this->assertTrue($accountantActions['adjust']);
        $this->assertFalse($accountantActions['verify']);
        $this->assertFalse($accountantActions['reject']);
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

        $legacy = $this->sendAwaitingVerification();

        $this->actingAs($this->accountant)->get('/finance')
            ->assertOk()
            ->assertSee('onTransferRowClick(event, this)', false)
            ->assertSee('id="trDetailsModal"', false)
            ->assertSee($legacy->transfer_number)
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
        $this->assertSame('Approved', $approval['to']);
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

    public function test_unaccepted_transfer_under_24_hours_does_not_lock_other_actions(): void
    {
        $transfer = $this->sendTransfer();
        $transfer->forceFill(['created_at' => now()->subHours(23)])->saveQuietly();

        $this->actingAs($this->receiver)->get('/')->assertOk();
        $this->actingAs($this->receiver, 'sanctum')
            ->getJson('/api/v1/user/me')
            ->assertOk()
            ->assertJsonPath('user.transfer_lock.locked', false);
    }

    public function test_overdue_pending_transfer_locks_other_actions_until_accepted_or_rejected(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();

        $transfer = Transfer::create([
            'transfer_number' => 'TRF-LOCK-24H',
            'from_user_id' => $this->sender->id,
            'to_user_id' => $estimator->id,
            'branch_id' => $this->sender->branch_id,
            'created_by_id' => $this->sender->id,
            'amount' => 300,
            'original_amount' => 300,
            'payment_method' => 'cash',
            'date' => now()->subDays(2)->toDateString(),
            'status' => 'pending',
        ]);
        $transfer->forceFill(['created_at' => now()->subHours(25)])->saveQuietly();

        // A self top-up request older than 24h does NOT lock the requester (it awaits Accounts, not them)
        $topup = Transfer::create([
            'transfer_number' => 'TRF-TOPUP-25H',
            'from_user_id' => $this->receiver->id,
            'to_user_id' => $this->receiver->id,
            'branch_id' => $this->receiver->branch_id,
            'created_by_id' => $this->receiver->id,
            'amount' => 500,
            'original_amount' => 500,
            'payment_method' => 'cash',
            'date' => now()->subDays(2)->toDateString(),
            'status' => 'pending',
        ]);
        $topup->forceFill(['created_at' => now()->subHours(25)])->saveQuietly();
        $this->actingAs($this->receiver)->get('/')->assertOk();

        // Locked estimation user: web GETs redirect to /expenses#transfersTable; /expenses renders lock banner without New Transfer/Add Expense
        $this->actingAs($estimator)->get('/')->assertRedirect(route('expenses.index').'#transfersTable');
        $this->actingAs($estimator)->get('/leads')->assertRedirect(route('expenses.index').'#transfersTable');
        $this->actingAs($estimator)->followingRedirects()->get('/leads')
            ->assertOk()
            ->assertSee('id="transferLockModal"', false)
            ->assertSee('Account Actions Locked');

        $this->actingAs($estimator)->get('/expenses')
            ->assertOk()
            ->assertSee('id="transferLockBanner"', false)
            ->assertSee('TRF-LOCK-24H')
            ->assertDontSee('onclick="openTransferModal()"', false)
            ->assertDontSee('onclick="openExpenseModal()"', false);

        // Mutations (web & API) return 423 Locked while overdue transfer is pending
        $this->actingAs($estimator)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'branch_id' => $estimator->branch_id,
            'vendor_name' => 'Blocked Vendor',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'subtotal' => 50,
        ])->assertStatus(423);

        $this->actingAs($estimator)->post('/transfers', [
            'from_user_id' => $estimator->id,
            'to_user_id' => $this->receiver->id,
            'amount' => 50,
            'payment_method' => 'cash',
        ])->assertStatus(423);

        $this->actingAs($estimator, 'sanctum')
            ->getJson('/api/v1/user/me')
            ->assertOk()
            ->assertJsonPath('user.transfer_lock.locked', true)
            ->assertJsonPath('user.transfer_lock.transfer_numbers.0', 'TRF-LOCK-24H');

        $this->actingAs($estimator, 'sanctum')
            ->postJson('/api/v1/expenses', [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'branch_id' => $estimator->branch_id,
                'vendor_name' => 'Blocked Mobile Vendor',
                'date' => now()->toDateString(),
                'type' => 'cash',
                'category' => 'purchase',
                'subtotal' => 50,
            ])
            ->assertStatus(423)
            ->assertJsonPath('locked', true);

        // Resolving the overdue transfer unlocks all actions immediately
        $this->actingAs($estimator, 'sanctum')
            ->postJson("/api/v1/transfers/{$transfer->id}/approve")
            ->assertOk();

        $this->actingAs($estimator)->get('/')->assertOk();
        $this->actingAs($estimator)->get('/expenses')
            ->assertOk()
            ->assertDontSee('id="transferLockBanner"', false)
            ->assertSee('onclick="openExpenseModal()"', false);

        $this->actingAs($estimator, 'sanctum')
            ->getJson('/api/v1/user/me')
            ->assertOk()
            ->assertJsonPath('user.transfer_lock.locked', false);
    }

    public function test_accountant_with_overdue_incoming_transfer_cannot_approve_other_items_until_resolved(): void
    {
        $overdueForAccountant = Transfer::create([
            'transfer_number' => 'TRF-ACC-25H',
            'from_user_id' => $this->sender->id,
            'to_user_id' => $this->accountant->id,
            'branch_id' => $this->sender->branch_id,
            'created_by_id' => $this->sender->id,
            'amount' => 250,
            'original_amount' => 250,
            'payment_method' => 'cash',
            'date' => now()->subDays(2)->toDateString(),
            'status' => 'pending',
        ]);
        $overdueForAccountant->forceFill(['created_at' => now()->subHours(25)])->saveQuietly();

        $otherPending = $this->sendTransfer(100);

        // Accountant is locked out of approving another transfer until TRF-ACC-25H is resolved
        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.approve', $otherPending))
            ->assertStatus(423);

        // Rejecting their own overdue transfer unlocks their account
        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.reject', $overdueForAccountant), ['reason' => 'Not handed over'])
            ->assertRedirect();

        $this->actingAs($this->accountant)
            ->post(route('finance.transfers.approve', $otherPending))
            ->assertRedirect();
    }

    public function test_notifications_endpoint_updates_transfer_sig_and_delivers_transfer_status_for_live_sender_sync(): void
    {
        Notification::fake(); // parent setUp enables fake; reset to real database notifications for this test
        Facade::clearResolvedInstance(ChannelManager::class);
        $this->app->forgetInstance(ChannelManager::class);

        $transfer = $this->sendTransfer(100);

        $expensesHtml = $this->actingAs($this->sender)
            ->get(route('expenses.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-transfer-id="'.$transfer->id.'"', $expensesHtml);
        $this->assertStringContainsString('data-transfer-sig="', $expensesHtml);
        $this->assertStringContainsString('rm:live-sync', $expensesHtml);

        $beforeSig = $this->actingAs($this->sender)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->json('transfer_sig');

        // Receiver approves the transfer
        $this->actingAs($this->receiver)
            ->post(route('finance.transfers.approve', $transfer))
            ->assertRedirect();

        $afterPoll = $this->actingAs($this->sender)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->json();

        $this->assertNotSame($beforeSig, $afterPoll['transfer_sig']);
        $this->assertGreaterThan(0, $afterPoll['unread_count']);
        $this->assertSame('transfer', $afterPoll['notifications'][0]['type']);
        $this->assertStringContainsString($transfer->transfer_number, $afterPoll['notifications'][0]['title']);
        $this->assertTrue($afterPoll['notifications'][0]['unread']);
    }

    public function test_sender_can_correct_and_resubmit_rejected_transfer_for_approval(): void
    {
        $transfer = $this->sendTransfer(600);

        // Cannot resubmit while pending
        $this->actingAs($this->sender)
            ->post(route('transfers.resubmit', $transfer), [
                'amount' => 630,
                'payment_method' => 'cash',
            ])
            ->assertForbidden();

        // Receiver rejects with corrected amount note
        $this->actingAs($this->receiver)
            ->post(route('finance.transfers.reject', $transfer), ['reason' => '630'])
            ->assertRedirect();

        $transfer->refresh();
        $this->assertSame('rejected', $transfer->status);

        // Receiver cannot resubmit; Sender sees resubmit action on detailsPayload and /expenses
        $this->assertFalse($transfer->detailsPayload($this->receiver)['can']['resubmit']);
        $this->assertTrue($transfer->detailsPayload($this->sender)['can']['resubmit']);

        $this->actingAs($this->receiver)
            ->post(route('transfers.resubmit', $transfer), [
                'amount' => 630,
                'payment_method' => 'cash',
            ])
            ->assertForbidden();

        $this->actingAs($this->sender)->get('/expenses')
            ->assertOk()
            ->assertSee('id="trResubmitModal"', false)
            ->assertSee('id="trdResubmitBtn"', false);

        // Make created_at older than 24h before resubmitting so we verify the 24h window resets
        $transfer->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

        // Sender corrects amount to 630 and resubmits via web route
        $this->actingAs($this->sender)
            ->post(route('transfers.resubmit', $transfer), [
                'amount' => 630,
                'payment_method' => 'bank_transfer',
                'reference_number' => 'REF-630',
                'notes' => 'Corrected amount from 600 to 630',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertSame('pending', $transfer->status);
        $this->assertNull($transfer->rejection_reason);
        $this->assertEquals(630.00, (float) $transfer->amount);
        $this->assertEquals(630.00, (float) $transfer->original_amount);
        $this->assertSame('bank_transfer', $transfer->payment_method);
        $this->assertSame('REF-630', $transfer->reference_number);
        $this->assertFalse($this->receiver->fresh()->hasOverduePendingTransfer());

        // Receiver rejects again, then test mobile API resubmit & final approval
        $this->actingAs($this->receiver)
            ->postJson("/api/v1/transfers/{$transfer->id}/reject", ['reason' => 'Confirm 635'])
            ->assertOk();

        $this->actingAs($this->sender, 'sanctum')
            ->postJson("/api/v1/transfers/{$transfer->id}/resubmit", [
                'amount' => 635,
                'payment_method' => 'cash',
                'notes' => 'Updated to 635 via mobile',
            ])
            ->assertOk()
            ->assertJsonPath('transfer.status', 'pending')
            ->assertJsonPath('details.status', 'pending');

        // Receiver approves the resubmitted AED 635 transfer and balances move cleanly
        [$senderBefore, $receiverBefore] = $this->balances();

        $this->actingAs($this->receiver)
            ->post(route('finance.transfers.approve', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('approved', $transfer->fresh()->status);
        $this->assertEquals([$senderBefore - 635.00, $receiverBefore + 635.00], $this->balances());
    }
}
