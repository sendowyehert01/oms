<?php

use App\AuditAction;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\OrderStatus;
use App\PaymentTerm;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

pest()->use(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->withoutVite();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function workspaceOrderPayload(array $overrides = []): array
{
    return array_replace([
        'submission_key' => (string) Str::uuid(),
        'order_date' => '2026-11-02',
        'target_delivery_date' => '2026-11-16',
        'terms_of_payment' => PaymentTerm::Downpayment->value,
        'status' => OrderStatus::Pending->value,
        'items' => [
            ['product_name' => 'Plastic bags', 'quantity' => '2', 'unit' => 'pcs', 'unit_price' => '9.95'],
            ['product_name' => 'Packaging film', 'quantity' => '1.25', 'unit' => 'kgs', 'unit_price' => '3.10'],
        ],
    ], $overrides);
}

/** @return list<array<string, string>> */
function workspaceSpecifiedItems(int $count): array
{
    return array_map(static fn (int $number): array => [
        'product_name' => 'Specified packaging '.$number,
        'quantity' => '1.25',
        'unit' => 'kgs',
        'unit_price' => '3.10',
        'material_color' => 'LDPE / teal',
        'size' => '8 x 12 inches',
        'print_design_colors' => 'QA mark / 2 colors',
        'sealing' => 'Others',
        'sealing_other' => 'Custom double seal',
        'puncher' => 'Others',
        'puncher_other' => 'Custom oval punch',
        'customization_notes' => 'Bundle '.$number.' separately.',
    ], range(1, $count));
}

function ordersWorkspaceXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

test('the workspace list, workspace save, and classic list require login', function (string $method, string $path): void {
    $this->call($method, $path)->assertRedirectToRoute('login');
})->with([
    'workspace list' => ['GET', '/orders'],
    'workspace save' => ['POST', '/orders/workspace'],
    'classic list' => ['GET', '/orders/classic'],
]);

test('the workspace client picker returns 401 for guests', function (): void {
    $this->getJson('/orders/clients')->assertUnauthorized();
});

test('the workspace shows the requested columns, scoped row actions, and one inline creation dialog for :dataset', function (bool $isAdmin, array $expectedActions): void {
    $staff = User::factory()->create();
    $actor = $isAdmin ? User::factory()->admin()->create() : $staff;
    $client = Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Alder & Sons Packaging']);
    $order = Order::factory()->for($client)->for($staff, 'creator')
        ->hasItems(1, ['quantity' => '1 pcs', 'unit_price' => '1000.00'])->create();
    $otherStaff = User::factory()->create();
    $otherClient = Customer::factory()->for($otherStaff, 'creator')->create(['company_name' => 'Harbor Private Packaging']);
    Order::factory()->for($otherClient)->for($otherStaff, 'creator')
        ->hasItems(1, ['quantity' => '1 pcs', 'unit_price' => '1000.00'])->create();
    $context = ['search' => 'Packaging', 'page' => 1, 'payment' => 'balance_due'];

    $response = $this->actingAs($actor)->get(route('orders.workspace.index', $context))->assertOk();

    $xpath = ordersWorkspaceXPath($response->getContent());
    $headers = iterator_to_array($xpath->query('//table[not(ancestor::dialog)]/thead/tr/th'));
    expect(array_map(fn (DOMElement $header): string => trim($header->textContent), $headers))
        ->toBe(['Order No.', 'Customer Name', 'Order Date', 'Order Status', 'Total Amount', 'Actions']);
    $response->assertSee($client->company_name)->assertDontSee($client->company_name, false);
    $rows = $xpath->query('//table[not(ancestor::dialog)]/tbody/tr');
    expect($rows->length)->toBe($isAdmin ? 2 : 1);
    $actionsCell = $xpath->query('//tbody/tr[td[normalize-space(.)="Alder & Sons Packaging"]]/*[last()]')->item(0);
    expect($actionsCell)->toBeInstanceOf(DOMElement::class);
    $menu = $xpath->query('.//details[not(@open) and summary[normalize-space(.)="Actions"]]', $actionsCell)->item(0);
    expect($menu)->toBeInstanceOf(DOMElement::class);
    $actions = $xpath->query('.//a | .//button', $menu);
    $labels = array_map(fn (DOMElement $action): string => trim($action->textContent), iterator_to_array($actions));
    expect($labels)->toEqualCanonicalizing($expectedActions);
    $view = Request::create($xpath->query('.//a[@data-view-order]', $menu)->item(0)->getAttribute('href'));
    expect($view->getPathInfo())->toBe(route('orders.show', ['order' => $order], absolute: false));
    expect($view->query())->toEqual(['from' => 'workspace', 'search' => 'Packaging', 'page' => '1', 'payment' => 'balance_due']);
    $paymentLink = $xpath->query('.//a[@data-record-order-payment]', $menu)->item(0);
    expect($paymentLink)->toBeInstanceOf(DOMElement::class);
    expect(Request::create($paymentLink->getAttribute('href'))->getPathInfo())
        ->toBe(route('orders.payments.create', ['order' => $order], absolute: false));
    $transactionsLink = $xpath->query('.//a[@data-order-transactions]', $menu)->item(0);
    expect($transactionsLink)->toBeInstanceOf(DOMElement::class);
    $transactions = Request::create($transactionsLink->getAttribute('href'));
    expect($transactions->getPathInfo())->toBe(route('orders.payments.index', ['order' => $order], absolute: false));
    expect($transactions->query('search'))->toBe('Packaging');
    expect($transactions->query('payment'))->toBe('balance_due');
    expect($transactions->query('page'))->toBe('1');
    if ($isAdmin) {
        $delete = Request::create($xpath->query('.//button[@data-delete-url]', $menu)->item(0)->getAttribute('data-delete-url'));
        expect($delete->getPathInfo())->toBe(route('orders.destroy', ['order' => $order], absolute: false));
        expect($delete->query())->toEqual($view->query());
    }

    $dialogs = $xpath->query('//dialog[@id="create-order-dialog"]');
    expect($dialogs->length)->toBe(1);
    $dialog = $dialogs->item(0);
    expect($xpath->query('.//dialog | .//*[@role="dialog"]', $dialog)->length)->toBe(0);
    $form = $xpath->query('.//form[.//*[@name="customer_id"]]', $dialog)->item(0);
    expect($form)->toBeInstanceOf(DOMElement::class);
    expect(strtolower($form->getAttribute('method')))->toBe('post');
    expect(Request::create($form->getAttribute('action'))->getPathInfo())->toBe('/orders/workspace');

    foreach ([
        'Create order' => ['Client', 'Order information', 'Order items'],
        'Item fields' => ['Details', 'Specifications', 'Finishing'],
    ] as $tabListLabel => $tabLabels) {
        $tabs = $xpath->query('.//*[@role="tablist" and @aria-label="'.$tabListLabel.'" and not(ancestor::template)]/*[@role="tab"]', $form);
        expect(array_map(fn (DOMElement $tab): string => trim($tab->textContent), iterator_to_array($tabs)))->toBe($tabLabels);

        foreach ($tabs as $index => $tab) {
            $panel = $xpath->query('.//*[@role="tabpanel" and @id="'.$tab->getAttribute('aria-controls').'"]', $form)->item(0);
            expect($panel)->toBeInstanceOf(DOMElement::class);
            expect($panel->getAttribute('aria-labelledby'))->toBe($tab->getAttribute('id'));
            expect($tab->getAttribute('aria-selected'))->toBe($index === 0 ? 'true' : 'false');
            expect($tab->getAttribute('tabindex'))->toBe($index === 0 ? '0' : '-1');
            expect($panel->hasAttribute('hidden'))->toBe($index !== 0);
        }
    }

    expect($xpath->query('.//*[@data-client-status and @role="status" and @hidden] | .//*[@data-client-results and @hidden]', $form)->length)->toBe(2);

    $information = $xpath->query('.//section[h3[normalize-space(.)="Order information"]]', $form)->item(0);
    expect($information)->toBeInstanceOf(DOMElement::class);
    expect($xpath->query('.//select[@name="terms_of_payment"]', $information)->length)->toBe(1);
    expect($xpath->query('.//input[@name="payment_due_date"]', $information)->length)->toBe($isAdmin ? 1 : 0);
})->with([
    'administrators' => [true, ['View', 'Record payment', 'Transactions', 'Delete']],
    'staff' => [false, ['View', 'Record payment', 'Transactions']],
]);

test('the classic list still links to the original customer-choice wizard', function (): void {
    expect(route('orders.index', absolute: false))->toBe('/orders/classic');
    $this->actingAs(User::factory()->create())->get(route('orders.index'))->assertOk()
        ->assertSee('href="'.e(route('orders.create')).'"', false)
        ->assertDontSee('id="create-order-dialog"', false);
    $this->get(route('orders.create'))->assertOk()->assertSee('Is this an existing customer?');
});

test('viewing an order from the workspace preserves its list return link and payment access', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $order = Order::factory()->for($client)->for($staff, 'creator')->hasItems(1)->create();
    $context = ['search' => 'Packaging & Sons', 'page' => 2];
    $paymentUrl = route('orders.payments.create', ['order' => $order]);

    $this->actingAs($staff)->get(route('orders.show', ['order' => $order, 'from' => 'workspace'] + $context))
        ->assertOk()->assertSee('href="'.e(route('orders.workspace.index', $context)).'"', false)
        ->assertSee('href="'.e($paymentUrl), false);
    $this->get($paymentUrl)->assertOk();
});

