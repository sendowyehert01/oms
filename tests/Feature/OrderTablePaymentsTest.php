<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\OrderEntries;
use App\PaymentEntries;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

pest()->use(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['payment-receipts.storage' => 'local']);
});

function orderTablePaymentOrder(User $owner, string $companyName): Order
{
    $customer = Customer::factory()->for($owner, 'creator')->create(['company_name' => $companyName]);

    return Order::factory()->for($customer)->for($owner, 'creator')
        ->hasItems(1, ['quantity' => '1 pcs', 'unit_price' => '1000.00'])
        ->create(['order_date' => '2026-12-01']);
}

/** @param array<string, mixed> $overrides @return array<string, mixed> */
function orderTablePaymentPayload(array $overrides = []): array
{
    return array_replace([
        'submission_key' => (string) Str::uuid(),
        'amount' => '400.00',
        'payment_date' => '2026-12-04',
        'payment_type' => 'down_payment',
    ], $overrides);
}

function orderTablePaymentXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function assertOrderTablePaymentTabs(DOMXPath $xpath): void
{
    expect($xpath->query('//button[@role="tab"]')->length)->toBe(3);

    foreach (['payment' => 'Payment', 'receipt' => 'Receipt', 'transactions' => 'Transactions'] as $key => $label) {
        $tab = $xpath->query('//button[@role="tab" and @id="record-tab-'.$key.'"]')->item(0);
        $panel = $xpath->query('//*[@role="tabpanel" and @id="record-panel-'.$key.'"]')->item(0);
        expect($tab)->toBeInstanceOf(DOMElement::class);
        expect($panel)->toBeInstanceOf(DOMElement::class);
        expect(trim($tab->textContent))->toBe($label);
        expect($tab->getAttribute('aria-controls'))->toBe($panel->getAttribute('id'));
        expect($panel->getAttribute('aria-labelledby'))->toBe($tab->getAttribute('id'));
    }
}

test('the workspace defaults to all scoped orders and filters unpaid and partially paid balances', function (): void {
    $staff = User::factory()->create();
    $unpaid = orderTablePaymentOrder($staff, 'QA Unpaid Order');
    $partial = orderTablePaymentOrder($staff, 'QA Partial Order');
    $paid = orderTablePaymentOrder($staff, 'QA Paid Order');
    orderTablePaymentOrder(User::factory()->create(), 'QA Private Order');
    Payment::factory()->for($partial)->create(['amount' => '400.00']);
    Payment::factory()->for($paid)->create(['amount' => '1000.00', 'payment_type' => 'full_payment']);

    $all = $this->actingAs($staff)->get(route('orders.workspace.index'))->assertOk()
        ->assertSee('All orders')->assertSee('QA Unpaid Order')->assertSee('QA Partial Order')
        ->assertSee('QA Paid Order')->assertDontSee('QA Private Order');
    $xpath = orderTablePaymentXPath($all->getContent());
    expect($xpath->query('//dialog[@data-payment-dialog]')->length)->toBe(1);
    expect($xpath->query('//tbody/tr[td[normalize-space(.)="QA Paid Order"]]//a[@data-record-order-payment]')->length)->toBe(0);
    foreach (['QA Unpaid Order' => $unpaid, 'QA Partial Order' => $partial, 'QA Paid Order' => $paid] as $name => $order) {
        $transactions = $xpath->query('//tbody/tr[td[normalize-space(.)="'.$name.'"]]//a[@data-order-transactions and normalize-space(.)="Transactions"]');
        expect($transactions->length)->toBe(1);
        expect(Request::create($transactions->item(0)->getAttribute('href'))->getPathInfo())
            ->toBe(route('orders.payments.index', $order, absolute: false));
    }

    $totalCell = $xpath->query('//tbody/tr[td[normalize-space(.)="QA Partial Order"]]/td[last() - 1]')->item(0);
    expect($totalCell)->toBeInstanceOf(DOMElement::class);
    expect($totalCell->textContent)->toMatch('/1,000\.00.*Partially paid.*600\.00|1,000\.00.*600\.00.*Partially paid/si');

    $this->get(route('orders.workspace.index', ['payment' => 'balance_due']))->assertOk()
        ->assertSee('QA Unpaid Order')->assertSee('QA Partial Order')
        ->assertDontSee('QA Paid Order')->assertDontSee('QA Private Order');
});

