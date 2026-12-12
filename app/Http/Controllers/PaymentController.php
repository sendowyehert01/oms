<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\MoneyAmount;
use App\OrderEntries;
use App\PaymentEntries;
use App\PaymentReceiptStorage;
use App\PaymentTerm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentEntries $paymentEntries,
        private readonly OrderEntries $orderEntries,
        private readonly PaymentReceiptStorage $receiptStorage,
    ) {}

    public function index(Request $request, Order $order): Response|RedirectResponse
    {
        Gate::authorize('view', $order);

        if ($request->header('X-Payment-Dialog') === '1') {
            return $this->paymentView($request, $order, inDialog: true, activeTab: 'transactions');
        }

        return to_route('orders.show', ['order' => $order, 'from' => 'workspace'] + $request->only('search', 'payment', 'page'))
            ->withFragment('payments-heading')
            ->withHeaders(['Cache-Control' => 'private, no-store', 'Vary' => 'X-Payment-Dialog']);
    }

    public function create(Request $request, Order $order): Response
    {
        Gate::authorize('recordPayment', $order);

        return $this->paymentView($request, $order, inDialog: $request->header('X-Payment-Dialog') === '1');
    }

    private function paymentView(Request $request, Order $order, bool $inDialog, string $activeTab = 'payment'): Response
    {
        $order->loadMissing('customer');
        $summary = $this->paymentEntries->summary($order);
        $orderNumber = $this->orderEntries->number($order->id, $order->order_date->toDateString());
        $canRecordPayment = $summary['balance_in_cents'] > 0 && Gate::allows('recordPayment', $order);
        if (! $canRecordPayment) {
            $activeTab = 'transactions';
        }
        $submissionKey = $inDialog ? null : $request->old('submission_key');
        $submissionKey = is_string($submissionKey) && Str::isUuid($submissionKey) ? $submissionKey : (string) Str::uuid();
        $paymentTypes = Payment::TYPES;
        $receiptUploadsAvailable = $this->receiptStorage->available();
        $term = $order->paymentTerm();
        $firstPayment = $summary['total_paid_in_cents'] === 0;
        $forceFullPayment = $term === PaymentTerm::Cod;
        $requiredDownpaymentInCents = $term === PaymentTerm::Downpayment && $firstPayment
            ? PaymentTerm::downpaymentInCents($summary['total_amount_in_cents'])
            : null;
        $defaultPaymentType = $forceFullPayment ? 'full_payment' : 'down_payment';
        $defaultAmount = $forceFullPayment
            ? MoneyAmount::decimal($summary['balance_in_cents'])
            : ($requiredDownpaymentInCents === null ? '' : MoneyAmount::decimal($requiredDownpaymentInCents));

        return response()->view($inDialog ? 'orders.workspace.payment' : 'orders.payment', compact(
            'order', 'summary', 'orderNumber', 'submissionKey', 'paymentTypes', 'receiptUploadsAvailable',
            'term', 'firstPayment', 'forceFullPayment', 'requiredDownpaymentInCents', 'defaultPaymentType', 'defaultAmount', 'inDialog',
            'canRecordPayment', 'activeTab',
        ))->withHeaders(['Cache-Control' => 'private, no-store', 'Vary' => 'X-Payment-Dialog']);
    }

    public function store(StorePaymentRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        try {
            $this->paymentEntries->create($order->id, $request->validated(), $request->user());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('orders.payments.create', ['order' => $order]));
        } catch (AuthorizationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'The payment could not be saved. Please try again.'], 503);
            }

            return to_route('orders.payments.create', ['order' => $order])
                ->withInput()->with('error', 'The payment could not be saved. Please try again.');
        }

        $message = 'Payment recorded successfully.';
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return to_route('orders.show', ['order' => $order])->with('success', $message);
    }
}