test('only an administrator can delete a workspace order and the action returns to the filtered workspace', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $order = Order::factory()->for($client)->for($staff, 'creator')->hasItems(1)->create();
    $context = ['search' => 'Packaging & Sons', 'page' => 2];
    $deleteUrl = route('orders.destroy', ['order' => $order, 'from' => 'workspace'] + $context);

    $this->actingAs($staff)->deleteJson($deleteUrl, ['confirmed' => true])->assertForbidden();
    $this->assertModelExists($order);

    $this->actingAs(User::factory()->admin()->create())->deleteJson($deleteUrl, ['confirmed' => true])
        ->assertOk()->assertJsonPath('redirect_url', route('orders.workspace.index', $context));
    $this->assertModelMissing($order);
});

test('the client picker returns ten projected rows per page in company and ID order', function (): void {
    $last = Customer::factory()->create(['company_name' => 'Workspace Zulu']);
    $sameCompany = Customer::factory()->count(11)->create(['company_name' => 'Workspace Alder']);
    Customer::factory()->create(['company_name' => 'Unrelated client']);
    $fields = ['id', 'company_name', 'contact_person', 'contact_number'];

    $firstPage = $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('orders.workspace.clients', ['search' => 'Workspace']))
        ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('per_page', 10)
        ->assertJsonMissingPath('total')->assertJsonMissingPath('last_page');

    expect($firstPage->json('data'))->toEqual($sameCompany->take(10)->map(fn (Customer $client): array => $client->only($fields))->all());
    $nextPage = $firstPage->json('next_page_url');
    expect($nextPage)->toBeString();
    $secondPage = $this->getJson($nextPage)->assertOk()->assertJsonPath('current_page', 2)
        ->assertJsonCount(2, 'data')->assertJsonPath('next_page_url', null);
    expect($secondPage->json('data'))->toEqual([$sameCompany->last()->only($fields), $last->only($fields)]);
});