test('the modal fragment has three tabs and explains unavailable receipt storage while retaining the classic fields', function (bool $receiptsConfigured): void {
    if (! $receiptsConfigured) {
        config([
            'payment-receipts.storage' => 'supabase',
            'payment-receipts.supabase.url' => null,
            'payment-receipts.supabase.secret_key' => null,
        ]);
    }

    $staff = User::factory()->create();
    $order = orderTablePaymentOrder($staff, 'QA Payment Form');
    $context = ['search' => 'Payment & Supply', 'payment' => 'balance_due', 'page' => 2];
    $fragmentUrl = route('orders.payments.create', ['order' => $order, 'from' => 'workspace'] + $context);
    $fragment = $this->actingAs($staff)->get($fragmentUrl, ['X-Payment-Dialog' => '1'])->assertOk()
        ->assertDontSee('<html', false);
    $classic = $this->get(route('orders.payments.create', $order))->assertOk()->assertSee('4. Payment details');

    $fragmentXPath = orderTablePaymentXPath($fragment->getContent());
    assertOrderTablePaymentTabs($fragmentXPath);
    expect($fragmentXPath->evaluate('string(//*[@id="record-tab-payment"]/@aria-selected)'))->toBe('true');
    $receiptPanel = $fragmentXPath->query('//*[@id="record-panel-receipt"]')->item(0);
    expect($fragmentXPath->query('.//input[@name="receipt"]', $receiptPanel)->length)->toBe($receiptsConfigured ? 1 : 0);
    if (! $receiptsConfigured) {
        expect($receiptPanel->textContent)->toMatch('/receipt.*(?:unavailable|not available|not configured)/is');
    }

    foreach ([$fragment, $classic] as $response) {
        $xpath = orderTablePaymentXPath($response->getContent());
        $form = $xpath->query('//form[.//*[@name="amount"]]')->item(0);
        expect($form)->toBeInstanceOf(DOMElement::class);
        expect(Request::create($form->getAttribute('action'))->getPathInfo())
            ->toBe(route('orders.payments.store', $order, absolute: false));
        expect(strtolower($form->getAttribute('method')))->toBe('post');
        expect($form->getAttribute('enctype'))->toBe('multipart/form-data');
        expect($xpath->query('.//*[@name="_token"] | .//*[@name="payment_type"] | .//*[@name="payment_date"]', $form)->length)->toBe(3);
        expect($xpath->query('.//input[@name="receipt"]', $form)->length)->toBe($receiptsConfigured ? 1 : 0);
    }
})->with([
    'local receipt storage' => [true],
    'unconfigured receipt storage' => [false],
]);

