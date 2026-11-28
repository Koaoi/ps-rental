<?php

namespace App\Observers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Services\NotificationService;

class PaymentObserver
{
    public function __construct(private NotificationService $notifier) {}

    public function updated(Payment $payment): void
    {
        $isRentalQris = $payment->method === PaymentMethod::Qris
            && $payment->payable_type === (new RentalTransaction)->getMorphClass();

        if ($isRentalQris && $payment->wasChanged('status')) {
            $trx = $payment->payable;

            if ($trx instanceof RentalTransaction) {
                if ($payment->status === PaymentStatus::Paid) {
                    $this->notifier->rentalQrisPaid($payment, $trx);
                } elseif (in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Expired], true)
                    && ! in_array($payment->provider_status, ['charge_failed', 'no_qr'], true)) {
                    // Kegagalan membuat QR sudah dilihat kasir langsung di layar, jadi tidak dinotifikasi.
                    $this->notifier->rentalQrisFailed($payment, $trx);
                }
            }
        }

        if ($payment->wasChanged('needs_review') && $payment->needs_review) {
            $this->notifier->paymentNeedsReview($payment);
        }
    }
}