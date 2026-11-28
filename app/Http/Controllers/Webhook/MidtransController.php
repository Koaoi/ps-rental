<?php

namespace App\Http\Controllers\Webhook;

use App\Exceptions\MidtransException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WebhookLog;
use App\Services\MidtransClient;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class MidtransController extends Controller
{
    public function __invoke(Request $request, MidtransClient $midtrans, PaymentService $payments): JsonResponse
    {
        $payload = $request->json()->all();
        $orderId = isset($payload['order_id']) ? (string) $payload['order_id'] : null;

        $log = WebhookLog::create([
            'provider' => 'midtrans',
            'order_id' => $orderId,
            'signature_valid' => false,
            'payload' => $payload ?: null,
            'ip_address' => $request->ip(),
        ]);

        if (! $midtrans->verifySignature($payload)) {
            $log->update(['result' => 'invalid_signature']);

            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $log->update(['signature_valid' => true]);

        $payment = Payment::where('order_id', $orderId)->first();

        if (! $payment) {
            $log->update(['handled' => true, 'result' => 'unknown_order']);

            return response()->json(['message' => 'Ignored.']);
        }

        // Status resmi diambil dari Midtrans, bukan dari isi payload webhook.
        try {
            $status = $midtrans->status($orderId);
        } catch (MidtransException $e) {
            $log->update(['result' => 'status_check_failed: '.Str::limit($e->getMessage(), 150)]);

            return response()->json(['message' => 'Temporary error.'], 503); // Midtrans akan mengirim ulang
        }

        if ((string) ($status['status_code'] ?? '') === '404') {
            $log->update(['handled' => true, 'result' => 'order_not_found_at_provider']);

            return response()->json(['message' => 'Ignored.']);
        }

        try {
            $result = $payments->applyProviderStatus($payment, $status, 'webhook');
        } catch (Throwable $e) {
            $log->update(['result' => 'error: '.Str::limit($e->getMessage(), 180)]);

            throw $e; // 500 agar Midtrans mengirim ulang
        }

        $log->update(['handled' => true, 'result' => $result]);

        return response()->json(['message' => 'OK', 'result' => $result]);
    }
}