test('settled order Transactions are read-only and use date and ID order with exact running balances and receipts', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA History Installments');
    $receiptPath = 'payment-receipts/'.Str::uuid().'.pdf';
    $contents = '%PDF-1.4'."\n".'QA history receipt';
    Storage::disk('local')->put($receiptPath, $contents);

    $later = Payment::factory()->for($order)->create(['payment_date' => '2026-12-06', 'amount' => '200.75']);
    $withReceipt = Payment::factory()->for($order)->create([
        'payment_date' => '2026-12-02', 'amount' => '100.25',
        'receipt_storage' => 'local', 'receipt_path' => $receiptPath, 'receipt_name' => 'history-receipt.pdf',
        'receipt_mime_type' => 'application/pdf', 'receipt_size' => strlen($contents), 'receipt_sha256' => hash('sha256', $contents),
    ]);
    $sameDate = Payment::factory()->for($order)->create(['payment_date' => '2026-12-02', 'amount' => '120.50']);
    Payment::factory()->count(8)->for($order)->create(['payment_date' => '2026-12-08', 'amount' => '10.00']);
    Payment::factory()->for($order)->create(['payment_date' => '2026-12-09', 'amount' => '498.50', 'payment_type' => 'full_payment']);

    $number = app(OrderEntries::class)->number($order->id, '2026-12-01');
    $receiptUrl = route('orders.payments.receipt', ['order' => $order, 'payment' => $withReceipt]);
    expect(route('orders.payments.index', $order, absolute: false))->toBe('/orders/'.$order->id.'/payments');
    $response = $this->actingAs($owner)->get(route('orders.payments.index', $order), ['X-Payment-Dialog' => '1'])
        ->assertOk()->assertDontSee('<html', false)->assertSee('Transactions')->assertSee($number)->assertSee('QA History Installments')
        ->assertSee('1,000.00')->assertSee('0.00')->assertSee('No receipt')
        ->assertSee(Payment::TYPES['down_payment'])->assertSeeInOrder(['100.25', '899.75', '120.50', '779.25']);

    $payments = app(PaymentEntries::class)->summary($order)['payments'];
    expect(array_slice(array_column($payments, 'id'), 0, 3))->toBe([$withReceipt->id, $sameDate->id, $later->id]);
    expect(array_column($payments, 'balance_after_in_cents'))->toBe([
        89975, 77925, 57850, 56850, 55850, 54850, 53850, 52850, 51850, 50850, 49850, 0,
    ]);
    $xpath = orderTablePaymentXPath($response->getContent());
    assertOrderTablePaymentTabs($xpath);
    expect($xpath->evaluate('string(//*[@id="record-tab-transactions"]/@aria-selected)'))->toBe('true');
    $pages = $xpath->query('//*[@id="record-panel-transactions"]//*[@data-transaction-page]');
    expect($pages->length)->toBe(6);
    foreach ($pages as $index => $page) {
        expect($xpath->query('./li', $page)->length)->toBe(2);
        expect($page->hasAttribute('hidden'))->toBe($index !== 0);
    }
    expect($xpath->query('//*[@id="record-panel-transactions"]//a[@href="'.$receiptUrl.'"]')->length)->toBe(1);
    expect($xpath->query('//button[@type="submit" and not(ancestor-or-self::*[@hidden])]')->length)->toBe(0);
    $download = $this->get($receiptUrl)->assertOk()->assertDownload('history-receipt.pdf');
    expect($download->streamedContent())->toBe($contents);
    $this->assertDatabaseCount('payments', 12);
});

test('empty Transactions and the bookmarked payment history fallback follow order view access and retain list context', function (): void {
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Empty History');
    $context = ['search' => 'QA Empty & History', 'payment' => 'balance_due', 'page' => '2'];
    $url = route('orders.payments.index', ['order' => $order] + $context);
    $fragment = ['X-Payment-Dialog' => '1'];

    $this->get($url)->assertRedirectToRoute('login');
    $this->get($url, $fragment)->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get($url)->assertNotFound();
    $this->get($url, $fragment)->assertNotFound();

    $this->actingAs($owner);
    $legacy = $this->get($url)->assertRedirect();
    $location = $legacy->headers->get('Location');
    $detailsRequest = Request::create($location);
    expect($detailsRequest->getPathInfo())->toBe(route('orders.show', $order, absolute: false));
    expect($detailsRequest->query())->toEqual(['from' => 'workspace'] + $context);
    expect(parse_url($location, PHP_URL_FRAGMENT))->toBe('payments-heading');
    $details = $this->get($detailsRequest->getUri())->assertOk()->assertSee('id="payments-heading"', false);
    $backLink = orderTablePaymentXPath($details->getContent())->query('//a[normalize-space(.)="Back to Orders"]')->item(0);
    expect($backLink)->toBeInstanceOf(DOMElement::class);
    $back = Request::create($backLink->getAttribute('href'));
    expect($back->getPathInfo())->toBe(route('orders.workspace.index', absolute: false));
    expect($back->query())->toEqual($context);

    $response = $this->get($url, $fragment)->assertOk()->assertDontSee('<html', false)->assertSee('QA Empty History');
    $xpath = orderTablePaymentXPath($response->getContent());
    assertOrderTablePaymentTabs($xpath);
    $transactions = $xpath->query('//*[@id="record-panel-transactions"]')->item(0);
    expect($transactions->textContent)->toMatch('/\bno (?:payments|transactions)\b/i');
    $this->actingAs(User::factory()->admin()->create())->get($url, $fragment)->assertOk()->assertSee('QA Empty History');
    $this->assertDatabaseCount('payments', 0);
});

