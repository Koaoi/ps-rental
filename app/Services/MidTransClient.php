<?php

namespace App\Services;

use App\Exceptions\MidtransException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MidtransClient
{
    public function baseUrl(): string
    {
        return config('midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    /** Charge QRIS. Mengembalikan body respons Midtrans (status_code 201 jika sukses). */
    public function chargeQris(string $orderId, int $amount, string $itemName): array
    {
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $amount,
            ],
            'item_details' => [[
                'id' => Str::limit($orderId, 50, ''),
                'price' => $amount,
                'quantity' => 1,
                'name' => Str::limit($itemName, 50, ''),
            ]],
            'qris' => ['acquirer' => 'gopay'],
        ];

        $request = $this->http();

        if ($url = config('midtrans.notification_url')) {
            $request = $request->withHeaders(['X-Override-Notification' => $url]);
        }

        $body = $this->send(fn () => $request->post('/v2/charge', $payload));

        if ((string) ($body['status_code'] ?? '') !== '201') {
            throw new MidtransException('Midtrans menolak transaksi: '.($body['status_message'] ?? 'tidak diketahui'));
        }

        return $body;
    }

    /** Status transaksi. Body bisa berisi status_code 404 jika order tidak ditemukan. */
    public function status(string $orderId): array
    {
        return $this->send(fn () => $this->http()->get('/v2/'.rawurlencode($orderId).'/status'));
    }

    public function expire(string $orderId): array
    {
        return $this->send(fn () => $this->http()->post('/v2/'.rawurlencode($orderId).'/expire'));
    }

    public function cancel(string $orderId): array
    {
        return $this->send(fn () => $this->http()->post('/v2/'.rawurlencode($orderId).'/cancel'));
    }

    /** SHA512(order_id + status_code + gross_amount + server_key), dibandingkan secara aman. */
    public function verifySignature(array $payload): bool
    {
        $serverKey = (string) config('midtrans.server_key');
        $given = strtolower((string) ($payload['signature_key'] ?? ''));

        if ($serverKey === '' || $given === '') {
            return false;
        }

        $expected = hash('sha512',
            (string) ($payload['order_id'] ?? '')
            .(string) ($payload['status_code'] ?? '')
            .(string) ($payload['gross_amount'] ?? '')
            .$serverKey
        );

        return hash_equals($expected, $given);
    }

    private function http(): PendingRequest
    {
        $key = (string) config('midtrans.server_key');

        if ($key === '') {
            throw new MidtransException('MIDTRANS_SERVER_KEY belum diatur di .env.');
        }

        return Http::withBasicAuth($key, '')
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('midtrans.timeout'))
            ->baseUrl($this->baseUrl());
    }

    private function send(callable $call): array
    {
        try {
            /** @var Response $response */
            $response = $call();
        } catch (ConnectionException $e) {
            throw new MidtransException('Tidak dapat terhubung ke Midtrans.', 0, $e);
        }

        if ($response->status() === 401) {
            throw new MidtransException('Autentikasi Midtrans gagal. Periksa Server Key dan mode sandbox/production.');
        }

        if ($response->serverError()) {
            throw new MidtransException('Midtrans error (HTTP '.$response->status().').');
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new MidtransException('Respons Midtrans tidak valid.');
        }

        return $body;
    }
}