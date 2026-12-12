<?php

namespace App;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentEntries
{
    public function __construct(private readonly PaymentReceiptStorage $receiptStorage, private readonly AuditRecorder $audit) {}

    public static function status(int $totalInCents, int $paidInCents): string
    {
        return $paidInCents >= $totalInCents ? 'Fully paid' : ($paidInCents > 0 ? 'Partially paid' : 'Unpaid');
    }

    /**
     * @return array{total_amount_in_cents: int, total_paid_in_cents: int, balance_in_cents: int, status: string, payments: list<array{id: int, date: string, amount_in_cents: int, balance_after_in_cents: int, type: string, receipt_name: ?string, receipt_url: ?string}>}
     */
    public function summary(Order $order): array
    {
        $order->loadMissing(['items', 'payments']);
        $totalInCents = $order->items->sum(fn (OrderItem $item): int => $item->subtotalInCents());
        $paidInCents = 0;
        $payments = [];
        foreach ($order->payments->sortBy([['payment_date', 'asc'], ['id', 'asc']]) as $payment) {
            $amountInCents = MoneyAmount::inCents($payment->amount);
            $paidInCents += $amountInCents;
            $payments[] = [
                'id' => $payment->id,
                'date' => $payment->payment_date->toDateString(),
                'amount_in_cents' => $amountInCents,
                'balance_after_in_cents' => max(0, $totalInCents - $paidInCents),
                'type' => Payment::TYPES[$payment->payment_type] ?? $payment->payment_type,
                'receipt_name' => $payment->receipt_name,
                'receipt_url' => $payment->receipt_path === null ? null : route('orders.payments.receipt', ['order' => $order, 'payment' => $payment]),
            ];
        }

        return [
            'total_amount_in_cents' => $totalInCents,
            'total_paid_in_cents' => $paidInCents,
            'balance_in_cents' => max(0, $totalInCents - $paidInCents),
            'status' => self::status($totalInCents, $paidInCents),
            'payments' => $payments,
        ];
    }

    /** @param array{submission_key: string, amount: string|int|float, payment_date: string, payment_type: string, expected_balance_in_cents?: int|string, receipt?: ?UploadedFile} $data */
    public function create(int $orderId, array $data, ?User $actor = null): Payment
    {
        $receipt = $data['receipt'] ?? null;
        $storedReceipt = null;

        try {
            return DB::transaction(function () use ($orderId, $data, $receipt, $actor, &$storedReceipt): Payment {
                $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

                if ($actor !== null) {
                    Gate::forUser($actor)->authorize('recordPayment', $order);
                }

                $amountInCents = MoneyAmount::inCents((string) $data['amount']);
                $existingPayment = Payment::query()->where('submission_key', $data['submission_key'])->first();

                if ($existingPayment !== null) {
                    if ($existingPayment->order_id !== $order->id
                        || MoneyAmount::inCents($existingPayment->amount) !== $amountInCents
                        || $existingPayment->payment_date->toDateString() !== $data['payment_date']
                        || $existingPayment->payment_type !== $data['payment_type']
                        || ($receipt !== null && $existingPayment->receipt_sha256 !== hash('sha256', $receipt->getContent()))) {
                        throw ValidationException::withMessages(['submission_key' => 'This payment form was already used. Reload the page to record a new payment.']);
                    }

                    return $existingPayment;
                }

                $summary = $this->summary($order);
                $balanceInCents = $summary['balance_in_cents'];

                if (isset($data['expected_balance_in_cents']) && (int) $data['expected_balance_in_cents'] !== $balanceInCents) {
                    throw ValidationException::withMessages(['expected_balance_in_cents' => 'The balance changed. Review the updated balance before recording this payment.']);
                }

                if ($balanceInCents === 0) {
                    throw ValidationException::withMessages(['amount' => 'This order has no remaining balance.']);
                }

                if ($amountInCents > $balanceInCents) {
                    throw ValidationException::withMessages(['amount' => 'The amount must not exceed the remaining balance.']);
                }

                if ($data['payment_type'] === 'full_payment' && $amountInCents !== $balanceInCents) {
                    throw ValidationException::withMessages(['amount' => 'Fully Paid must equal the remaining balance.']);
                }

                if ($data['payment_type'] === 'down_payment' && $amountInCents === $balanceInCents) {
                    throw ValidationException::withMessages(['payment_type' => 'Choose Fully Paid when settling the remaining balance.']);
                }

                $term = $order->paymentTerm();
                if ($term === PaymentTerm::Cod && $data['payment_type'] !== 'full_payment') {
                    throw ValidationException::withMessages(['payment_type' => 'COD orders require a Fully Paid entry for the remaining balance.']);
                }
                if ($term === PaymentTerm::Downpayment && $summary['total_paid_in_cents'] === 0 && $amountInCents !== $balanceInCents) {
                    $requiredDownpayment = PaymentTerm::downpaymentInCents($summary['total_amount_in_cents']);
                    if ($amountInCents !== $requiredDownpayment) {
                        throw ValidationException::withMessages(['amount' => 'The first payment for a Downpayment order must be exactly 50% of the order total (PHP '.MoneyAmount::decimal($requiredDownpayment).'), or the full balance.']);
                    }
                    if ($data['payment_type'] !== 'down_payment') {
                        throw ValidationException::withMessages(['payment_type' => 'Mark the first 50% payment as Downpayment.']);
                    }
                }

                if ($receipt !== null) {
                    $storedReceipt = $this->receiptStorage->store($receipt);
                }

                $payment = $order->payments()->create([
                    'submission_key' => $data['submission_key'],
                    'amount' => MoneyAmount::decimal($amountInCents),
                    'payment_date' => $data['payment_date'],
                    'payment_type' => $data['payment_type'],
                    ...($storedReceipt ?? []),
                ]);

                if ($actor !== null) {
                    $this->audit->paymentRecorded($actor, $order, $payment);
                }

                return $payment;
            }, attempts: $receipt === null ? 3 : 1);
        } catch (Throwable $exception) {
            if ($storedReceipt !== null) {
                $this->receiptStorage->delete($storedReceipt);
            }

            throw $exception;
        }
    }
}