test('the payment fragment and JSON save enforce the existing order ownership policy', function (): void {
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Owner Payment');
    $create = route('orders.payments.create', $order);
    $store = route('orders.payments.store', $order);
    $fragment = ['X-Payment-Dialog' => '1'];
    $json = ['Accept' => 'application/json'];

    $this->actingAs(User::factory()->create());
    $this->get($create, $fragment)->assertNotFound();
    $this->post($store, orderTablePaymentPayload(), $json)->assertNotFound();
    $this->assertDatabaseCount('payments', 0);

    $this->actingAs(User::factory()->admin()->create());
    $this->get($create, $fragment)->assertOk();
    $this->post($store, orderTablePaymentPayload(), $json)->assertSuccessful()->assertJsonStructure(['message']);
    $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount' => '400.00']);
});

test('partial and full JSON payments refresh the filtered result with its page clamped after settlement', function (): void {
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Scope Page Two');
    $customer = Customer::factory()->for($owner, 'creator')->create(['company_name' => 'QA Scope Other']);
    Order::factory()->count(10)->for($customer)->for($owner, 'creator')
        ->hasItems(1, ['quantity' => '1 pcs', 'unit_price' => '1000.00'])->create();
    $list = route('orders.workspace.index', ['search' => 'QA Scope', 'payment' => 'balance_due', 'page' => 2]);
    $store = route('orders.payments.store', $order);
    $json = ['Accept' => 'application/json'];
    $fragment = ['X-Orders-Fragment' => '1'];

    $this->actingAs($owner)->get($list)->assertOk()->assertSee('Page 2')->assertSee('QA Scope Page Two');
    $this->post($store, orderTablePaymentPayload(['expected_balance_in_cents' => '100000']), $json)
        ->assertSuccessful()->assertJsonStructure(['message']);
    $this->get($list, $fragment)->assertOk()->assertSee('QA Scope Page Two')
        ->assertSee('Partially paid')->assertSee('600.00')->assertSee('Page 2');

    $this->post($store, orderTablePaymentPayload([
        'expected_balance_in_cents' => '60000',
        'amount' => '600.00',
        'payment_type' => 'full_payment',
    ]), $json)->assertSuccessful()->assertJsonStructure(['message']);
    $this->assertDatabaseCount('payments', 2);

    $refreshed = $this->get($list, $fragment)->assertOk()->assertDontSee('QA Scope Page Two')
        ->assertSee('Showing 1 to 10 of 10 orders')->assertSee('Page 1');
    $xpath = orderTablePaymentXPath($refreshed->getContent());
    $section = $xpath->query('//*[@data-orders-list]')->item(0);
    expect($section)->toBeInstanceOf(DOMElement::class);
    $listUrl = Request::create($section->getAttribute('data-list-url'));
    expect($listUrl->query('payment'))->toBe('balance_due');
    expect($listUrl->query('search'))->toBe('QA Scope');
    expect((int) $listUrl->query('page', '1'))->toBe(1);
});

test('a previously opened JSON payment form rejects an otherwise valid amount after the balance changes', function (): void {
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Stale Payment');
    $store = route('orders.payments.store', $order);
    $json = ['Accept' => 'application/json'];
    $stale = orderTablePaymentPayload(['amount' => '100.00', 'expected_balance_in_cents' => '100000']);

    $this->actingAs($owner)->post($store, orderTablePaymentPayload(['amount' => '200.00']), $json)
        ->assertSuccessful()->assertJsonStructure(['message']);
    $this->post($store, $stale, $json)->assertUnprocessable()->assertJsonValidationErrors('expected_balance_in_cents');

    $this->assertDatabaseCount('payments', 1);
    $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'amount' => '200.00']);
    $this->assertDatabaseMissing('payments', ['submission_key' => $stale['submission_key']]);
});

