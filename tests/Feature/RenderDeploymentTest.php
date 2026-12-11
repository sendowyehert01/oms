<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

pest()->use(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->withoutVite();
});

test('the health endpoint boots without opening the configured database connection', function (): void {
    $defaultConnection = config('database.default');
    config(['database.default' => 'unavailable']);

    try {
        $response = $this->get('/up');
    } finally {
        config(['database.default' => $defaultConnection]);
    }

    $response->assertOk();
});

test('configured proxy headers generate HTTPS links behind the Render load balancer', function (): void {
    config(['trustedproxy.proxies' => '*']);
    $this->actingAs(User::factory()->create());

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443', 'X-Forwarded-Host' => 'untrusted.example'])
        ->get('http://oms.example.test/orders');

    $response->assertOk()
        ->assertSee('action="https://oms.example.test/orders"', false)
        ->assertSee('action="https://oms.example.test/orders/workspace"', false)
        ->assertSee('href="https://oms.example.test/orders/classic"', false)
        ->assertDontSee('untrusted.example');
});

test('unconfigured proxies cannot change the scheme of local application links', function (): void {
    config(['trustedproxy.proxies' => null]);
    $this->actingAs(User::factory()->create());

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
        ->get('http://oms.example.test/orders');

    $response->assertOk()->assertSee('action="http://oms.example.test/orders"', false);
});

test('database sessions retain validation errors and entered values between form requests', function (): void {
    config(['session.driver' => 'database']);
    $this->actingAs(User::factory()->create());
    $choice = $this->get(route('orders.create'))->assertOk();
    $key = $choice->viewData('submissionKey');
    $this->withCookie(config('session.cookie'), session()->getId());

    $response = $this->post(route('orders.creation.select-customer'), [
        'submission_key' => $key,
        'customer_type' => 'new',
        'customer_name' => 'Retained test customer',
    ]);

    $response->assertRedirectToRoute('orders.creation.customer', ['type' => 'new', 'draft' => $key])->assertSessionHasErrors('contact_person');
    $this->get(route('orders.creation.customer', ['type' => 'new', 'draft' => $key]))->assertOk()->assertSee('value="Retained test customer"', false);
    $this->post(route('orders.creation.select-customer'), [
        'submission_key' => $key,
        'customer_type' => 'new',
        'customer_name' => 'Retained test customer',
        'contact_person' => 'Test Contact',
        'address' => '123 Market Street',
        'contact_number' => '09123456789',
    ])->assertRedirectToRoute('orders.creation.details', ['draft' => $key]);
    $this->post(route('orders.store'), ['submission_key' => $key])->assertSessionHasErrors('items');
    $this->get(route('orders.creation.details', ['draft' => $key]))->assertOk()->assertSee('Retained test customer')->assertSee('Add at least one item to the order.');
    $this->assertDatabaseCount('sessions', 1);
    $this->assertDatabaseCount('orders', 0);
});

test('database sessions retain saved order deletion feedback after JSON requests', function (): void {
    config(['session.driver' => 'database']);
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->hasItems(1)->create(['order_date' => '2026-10-31']);
    $this->actingAs($admin);
    $this->get(route('orders.index'))->assertOk();
    $this->withCookie(config('session.cookie'), session()->getId());

    $response = $this->deleteJson(route('orders.destroy', ['order' => $order]), ['confirmed' => true]);

    $response->assertOk()->assertSessionHas('success', 'Order ORD-2026-0001 deleted successfully.');
    $this->get(route('orders.index'))->assertOk()
        ->assertSee('No orders yet')
        ->assertSee('Showing 0 to 0 of 0 orders')
        ->assertDontSee('Sample orders');
    $this->get(route('orders.show', ['order' => $order]))->assertNotFound();
    $this->assertAuthenticatedAs($admin);
    $this->assertModelExists($admin);
    $this->assertDatabaseEmpty('orders');
    $this->assertDatabaseEmpty('order_items');
    $this->assertDatabaseCount('sessions', 1);
});

test('the PostgreSQL connection accepts a Render internal database URL', function (): void {
    config(['database.connections.render_pgsql' => [
        ...config('database.connections.pgsql'),
        'url' => 'postgres://test_user:test_password@postgres.internal:5432/oms_testing',
    ]]);

    $connection = DB::connection('render_pgsql');

    expect($connection->getDriverName())->toBe('pgsql');
    expect($connection->getConfig('host'))->toBe('postgres.internal');
    expect($connection->getConfig('port'))->toBe(5432);
    expect($connection->getDatabaseName())->toBe('oms_testing');
    expect($connection->getConfig('username'))->toBe('test_user');
});
