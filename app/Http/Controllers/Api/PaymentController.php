<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Payment\CreatePaymentRequest;
use App\Http\Requests\Api\Payment\PaymentWebhookRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PhotographerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * Initiate or retrieve a pending payment for a client's booking.
     */
    public function pay(CreatePaymentRequest $request, Booking $booking): JsonResponse
    {
        if ($booking->client_id !== $request->user()->id) {
            return $this->errorResponse('Anda tidak memiliki akses untuk membayar booking ini.', 403);
        }

        $validated = $request->validated();

        return DB::transaction(function () use ($booking, $validated): JsonResponse {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if ($lockedBooking->status === 'expired' || ($lockedBooking->status === 'pending_payment' && $lockedBooking->end_at?->isPast())) {
                if ($lockedBooking->status !== 'expired') {
                    $lockedBooking->update(['status' => 'expired']);
                }

                return $this->errorResponse('Booking sudah kedaluwarsa.', 409);
            }

            if ($lockedBooking->status !== 'pending_payment') {
                return $this->errorResponse('Booking tidak dalam status pending_payment.', 409);
            }

            $gateway = $validated['gateway'] ?? 'photogo_pay';
            $paymentMethod = $validated['payment_method'];

            $payment = Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->latest()
                ->first();

            if ($payment) {
                $payment->update([
                    'gateway' => $gateway,
                    'payment_method' => $paymentMethod,
                    'amount' => $lockedBooking->total_amount,
                ]);
            } else {
                $payment = Payment::create([
                    'booking_id' => $lockedBooking->id,
                    'order_code' => $this->generateUniqueOrderCode(),
                    'gateway' => $gateway,
                    'payment_method' => $paymentMethod,
                    'amount' => $lockedBooking->total_amount,
                    'status' => 'pending',
                ]);
            }

            return $this->successResponse([
                'payment' => $payment->fresh(),
                'order_code' => $payment->order_code,
                'booking_status' => $lockedBooking->status,
                'instructions' => $this->buildInstructions($payment),
            ], 'Instruksi pembayaran berhasil dibuat', 201);
        });
    }

    /**
     * Handle payment gateway callback/webhook idempotently.
     */
    public function webhook(PaymentWebhookRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $secret = (string) config('services.payment_webhook.secret', '');

        if ($secret !== '') {
            $provided = (string) ($validated['signature'] ?? $request->header('X-Webhook-Signature', ''));
            $expectedHmac = hash_hmac('sha256', $validated['order_code'].'|'.$validated['status'], $secret);

            if (! hash_equals($secret, $provided) && ! hash_equals($expectedHmac, $provided)) {
                return $this->errorResponse('Signature webhook tidak valid.', 401);
            }
        }

        return DB::transaction(function () use ($validated): JsonResponse {
            $payment = Payment::query()
                ->where('order_code', $validated['order_code'])
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return $this->errorResponse('Data pembayaran tidak ditemukan.', 404);
            }

            $booking = Booking::query()
                ->whereKey($payment->booking_id)
                ->lockForUpdate()
                ->first();

            if ($payment->status === 'paid') {
                return $this->successResponse([
                    'payment' => $payment,
                    'booking' => $booking,
                ], 'Pembayaran sudah terkonfirmasi sebelumnya', 200);
            }

            if ($validated['status'] === 'paid') {
                if ($booking->status !== 'pending_payment') {
                    return $this->errorResponse('Booking sudah tidak berstatus pending_payment.', 409);
                }

                $profile = PhotographerProfile::query()
                    ->whereKey($booking->photographer_profile_id)
                    ->lockForUpdate()
                    ->first();

                $payment->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);

                $booking->update([
                    'status' => 'confirmed',
                ]);

                $profile->increment('held_balance', (int) $booking->total_amount);

                return $this->successResponse([
                    'payment' => $payment->fresh(),
                    'booking' => $booking->fresh(),
                ], 'Pembayaran berhasil dikonfirmasi', 200);
            }

            $payment->update([
                'status' => $validated['status'],
            ]);

            if ($validated['status'] === 'expired' && $booking->status === 'pending_payment') {
                $booking->update([
                    'status' => 'expired',
                ]);
            }

            return $this->successResponse([
                'payment' => $payment->fresh(),
                'booking' => $booking->fresh(),
            ], 'Status pembayaran berhasil diperbarui', 200);
        });
    }

    /**
     * Check payment and booking status for authorized participants.
     */
    public function status(Request $request, Booking $booking): JsonResponse
    {
        if (! $booking->isAccessibleBy($request->user())) {
            return $this->errorResponse('Anda tidak memiliki akses ke status pembayaran booking ini.', 403);
        }

        $payments = $booking->payments()->latest()->get();

        return $this->successResponse([
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'booking_status' => $booking->status,
            'total_amount' => $booking->total_amount,
            'latest_payment' => $payments->first(),
            'payments' => $payments,
        ], 'Status pembayaran berhasil diambil', 200);
    }

    /**
     * Build payment reference instructions by payment method.
     *
     * @return array<string, mixed>
     */
    private function buildInstructions(Payment $payment): array
    {
        return [
            'payment_method' => $payment->payment_method,
            'gateway' => $payment->gateway,
            'reference_code' => $payment->order_code,
            'amount' => $payment->amount,
            'note' => match ($payment->payment_method) {
                'virtual_account' => 'Selesaikan transfer ke Virtual Account menggunakan kode referensi.',
                'qris' => 'Scan QRIS sebelum batas waktu pembayaran berakhir.',
                'ewallet' => 'Konfirmasi pembayaran melalui aplikasi e-wallet Anda.',
                default => 'Selesaikan pembayaran sesuai instruksi gateway.',
            },
        ];
    }

    /**
     * Generate a unique payment order code.
     */
    private function generateUniqueOrderCode(): string
    {
        do {
            $code = 'PAY-'.now()->format('YmdHis').'-'.strtoupper(Str::random(6));
        } while (Payment::where('order_code', $code)->exists());

        return $code;
    }
}