test('the client picker searches by :dataset within the staff and administrator scopes', function (string $search): void {
    $staff = User::factory()->create();
    $details = [
        'company_name' => 'Northwind Laminates',
        'contact_person' => 'Rosa Juniper',
        'contact_number' => '09175124058',
    ];
    $own = Customer::factory()->for($staff, 'creator')->create($details);
    $other = Customer::factory()->for(User::factory(), 'creator')->create($details);
    $unassigned = Customer::factory()->create($details);
    Customer::factory()->for($staff, 'creator')->create();
    $lookup = route('orders.workspace.clients', ['search' => $search]);

    $staffResults = $this->actingAs($staff)->getJson($lookup)->assertOk();
    $adminResults = $this->actingAs(User::factory()->admin()->create())->getJson($lookup)->assertOk();

    expect(array_column($staffResults->json('data'), 'id'))->toBe([$own->id]);
    expect(array_column($adminResults->json('data'), 'id'))->toBe([$own->id, $other->id, $unassigned->id]);
})->with([
    'company name' => ['northwind'],
    'contact person' => ['juniper'],
    'contact number' => ['5124058'],
]);

test('the client picker matches exact numeric IDs within the actor’s scope', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create(['id' => 4107, 'contact_number' => '09170000001']);
    Customer::factory()->for($staff, 'creator')->create(['id' => 41070, 'contact_number' => '09170000002']);
    $other = Customer::factory()->for(User::factory(), 'creator')->create(['id' => 41071, 'contact_number' => '09170000003']);

    $response = $this->actingAs($staff)->getJson(route('orders.workspace.clients', ['search' => (string) $client->id]));

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $client->id);
    $this->getJson(route('orders.workspace.clients', ['search' => (string) $other->id]))->assertOk()->assertJsonCount(0, 'data');
});

