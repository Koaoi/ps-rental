<?php

namespace App\Services;

use App\Enums\PaymentReviewOutcome;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentReviewService
{
    public function __construct(private ActivityLogger $log) {}

    /**
     * Tandai pembayaran bermasalah sudah ditangani. Tidak mengubah uang, status pembayaran, atau pesanan:
     * hanya mencatat siapa, kapan, dan hasil penanganannya.
     */
    public function resolve(Payment $payment, PaymentReviewOutcome $outcome, string $note, User $actor): Payment
    {
        return DB::transaction(function () use ($payment, $outcome, $note, $actor) {
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);

            if (! $locked->needs_review) {
                abort(409, 'Pembayaran ini tidak sedang menunggu peninjauan.');
            }

            $locked->forceFill([
                'needs_review' => false,
                'review_outcome' => $outcome->value,
                'review_resolution' => $note,
                'reviewed_at' => now(),
                'reviewed_by' => $actor->id,
            ])->save();

            $this->log->record('payment.review_resolved', $locked, [
                'order' => $locked->order_id,
                'amount' => $locked->amount,
                'outcome' => $outcome->value,
                'note' => $note,
            ], $actor);

            return $locked;
        });
    }
}