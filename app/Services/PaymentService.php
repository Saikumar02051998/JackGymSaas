<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\PaymentGatewayLog;
use App\Notifications\InAppNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        protected RazorpayService $razorpay,
        protected MembershipService $memberships,
        protected NotificationService $notifications,
        protected MoneyCalculator $money,
    ) {}

    public function createForMembership(Client $client, Membership $membership, array $data): Payment
    {
        return DB::transaction(function () use ($client, $membership, $data) {
            $outstanding = $this->money->outstanding($membership);
            $amount = round((float) ($data['amount'] ?? $outstanding), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            $net = $this->money->paymentNet($amount, $discount);

            if ($net <= 0) {
                throw ValidationException::withMessages(['amount' => 'The payment total must be more than zero.']);
            }

            if ($net > $outstanding + 0.01) {
                throw ValidationException::withMessages([
                    'amount' => 'The payment is more than the amount due ('.money($outstanding).').',
                ]);
            }

            $payment = Payment::create([
                'gym_id' => $client->gym_id,
                'payment_no' => next_sequence(Payment::class, 'payment_no', 'PAY-', $client->gym_id),
                'client_id' => $client->id,
                'membership_id' => $membership->id,
                'plan_id' => $membership->plan_id,
                'amount' => $amount,
                'discount' => $discount,
                'tax' => $this->money->includedTax($net),
                'final_amount' => $net,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'transaction_id' => $data['transaction_id'] ?? null,
                'gateway' => $data['gateway'] ?? null,
                'status' => 'pending',
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'created_by' => auth()->id(),
                'notes' => $data['notes'] ?? null,
            ]);

            $payment->transactions()->create([
                'transaction_type' => 'create',
                'amount' => $payment->final_amount,
                'status' => 'pending',
                'gateway' => $data['gateway'] ?? null,
            ]);

            audit_log('payment.created', 'payments', $payment->id, "Payment {$payment->payment_no} created for {$client->display_name}");

            return $payment;
        });
    }

    public function createGeneral(Client $client, array $data): Payment
    {
        return DB::transaction(function () use ($client, $data) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            $net = $this->money->paymentNet($amount, $discount);

            if ($net <= 0) {
                throw ValidationException::withMessages(['amount' => 'The payment total must be more than zero.']);
            }

            $payment = Payment::create([
                'gym_id' => $client->gym_id,
                'payment_no' => next_sequence(Payment::class, 'payment_no', 'PAY-', $client->gym_id),
                'client_id' => $client->id,
                'amount' => $amount,
                'discount' => $discount,
                'tax' => $this->money->includedTax($net),
                'final_amount' => $net,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'transaction_id' => $data['transaction_id'] ?? null,
                'status' => 'pending',
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'created_by' => auth()->id(),
                'notes' => $data['notes'] ?? null,
            ]);

            $payment->transactions()->create([
                'transaction_type' => 'create',
                'amount' => $payment->final_amount,
                'status' => 'pending',
            ]);

            audit_log('payment.created', 'payments', $payment->id, "General payment {$payment->payment_no} created for {$client->display_name}");

            return $payment;
        });
    }

    public function createRazorpayOrder(Payment $payment, array $extra = []): array
    {
        if ($payment->status !== 'pending') {
            return ['success' => false, 'message' => 'Payment is not in pending state.'];
        }

        $receipt = Str::limit($payment->payment_no, 40, '');

        $result = $this->razorpay->createOrder([
            'amount' => (int) round($payment->final_amount * 100),
            'currency' => gym_setting('currency', 'INR'),
            'receipt' => $receipt,
            'notes' => [
                'payment_no' => $payment->payment_no,
                'client' => $payment->client?->display_name ?? '',
                'gym' => current_gym()?->name ?? '',
            ],
            'expire_by' => now()->addMinutes((int) gym_setting('razorpay_order_minutes', 30))->timestamp,
        ]);

        if (! $result['success']) {
            return $result;
        }

        $order = $result['order'];

        $payment->update([
            'gateway' => 'razorpay',
            'gateway_reference' => $order['id'],
            'status' => 'processing',
        ]);

        $payment->transactions()->create([
            'transaction_type' => 'authorize',
            'amount' => $payment->final_amount,
            'status' => 'processing',
            'gateway' => 'razorpay',
            'gateway_reference' => $order['id'],
            'payload' => $order,
        ]);

        PaymentGatewayLog::create([
            'payment_id' => $payment->id,
            'gateway' => 'razorpay',
            'event' => 'order.created',
            'payload' => $order,
        ]);

        return ['success' => true, 'order' => $order, 'payment' => $payment];
    }

    public function verifyAndComplete(Payment $payment, string $razorpayPaymentId, string $razorpayOrderId, string $signature): array
    {
        return DB::transaction(function () use ($payment, $razorpayPaymentId, $razorpayOrderId, $signature) {
            if ($payment->status === 'success') {
                return ['success' => true, 'payment' => $payment, 'already' => true];
            }

            $valid = $this->razorpay->verifyPaymentSignature([
                'razorpay_order_id' => $razorpayOrderId,
                'razorpay_payment_id' => $razorpayPaymentId,
                'razorpay_signature' => $signature,
            ]);

            if (! $valid) {
                $payment->update(['status' => 'failed']);

                $payment->transactions()->create([
                    'transaction_type' => 'verify',
                    'amount' => $payment->final_amount,
                    'status' => 'failed',
                    'gateway' => 'razorpay',
                    'gateway_reference' => $razorpayPaymentId,
                    'payload' => ['razorpay_payment_id' => $razorpayPaymentId],
                ]);

                PaymentGatewayLog::create([
                    'payment_id' => $payment->id,
                    'gateway' => 'razorpay',
                    'event' => 'signature.verification_failed',
                    'payload' => ['razorpay_payment_id' => $razorpayPaymentId],
                ]);

                audit_log('payment.failed', 'payments', $payment->id, "Payment {$payment->payment_no} failed signature verification");

                return ['success' => false, 'message' => 'Payment verification failed.'];
            }

            $gatewayPayment = $this->razorpay->fetchPayment($razorpayPaymentId);

            if (! $gatewayPayment || ($gatewayPayment['status'] ?? '') !== 'captured') {
                $payment->update(['status' => 'failed']);

                return ['success' => false, 'message' => 'Payment was not captured by gateway.'];
            }

            $this->completePayment($payment, [
                'transaction_id' => $razorpayPaymentId,
                'gateway_reference' => $razorpayPaymentId,
                'gateway' => 'razorpay',
            ], 'verified');

            PaymentGatewayLog::create([
                'payment_id' => $payment->id,
                'gateway' => 'razorpay',
                'event' => 'payment.captured',
                'payload' => $gatewayPayment,
            ]);

            return ['success' => true, 'payment' => $payment];
        });
    }

    public function handleWebhook(string $event, array $payload): array
    {
        $entity = $payload['payment']['entity'] ?? [];
        $paymentId = $entity['id'] ?? null;
        $amountPaise = isset($entity['amount']) ? (int) $entity['amount'] : null;

        PaymentGatewayLog::create([
            'gateway' => 'razorpay',
            'event' => $event,
            'payload' => $payload,
        ]);

        if (! $paymentId || ! in_array($event, ['payment.captured', 'payment.failed'], true)) {
            return ['handled' => false];
        }

        $payment = Payment::where('transaction_id', $paymentId)
            ->orWhere('gateway_reference', $paymentId)
            ->first();

        if (! $payment) {
            return ['handled' => false];
        }

        if ($event === 'payment.captured' && $payment->status === 'processing') {
            $expectedPaise = (int) round((float) $payment->final_amount * 100);

            // A paid order must match the amount we asked for.
            if ($amountPaise !== null && $amountPaise !== $expectedPaise) {
                Log::warning('Razorpay webhook amount mismatch', [
                    'payment' => $payment->payment_no,
                    'expected' => $expectedPaise,
                    'received' => $amountPaise,
                ]);

                return ['handled' => false, 'reason' => 'amount_mismatch'];
            }

            $this->completePayment($payment, [
                'transaction_id' => $paymentId,
                'gateway_reference' => $paymentId,
                'gateway' => 'razorpay',
            ], 'webhook');

            return ['handled' => true, 'payment' => $payment->payment_no];
        }

        if ($event === 'payment.failed' && in_array($payment->status, ['pending', 'processing'], true)) {
            $payment->update(['status' => 'failed']);
        }

        return ['handled' => false];
    }

    public function completePayment(Payment $payment, array $gatewayData = [], string $source = 'manual', bool $createInvoice = true): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayData, $source, $createInvoice) {
            if ($payment->status === 'success') {
                return $payment;
            }

            $payment->update(array_merge([
                'status' => 'success',
                'transaction_id' => $gatewayData['transaction_id'] ?? $payment->transaction_id,
                'gateway_reference' => $gatewayData['gateway_reference'] ?? $payment->gateway_reference,
                'gateway' => $gatewayData['gateway'] ?? $payment->gateway,
            ]));

            $payment->transactions()->create([
                'transaction_type' => 'capture',
                'amount' => $payment->final_amount,
                'status' => 'success',
                'gateway' => $payment->gateway,
                'gateway_reference' => $payment->gateway_reference,
                'payload' => $gatewayData,
            ]);

            $invoice = $createInvoice ? $this->generateInvoice($payment) : $payment->invoice;

            if ($invoice) {
                $payment->update(['invoice_id' => $invoice->id]);
            }

            if ($payment->membership) {
                $this->memberships->activateOnPayment($payment->membership);
            }

            $outstanding = $payment->membership ? $this->money->outstanding($payment->membership->fresh()) : 0;
            $tail = $outstanding > 0 ? ' Balance due '.money($outstanding).'.' : '';

            $user = $payment->client?->user;

            if ($user) {
                $user->notify(new InAppNotification(
                    'Payment successful',
                    "Payment {$payment->payment_no} of ".money($payment->final_amount).' received.'.($invoice ? " Invoice {$invoice->invoice_no} generated." : '').$tail,
                    'success',
                    $invoice ? route('client.invoices.show', $invoice) : route('client.payments.index')
                ));
            }

            $this->notifications->paymentReceivedByStaff(
                $payment->gym_id,
                $payment->client?->display_name ?? 'a client',
                money($payment->final_amount),
                $payment->payment_no,
                $payment->id
            );

            audit_log('payment.completed', 'payments', $payment->id, "Payment {$payment->payment_no} completed ({$source})");

            return $payment;
        });
    }

    public function markManualUpiPending(Payment $payment, string $transactionId): Payment
    {
        $payment->update([
            'transaction_id' => $transactionId,
            'status' => 'processing',
            'payment_method' => 'upi',
        ]);

        audit_log('payment.upi_submitted', 'payments', $payment->id, "UPI transaction {$transactionId} submitted for {$payment->payment_no}");

        return $payment;
    }

    public function refund(Payment $payment, ?float $amount = null, float $advanceFee = 0, string $notes = ''): array
    {
        return DB::transaction(function () use ($payment, $amount, $advanceFee, $notes) {
            if (! in_array($payment->status, ['success', 'partially_refunded'], true)) {
                return ['success' => false, 'message' => 'Only a successful payment can be refunded.'];
            }

            $refundable = $this->money->refundable($payment);

            if ($refundable <= 0) {
                return ['success' => false, 'message' => 'This payment has no amount left to refund.'];
            }

            $refundAmount = round((float) ($amount ?? $refundable), 2);
            $advanceFee = round(max(0, $advanceFee), 2);

            if ($refundAmount <= 0) {
                return ['success' => false, 'message' => 'The refund amount must be more than zero.'];
            }

            if ($refundAmount > $refundable + 0.01) {
                return ['success' => false, 'message' => 'The refund is more than the amount left to refund ('.money($refundable).').'];
            }

            if ($advanceFee > $refundAmount) {
                return ['success' => false, 'message' => 'The advance fee cannot be more than the refund amount.'];
            }

            $netAmount = round($refundAmount - $advanceFee, 2);
            $refundReference = null;

            if ($netAmount > 0 && $payment->gateway === 'razorpay' && $payment->transaction_id) {
                $result = $this->razorpay->refund($payment->transaction_id, $netAmount);

                if (! $result['success']) {
                    return $result;
                }

                $refundReference = $result['refund']['id'] ?? null;
            }

            $isFull = $refundAmount + 0.009 >= $refundable;
            $note = 'Refund: '.money($refundAmount).($advanceFee > 0 ? ' (advance fee kept '.money($advanceFee).', paid back '.money($netAmount).')' : '').($notes !== '' ? ' - '.$notes : '');

            $payment->update([
                'status' => $isFull ? 'refunded' : 'partially_refunded',
                'notes' => ($payment->notes ? $payment->notes."\n" : '').$note,
            ]);

            $payment->transactions()->create([
                'transaction_type' => 'refund',
                'amount' => $netAmount,
                'advance_fee' => $advanceFee,
                'status' => 'success',
                'gateway' => $payment->gateway,
                'gateway_reference' => $refundReference,
                'payload' => [
                    'refund_requested' => $refundAmount,
                    'advance_fee' => $advanceFee,
                    'paid_back' => $netAmount,
                ],
            ]);

            if ($payment->invoice) {
                $payment->invoice->update(['status' => $isFull ? 'refunded' : 'issued']);
            }

            if ($payment->membership) {
                $this->memberships->syncPaymentStatus($payment->membership->fresh());
            }

            audit_log(
                'payment.refunded',
                'payments',
                $payment->id,
                "Payment {$payment->payment_no}: refund ".money($refundAmount).', advance fee kept '.money($advanceFee).', paid back '.money($netAmount)
            );

            return ['success' => true, 'payment' => $payment];
        });
    }

    public function markInvoicePaid(Invoice $invoice, ?float $amount = null): ?Payment
    {
        return DB::transaction(function () use ($invoice, $amount) {
            $membership = $invoice->membership;
            $payment = null;

            if ($membership) {
                $outstanding = $this->money->outstanding($membership);

                if ($outstanding > 0) {
                    $payment = $this->createForMembership($invoice->client, $membership, [
                        'amount' => $amount ?? $outstanding,
                        'payment_method' => 'cash',
                        'payment_date' => now()->toDateString(),
                        'notes' => 'Invoice '.$invoice->invoice_no.' marked paid',
                    ]);

                    $this->completePayment($payment, [], 'invoice', false);
                    $payment->update(['invoice_id' => $invoice->id]);
                }
            }

            $invoice->update(['status' => 'paid', 'paid_at' => now()]);

            audit_log('invoice.marked_paid', 'invoices', $invoice->id, "Invoice {$invoice->invoice_no} marked paid");

            return $payment;
        });
    }

    public function generateInvoice(Payment $payment): Invoice
    {
        $prefix = (string) gym_setting('invoice_prefix', 'INV');

        $invoice = Invoice::create([
            'gym_id' => $payment->gym_id,
            'invoice_no' => next_sequence(Invoice::class, 'invoice_no', $prefix, $payment->gym_id),
            'client_id' => $payment->client_id,
            'membership_id' => $payment->membership_id,
            'payment_id' => $payment->id,
            'subtotal' => $payment->amount,
            'discount' => $payment->discount,
            'tax' => $payment->tax,
            'grand_total' => $payment->final_amount,
            'status' => 'paid',
            'paid_at' => now(),
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'created_by' => auth()->id(),
            'notes' => 'Auto-generated from payment '.$payment->payment_no,
        ]);

        $invoice->items()->create([
            'description' => $payment->plan?->name ?? 'Gym membership',
            'quantity' => 1,
            'unit_price' => $payment->amount,
            'amount' => $payment->amount,
        ]);

        audit_log('invoice.created', 'invoices', $invoice->id, "Invoice {$invoice->invoice_no} generated");

        return $invoice;
    }
}