test('the client picker treats :dataset as a literal in a company search', function (string $search, string $matchingName, string $otherName): void {
    $staff = User::factory()->create();
    $matching = Customer::factory()->for($staff, 'creator')->create(['company_name' => $matchingName]);
    Customer::factory()->for($staff, 'creator')->create(['company_name' => $otherName]);

    $this->actingAs($staff)->getJson(route('orders.workspace.clients', ['search' => $search]))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matching->id);
})->with([
    'a percent sign' => ['100%', '100% Packaging', '100 Extra Packaging'],
    'an underscore' => ['Label_A', 'Label_A Packaging', 'LabelXA Packaging'],
]);

test('the workspace saves multiple items and payment terms without recording a payment and safely handles a retry', function (): void {
    $admin = User::factory()->admin()->create();
    $client = Customer::factory()->for(User::factory(), 'creator')->create(['company_name' => 'Alder Packaging & Film']);
    $context = ['search' => 'Packaging & Film', 'page' => 2];
    $data = workspaceOrderPayload(['customer_id' => $client->id, 'payment_due_date' => '2026-11-23']);
    $store = route('orders.workspace.store', $context);

    $this->actingAs($admin)->post($store, $data)
        ->assertRedirectToRoute('orders.workspace.index', $context)->assertSessionHasNoErrors();
    $this->post($store, $data)->assertRedirectToRoute('orders.workspace.index', $context)->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    expect($order->customer_id)->toBe($client->id);
    expect($order->created_by)->toBe($admin->id);
    expect($order->order_date->toDateString())->toBe('2026-11-02');
    expect($order->target_delivery_date->toDateString())->toBe('2026-11-16');
    expect($order->payment_due_date->toDateString())->toBe('2026-11-23');
    expect($order->terms_of_payment)->toBe(PaymentTerm::Downpayment->value);
    expect($order->status)->toBe(OrderStatus::Pending->value);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'product_name' => 'Plastic bags', 'quantity' => '2 pcs', 'unit_price' => '9.95']);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'product_name' => 'Packaging film', 'quantity' => '1.25 kgs', 'unit_price' => '3.10']);
    $this->assertDatabaseCount('order_items', 2);
    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('order_status_histories', 1);
    $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::OrderCreated->value, 'subject_id' => $order->id]);
    $this->assertDatabaseCount('audit_logs', 1);
    $this->get(route('orders.workspace.index', ['search' => 'Packaging & Film']))->assertOk()
        ->assertSee($client->company_name)->assertSee('23.78');
});