test('retrying the same JSON payment with a receipt records one payment and stores one file', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Retry Payment');
    $data = orderTablePaymentPayload(['expected_balance_in_cents' => '100000']);
    $contents = '%PDF-1.4'."\n".'QA test receipt';
    $this->actingAs($owner);

    foreach (range(1, 2) as $attempt) {
        $this->post(route('orders.payments.store', $order), [
            ...$data, 'receipt' => UploadedFile::fake()->createWithContent('qa-receipt.pdf', $contents),
        ], ['Accept' => 'application/json'])->assertSuccessful()->assertJsonStructure(['message']);
    }

    $payment = Payment::query()->sole();
    expect($payment->order_id)->toBe($order->id);
    expect($payment->amount)->toBe('400.00');
    expect($payment->receipt_name)->toBe('qa-receipt.pdf');
    Storage::disk('local')->assertCount('payment-receipts', 1);
    expect(Storage::disk('local')->get($payment->receipt_path))->toBe($contents);
});

test('invalid JSON payment fields and receipt return Laravel validation errors without writing', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Invalid Payment');
    $this->actingAs($owner)->post(route('orders.payments.store', $order), orderTablePaymentPayload([
        'amount' => '0.00',
        'receipt' => UploadedFile::fake()->createWithContent('receipt.txt', 'Invalid receipt'),
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['amount', 'receipt']);

    $this->assertDatabaseCount('payments', 0);
    Storage::disk('local')->assertEmpty();
});

test('the filtered SQLite list preserves the last cent of a maximum-size order balance', function (): void {
    $owner = User::factory()->create();
    $customer = Customer::factory()->for($owner, 'creator')->create(['company_name' => 'QA Exact Cent Order']);
    $order = Order::factory()->for($customer)->for($owner, 'creator')->create(['order_date' => '2026-12-01']);
    OrderItem::factory()->count(100)->for($order)->create(['quantity' => '100000000 pcs', 'unit_price' => '999999.99']);
    Payment::factory()->for($order)->create(['amount' => '9999999899999999.99']);

    $entries = app(OrderEntries::class);
    $orders = $entries->workspacePage($owner, 'QA Exact Cent', true);
    expect($orders->total())->toBe(1);
    expect($orders->items()[0]['total_amount_in_cents'])->toBe(999_999_990_000_000_000);
    expect($orders->items()[0]['balance_in_cents'])->toBe(1);
    expect($orders->items()[0]['payment_status'])->toBe('Partially paid');

    $this->actingAs($owner)->post(route('orders.payments.store', $order), orderTablePaymentPayload([
        'amount' => '0.01', 'payment_type' => 'full_payment', 'expected_balance_in_cents' => '1',
    ]), ['Accept' => 'application/json'])->assertSuccessful();
    expect($entries->workspacePage($owner, 'QA Exact Cent', true)->total())->toBe(0);
});

test('workspace search finds a partial case-insensitive formatted order number', function (): void {
    $owner = User::factory()->create();
    $order = orderTablePaymentOrder($owner, 'QA Matching Number');
    orderTablePaymentOrder($owner, 'QA Other Number');
    $suffix = str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
    $orders = app(OrderEntries::class)->workspacePage($owner, 'rD-2026-'.$suffix, true);
    expect(array_column($orders->items(), 'number'))->toBe(['ORD-2026-'.$suffix]);
});

test('workspace balance search handles :dataset in the customer name', function (string $search, string $match, string $other): void {
    $owner = User::factory()->create();
    orderTablePaymentOrder($owner, $match);
    orderTablePaymentOrder($owner, $other);
    $orders = app(OrderEntries::class)->workspacePage($owner, $search, true);
    expect(array_column($orders->items(), 'customer_name'))->toBe([$match]);
})->with([
    'percent sign' => ['100%', 'QA 100% Film', 'QA 100X Film'],
    'underscore' => ['Label_A', 'QA Label_A', 'QA LabelXA'],
    'accented lowercase with literal wildcards' => ['álvarez_%', 'QA ÁLVAREZ_% Films', 'QA ÁLVAREZ XX Films'],
]);
