<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\ResubmitTransferRequest;
use App\Http\Requests\Transfer\StoreTransferRequest;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransferApiController extends Controller
{
    public function __construct(protected TransferService $transferService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Transfer::class);
        $user = $request->user();

        $transfers = Transfer::accessibleBy($user)
            ->with(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user'])
            ->latest('date')
            ->latest('id')
            ->paginate((int) $request->get('per_page', 20));

        $transfers->getCollection()->transform(function (Transfer $transfer) use ($user) {
            return [
                'id' => $transfer->id,
                'transfer_number' => $transfer->transfer_number,
                'date' => $transfer->date?->format('Y-m-d'),
                'amount' => (float) $transfer->amount,
                'status' => $transfer->status,
                'details' => $transfer->detailsPayload($user),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $transfers,
        ]);
    }

    public function store(StoreTransferRequest $request): JsonResponse
    {
        $transfer = $this->transferService->createTransfer($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Transfer request created.',
            'transfer' => $transfer,
        ], 201);
    }

    public function approve(Transfer $transfer, Request $request): JsonResponse
    {
        $this->authorize('approve', $transfer);

        $request->validate(['remarks' => ['nullable', 'string', 'max:500']]);
        $this->transferService->approveTransfer($transfer, $request->user(), $request->input('remarks'));

        $message = $transfer->status === Transfer::STATUS_RECEIVER_APPROVED
            ? "Transfer {$transfer->transfer_number} approved and sent to the Accountant for verification."
            : "Transfer {$transfer->transfer_number} approved & cash balance credited.";

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }

    public function reject(Transfer $transfer, Request $request): JsonResponse
    {
        $this->authorize('reject', $transfer);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->transferService->rejectTransfer($transfer, $request->input('reason'), $request->user());

        return response()->json([
            'success' => true,
            'message' => "Transfer {$transfer->transfer_number} rejected.",
        ]);
    }

    public function resubmit(ResubmitTransferRequest $request, Transfer $transfer): JsonResponse
    {
        $updated = $this->transferService->resubmitTransfer($transfer, $request->validated(), $request->user());

        $updated->load(['fromUser.branch', 'toUser.branch', 'companyCard', 'branch', 'createdBy', 'approvedBy', 'receiverApprovedBy', 'correctedBy', 'auditLogs.user']);

        return response()->json([
            'success' => true,
            'message' => "Transfer {$updated->transfer_number} corrected and resubmitted for approval.",
            'transfer' => $updated,
            'details' => $updated->detailsPayload($request->user()),
        ]);
    }
}