test('workspace save accepts 100 fully specified items in one JSON field', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $items = workspaceSpecifiedItems(100);
    $data = workspaceOrderPayload(['customer_id' => $client->id, 'items' => json_encode($items, JSON_THROW_ON_ERROR)]);

    $this->actingAs($staff)->post(route('orders.workspace.store'), $data)
        ->assertRedirectToRoute('orders.workspace.index')->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    expect($order->customer_id)->toBe($client->id);
    expect($order->items()->orderBy('id')->pluck('product_name')->all())->toBe(array_column($items, 'product_name'));
    $this->assertDatabaseHas('order_items', [...$items[99], 'order_id' => $order->id, 'quantity' => '1.25 kgs']);
    $this->assertDatabaseCount('payments', 0);
});

test('workspace save rejects 101 fully specified JSON items without creating an order', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $data = workspaceOrderPayload(['customer_id' => $client->id, 'items' => json_encode(workspaceSpecifiedItems(101), JSON_THROW_ON_ERROR)]);

    $this->actingAs($staff)->post(route('orders.workspace.store'), $data)
        ->assertRedirectToRoute('orders.workspace.index', ['create' => 1])->assertSessionHasErrors('items');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('workspace save requires a visible saved client even when new-client fields are submitted', function (array $customerInput): void {
    $staff = User::factory()->create();
    $data = workspaceOrderPayload([
        'customer_name' => 'Unsaved Packaging',
        'contact_person' => 'Alex Cruz',
        'address' => '123 Market Street',
        'contact_number' => '09123456789',
        ...$customerInput,
    ]);
    $store = route('orders.workspace.store', ['search' => 'Packaging', 'page' => 2]);

    $this->actingAs($staff)->post($store, $data)
        ->assertRedirectToRoute('orders.workspace.index', ['create' => 1, 'search' => 'Packaging', 'page' => 2])
        ->assertSessionHasErrors('customer_id');

    $this->assertDatabaseMissing('customers', ['company_name' => 'Unsaved Packaging']);
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
    $this->assertDatabaseCount('payments', 0);
})->with([
    'missing ID' => [[]],
    'unknown ID' => [['customer_id' => 999999]],
    'owned by other staff' => [fn (): array => ['customer_id' => Customer::factory()->for(User::factory(), 'creator')->create()->id]],
    'unassigned client' => [fn (): array => ['customer_id' => Customer::factory()->create()->id]],
]);

test('workspace save rejects :dataset before writing any order or payment', function (string $field, mixed $value): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $data = workspaceOrderPayload(['customer_id' => $client->id, $field => $value]);

    $this->actingAs($staff)->post(route('orders.workspace.store'), $data)->assertSessionHasErrors($field);

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
    $this->assertDatabaseCount('payments', 0);
})->with([
    'a payment due date from staff' => ['payment_due_date', '2026-11-23'],
    'unsupported payment terms' => ['terms_of_payment', '90 days'],
    'a non-pending starting status' => ['status', OrderStatus::Completed->value],
    'a submission with no items' => ['items', []],
    'malformed item JSON' => ['items', '[{"product_name":'],
]);

test('a rejected workspace order with :dataset restores the selected client and both items for retry', function (bool $encodeItems): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Restored Client Packaging']);
    $context = ['search' => 'Packaging', 'page' => 2];
    $store = route('orders.workspace.store', $context);
    $data = workspaceOrderPayload(['customer_id' => $client->id]);
    $data['items'][1]['customization_notes'] = 'Pack by twos & label <front>.';
    $invalid = $data;
    $invalid['items'][0]['quantity'] = '1.25';
    if ($encodeItems) {
        $invalid['items'] = json_encode($invalid['items'], JSON_THROW_ON_ERROR);
        $data['items'] = json_encode($data['items'], JSON_THROW_ON_ERROR);
    }

    $failed = $this->actingAs($staff)->post($store, $invalid)
        ->assertRedirectToRoute('orders.workspace.index', ['create' => 1] + $context)
        ->assertSessionHasErrors('items.0.quantity')
        ->assertSessionHasInput('submission_key', $data['submission_key'])
        ->assertSessionHasInput('customer_id', $client->id)
        ->assertSessionHasInput('order_date', $data['order_date'])
        ->assertSessionHasInput('items');
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);

    $this->withCookie(config('session.cookie'), session()->getId());
    $restored = $this->get($failed->headers->get('Location'))->assertOk()->assertSee($client->company_name);
    $xpath = ordersWorkspaceXPath($restored->getContent());
    $dialog = $xpath->query('//dialog[@id="create-order-dialog"]')->item(0);
    expect($dialog)->toBeInstanceOf(DOMElement::class);
    expect($dialog->hasAttribute('data-auto-open'))->toBeTrue();
    expect($dialog->hasAttribute('data-restored'))->toBeTrue();
    expect($xpath->evaluate('string(.//input[@name="customer_id"]/@value)', $dialog))->toBe((string) $client->id);
    expect($xpath->evaluate('string(.//input[@name="order_date"]/@value)', $dialog))->toBe($data['order_date']);
    expect($xpath->evaluate('string(.//select[@name="terms_of_payment"]/option[@selected]/@value)', $dialog))
        ->toBe($data['terms_of_payment']);
    expect($xpath->evaluate('string(.//input[@name="items[0][quantity]"]/@value)', $dialog))->toBe('1.25');
    expect($xpath->evaluate('string(.//input[@name="items[1][product_name]"]/@value)', $dialog))->toBe('Packaging film');
    expect($xpath->evaluate('string(.//input[@name="items[1][unit_price]"]/@value)', $dialog))->toBe('3.10');
    expect($xpath->evaluate('string(.//textarea[@name="items[1][customization_notes]"])', $dialog))->toBe('Pack by twos & label <front>.');

    $this->post($store, $data)->assertRedirectToRoute('orders.workspace.index', $context)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('orders', ['customer_id' => $client->id, 'created_by' => $staff->id, 'payment_due_date' => null]);
    $this->assertDatabaseCount('order_items', 2);
    $this->assertDatabaseCount('payments', 0);
})->with([
    'array items' => [false],
    'JSON-encoded items' => [true],
]);

test('a failed item write rolls back the workspace order and leaves its input available to retry', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $context = ['search' => 'Packaging', 'page' => 2];
    $store = route('orders.workspace.store', $context);
    $data = workspaceOrderPayload(['customer_id' => $client->id]);
    Exceptions::fake();
    DB::unprepared("CREATE TRIGGER fail_workspace_item_insert BEFORE INSERT ON order_items WHEN NEW.product_name = 'Packaging film' BEGIN SELECT RAISE(ABORT, 'Unable to save workspace item'); END");

    try {
        $this->actingAs($staff)->post($store, $data)
            ->assertRedirectToRoute('orders.workspace.index', ['create' => 1] + $context)
            ->assertSessionHasErrors('order')
            ->assertSessionHasInput('customer_id', $client->id)
            ->assertSessionHasInput('items', $data['items']);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        Exceptions::assertReported(QueryException::class);
    } finally {
        DB::unprepared('DROP TRIGGER fail_workspace_item_insert');
    }

    $this->post($store, $data)->assertRedirectToRoute('orders.workspace.index', $context)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_items', 2);
    $this->assertDatabaseCount('payments', 0);
});
