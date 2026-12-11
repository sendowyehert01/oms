<?php

use App\AuditAction;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\DatabaseMigrations;

pest()->use(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->withoutVite();
});

function clientManagementXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function clientManagementDialog(DOMXPath $xpath): DOMElement
{
    $dialogs = $xpath->query('//dialog[@id="client-form-dialog"]');
    expect($dialogs->length)->toBe(1);

    return $dialogs->item(0);
}

/** @param array<string, string> $details */
function assertClientFormValues(DOMXPath $xpath, DOMElement $dialog, array $details): void
{
    foreach ($details as $field => $value) {
        $input = $xpath->query('.//*[@name="'.$field.'"]', $dialog)->item(0);
        expect($input)->toBeInstanceOf(DOMElement::class);
        $actual = $input->tagName === 'textarea' ? $input->textContent : $input->getAttribute('value');
        expect($actual)->toBe($value, 'Client form field '.$field);
    }
}

test('client management routes require authentication', function (string $method, string $name, bool $hasClient): void {
    $parameters = $hasClient ? ['client' => Customer::factory()->create()] : [];

    $this->call($method, route($name, $parameters))->assertRedirectToRoute('login');
})->with([
    'index' => ['GET', 'clients.index', false],
    'store' => ['POST', 'clients.store', false],
    'update via PUT' => ['PUT', 'clients.update', true],
    'update via PATCH' => ['PATCH', 'clients.update', true],
    'destroy' => ['DELETE', 'clients.destroy', true],
]);

test('the Clients link appears immediately before Orders in main navigation', function (): void {
    $response = $this->actingAs(User::factory()->create())->get(route('orders.index'))->assertOk();
    $links = clientManagementXPath($response->getContent())->query('//nav[@aria-label="Main navigation"]//a');
    $labels = [];
    foreach ($links as $link) {
        $labels[] = trim($link->textContent);
    }

    $position = array_search('Clients', $labels, true);
    expect($position)->toBeInt();
    expect($labels[$position + 1] ?? null)->toBe('Orders');
    expect($links->item($position)->getAttribute('href'))->toBe(route('clients.index'));
});

test('the client table shows the contact under the customer name and provides an actions menu', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Alder & Sons "North"']);
    $response = $this->actingAs($staff)->get(route('clients.index'))->assertOk();
    $xpath = clientManagementXPath($response->getContent());
    $headers = [];
    foreach ($xpath->query('//table/thead/tr/th') as $header) {
        $headers[] = mb_strtolower(trim($header->textContent));
    }
    expect($headers)->toBe(['customer name', 'address', 'contact no.', 'actions']);

    $row = $xpath->query('//table/tbody/tr')->item(0);
    expect($row)->toBeInstanceOf(DOMElement::class);
    expect($xpath->query('./*', $row)->length)->toBe(4);
    $nameCell = $xpath->query('./*[1]', $row)->item(0);
    expect($nameCell->textContent)->toContain($client->company_name, $client->contact_person);
    expect(strpos($nameCell->textContent, $client->company_name))->toBeLessThan(strpos($nameCell->textContent, $client->contact_person));
    expect($xpath->query('.//*[contains(normalize-space(.), "'.$client->contact_person.'")]', $nameCell)->length)->toBeGreaterThan(0);
    expect($xpath->evaluate('normalize-space(./*[2])', $row))->toBe($client->address);
    expect($xpath->evaluate('normalize-space(./*[3])', $row))->toBe($client->contact_number);

    $actionsCell = $xpath->query('./*[4]', $row)->item(0);
    $updateUrl = route('clients.update', ['client' => $client]);
    $destroyUrl = route('clients.destroy', ['client' => $client]);
    $menu = $xpath->query('.//details[not(@open) and summary[normalize-space(.)="Actions"]]', $actionsCell)->item(0);
    expect($menu)->toBeInstanceOf(DOMElement::class);
    $trigger = 'button[@type="button" and @data-open-client-form and @aria-controls="client-form-dialog"]';
    $update = $xpath->query('.//'.$trigger.'[normalize-space(.)="Update"]', $menu)->item(0);
    expect($update)->toBeInstanceOf(DOMElement::class);
    expect($update->getAttribute('data-update-url'))->toBe($updateUrl);
    expect(json_decode($update->getAttribute('data-client-values'), true, flags: JSON_THROW_ON_ERROR))
        ->toEqual($client->only(['company_name', 'contact_person', 'address', 'contact_number']));
    $deleteForm = $xpath->query('.//form[@action="'.$destroyUrl.'" and input[@name="_method" and @value="DELETE"]]', $menu)->item(0);
    expect($deleteForm)->toBeInstanceOf(DOMElement::class);
    expect($xpath->query('.//button[normalize-space(.)="Delete"]', $deleteForm)->length)->toBe(1);
    expect($xpath->query('//'.$trigger.'[not(@data-update-url)]')->length)->toBe(1);
    $dialog = clientManagementDialog($xpath);
    expect($dialog->hasAttribute('open'))->toBeFalse();
    expect($dialog->hasAttribute('data-open-on-error'))->toBeFalse();
    expect($xpath->evaluate('string(./form/@action)', $dialog))->toBe(route('clients.store'));
    expect($xpath->query('.//input[@name="_method" and @disabled]', $dialog)->length)->toBe(1);
    expect($xpath->query('.//button[@type="button" and normalize-space(.)="Cancel"]', $dialog)->length)->toBe(1);
});

test('staff list only their own clients and admins see clients across owners', function (): void {
    $staff = User::factory()->create();
    $ownClient = Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Cedar Packaging']);
    $otherClient = Customer::factory()->for(User::factory(), 'creator')->create(['company_name' => 'Harbor Foods', 'address' => '81 Seaside Avenue']);
    $unassignedClient = Customer::factory()->create(['company_name' => 'Legacy Catering']);

    $this->actingAs($staff)->get(route('clients.index'))->assertOk()
        ->assertSee($ownClient->company_name)
        ->assertDontSee($otherClient->company_name)
        ->assertDontSee($unassignedClient->company_name);
    $this->get(route('clients.index', ['search' => 'Seaside']))->assertOk()
        ->assertSee('Showing 0 to 0 of 0 clients')
        ->assertDontSee($otherClient->company_name);

    $this->actingAs(User::factory()->admin()->create())->get(route('clients.index'))->assertOk()
        ->assertSee($ownClient->company_name)
        ->assertSee($otherClient->company_name)
        ->assertSee($unassignedClient->company_name);
});

test('staff cannot load edit values or change clients outside their scope', function (bool $hasOwner): void {
    $owner = $hasOwner ? User::factory()->create() : null;
    $client = Customer::factory()->create(['created_by' => $owner?->id]);
    $update = Customer::factory()->raw(['company_name' => 'Unauthorized change']);
    $parameters = ['client' => $client];
    $this->actingAs(User::factory()->create());

    $this->get(route('clients.index', ['edit' => $client->id]))->assertOk()->assertDontSee($client->company_name)
        ->assertDontSee('data-open-on-error', false);
    $this->put(route('clients.update', $parameters), $update)->assertNotFound();
    $this->patch(route('clients.update', $parameters), $update)->assertNotFound();
    $this->delete(route('clients.destroy', $parameters))->assertNotFound();
    $this->assertDatabaseHas('customers', ['id' => $client->id, 'company_name' => $client->company_name]);
})->with([
    'another staff member owns the client' => [true],
    'the client is unassigned' => [false],
]);

test('staff can create a client independently and select it when starting an order', function (): void {
    $staff = User::factory()->create();
    $otherStaff = User::factory()->create();
    Customer::factory()->for($staff, 'creator')->count(11)->create(['company_name' => 'Active Packaging']);
    $context = ['search' => 'Packaging', 'page' => 2];
    $details = Customer::factory()->raw(['company_name' => 'Fresh Packaging']);
    $storeUrl = route('clients.store', $context);
    $list = $this->actingAs($staff)->get(route('clients.index', $context))->assertOk()->assertSee('Showing 11 to 11 of 11 clients');
    $xpath = clientManagementXPath($list->getContent());
    $dialog = clientManagementDialog($xpath);
    expect($xpath->evaluate('string(./form/@action)', $dialog))->toBe($storeUrl);
    assertClientFormValues($xpath, $dialog, array_fill_keys(array_keys($details), ''));

    $this->post($storeUrl, [...$details, 'created_by' => $otherStaff->id])
        ->assertRedirectToRoute('clients.index', $context)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', [...$details, 'created_by' => $staff->id]);
    $this->assertDatabaseCount('orders', 0);
    $client = Customer::query()->where('company_name', $details['company_name'])->sole();
    $this->assertDatabaseHas('audit_logs', [
        'action' => AuditAction::ClientCreated->value,
        'actor_id' => $staff->id,
        'subject_type' => 'client',
        'subject_id' => $client->id,
        'subject_name' => $client->company_name,
    ]);
    $this->get(route('clients.index'))->assertOk()->assertSee($client->company_name);

    $draft = $this->get(route('orders.create'))->assertOk()['submissionKey'];
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->get(route('orders.creation.customer', ['type' => 'existing', 'draft' => $draft, 'search' => $client->company_name]))
        ->assertOk()->assertSee('id="customer-'.$client->id.'"', false);
});

test('staff update their own clients and admins can update clients across owners', function (string $method, bool $administrator): void {
    $owner = User::factory()->create();
    $actor = $administrator ? User::factory()->admin()->create() : $owner;
    $client = Customer::factory()->for($owner, 'creator')->create();
    $context = ['search' => 'Packaging', 'page' => 2];
    $updateUrl = route('clients.update', ['client' => $client] + $context);
    $details = Customer::factory()->raw([
        'company_name' => 'Harbor Packaging',
        'contact_person' => 'Maria Santos',
        'address' => '42 Birch Avenue',
        'contact_number' => '+63 917 555 0198',
    ]);
    $this->actingAs($actor)->get(route('clients.index', $context))->assertOk()
        ->assertSee('data-update-url="'.e($updateUrl).'"', false);
    $this->call($method, $updateUrl, $details)->assertRedirectToRoute('clients.index', $context)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('customers', ['id' => $client->id, 'created_by' => $owner->id, ...$details]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => AuditAction::ClientUpdated->value,
        'actor_id' => $actor->id,
        'subject_type' => 'client',
        'subject_id' => $client->id,
        'subject_name' => $details['company_name'],
    ]);
    $this->get(route('clients.index'))->assertOk()->assertSee($details['company_name'])->assertDontSee($client->company_name);
})->with([
    'staff owner via PUT' => ['PUT', false],
    'administrator via PATCH' => ['PATCH', true],
]);

test('invalid creation reopens the create dialog with its input and list context', function (array $details, array $missing): void {
    $this->actingAs(User::factory()->create());
    $context = ['search' => 'Packaging', 'page' => 2];
    $createUrl = route('clients.store', $context);
    $this->post($createUrl, $details)->assertRedirectToRoute('clients.index', $context)
        ->assertSessionHasErrorsIn('client', $missing);
    $message = session('errors')->getBag('client')->first('company_name');
    $this->withCookie(config('session.cookie'), session()->getId());
    $list = $this->get(route('clients.index', $context))->assertOk();
    $xpath = clientManagementXPath($list->getContent());
    $dialog = clientManagementDialog($xpath);

    expect($dialog->hasAttribute('data-open-on-error'))->toBeTrue();
    expect($dialog->textContent)->toContain($message);
    expect($xpath->evaluate('string(./form/@action)', $dialog))->toBe($createUrl);
    expect($xpath->query('.//input[@name="_method" and @disabled]', $dialog)->length)->toBe(1);
    assertClientFormValues($xpath, $dialog, $details + ['company_name' => '']);
    $this->assertDatabaseCount('customers', 0);
})->with([
    'required fields omitted' => [[], ['company_name', 'contact_person', 'address', 'contact_number']],
    'partial form' => [[
        'contact_person' => 'Maria Santos',
        'address' => '42 Birch Avenue',
        'contact_number' => '+63 917 555 0198',
    ], ['company_name']],
]);

test('invalid updates reopen the correct client dialog without saving changes', function (): void {
    $staff = User::factory()->create();
    $client = Customer::factory()->for($staff, 'creator')->create();
    $context = ['search' => 'Packaging', 'page' => 2];
    $updateUrl = route('clients.update', ['client' => $client] + $context);
    $invalid = Customer::factory()->raw([
        'company_name' => 'Revised Packaging',
        'contact_person' => 'Maria Santos',
        'address' => '42 Birch Avenue',
        'contact_number' => str_repeat('1', 31),
    ]);
    $redirectQuery = $context + ['edit' => $client->id];
    $this->actingAs($staff)->put($updateUrl, $invalid)->assertRedirectToRoute('clients.index', $redirectQuery)
        ->assertSessionHasErrorsIn('client', ['contact_number']);
    $message = session('errors')->getBag('client')->first('contact_number');
    $this->withCookie(config('session.cookie'), session()->getId());
    $list = $this->get(route('clients.index', $redirectQuery))->assertOk();
    $xpath = clientManagementXPath($list->getContent());
    $dialog = clientManagementDialog($xpath);

    expect($dialog->hasAttribute('data-open-on-error'))->toBeTrue();
    expect($dialog->textContent)->toContain($message);
    expect($xpath->evaluate('string(./form/@action)', $dialog))->toBe($updateUrl);
    expect($xpath->query('.//input[@name="_method" and @value="PUT" and not(@disabled)]', $dialog)->length)->toBe(1);
    assertClientFormValues($xpath, $dialog, $invalid);
    $this->assertDatabaseHas('customers', ['id' => $client->id, ...$client->only(array_keys($invalid))]);
});

test('client search matches each client field with partial text', function (string $search): void {
    $staff = User::factory()->create();
    $matching = Customer::factory()->for($staff, 'creator')->create([
        'company_name' => 'Northstar Packaging 50%_!',
        'contact_person' => 'Maria Santos',
        'address' => '42 Birch Avenue',
        'contact_number' => '+63 917 555 0198',
    ]);
    $unmatched = Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Harbor Foods']);

    $this->actingAs($staff)->get(route('clients.index', ['search' => $search]))->assertOk()
        ->assertSee($matching->company_name)->assertDontSee($unmatched->company_name)
        ->assertSee('Showing 1 to 1 of 1 clients');
})->with([
    'company name with mixed case and surrounding spaces' => ['  nOrThStAr  '],
    'contact person' => ['santos'],
    'address' => ['birch'],
    'contact number' => ['555 0198'],
    'literal percent' => ['%'],
    'literal underscore' => ['_'],
    'literal exclamation mark' => ['!'],
    'adjacent literal characters' => ['%_!'],
]);

test('client listings paginate ten per page and keep the search when navigating', function (string $search, int $total): void {
    $staff = User::factory()->create();
    Customer::factory()->for($staff, 'creator')->count(11)->sequence(fn (Sequence $sequence): array => [
        'company_name' => sprintf('Northstar Packaging %02d', $sequence->index + 1),
    ])->create();
    Customer::factory()->for($staff, 'creator')->create(['company_name' => 'Harbor Foods']);
    Customer::factory()->for(User::factory(), 'creator')->create(['company_name' => 'Private Packaging']);

    $first = $this->actingAs($staff)->get(route('clients.index', ['search' => $search]))->assertOk()
        ->assertSee('Showing 1 to 10 of '.$total.' clients')->assertDontSee('Private Packaging')
        ->assertDontSee('rel="prev"', false);
    $xpath = clientManagementXPath($first->getContent());
    $next = $xpath->query('//nav//a[@rel="next"]')->item(0);
    expect($next)->toBeInstanceOf(DOMElement::class);
    $nextUrl = $next->getAttribute('href');
    parse_str((string) parse_url($nextUrl, PHP_URL_QUERY), $query);
    expect($query['page'] ?? null)->toBe('2');
    expect($query['search'] ?? '')->toBe($search);

    $second = $this->get($nextUrl)->assertOk()
        ->assertSee('Showing 11 to '.$total.' of '.$total.' clients')->assertDontSee('Private Packaging')
        ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    $firstRows = iterator_to_array($xpath->query('//table/tbody/tr/*[1]'), false);
    $secondRows = iterator_to_array(clientManagementXPath($second->getContent())->query('//table/tbody/tr/*[1]'), false);
    $clientName = fn (DOMElement $cell): string => trim($cell->textContent);
    expect($firstRows)->toHaveCount(10);
    expect($secondRows)->toHaveCount($total - 10);
    expect(array_intersect(array_map($clientName, $firstRows), array_map($clientName, $secondRows)))->toBeEmpty();
})->with([
    'unfiltered' => ['', 12],
    'filtered' => ['packaging', 11],
]);

test('deleting a client without orders removes it from the directory and order selection', function (bool $administrator): void {
    $owner = User::factory()->create();
    $actor = $administrator ? User::factory()->admin()->create() : $owner;
    $client = Customer::factory()->for($owner, 'creator')->create(['company_name' => 'Retired Packaging']);
    $active = Customer::factory()->for($owner, 'creator')->create(['company_name' => 'Current Packaging']);
    $draft = $this->actingAs($actor)->get(route('orders.create'))->assertOk()['submissionKey'];
    $this->withCookie(config('session.cookie'), session()->getId());
    $pickerUrl = route('orders.creation.customer', ['type' => 'existing', 'draft' => $draft]);
    $selection = ['submission_key' => $draft, 'customer_type' => 'existing', 'customer_id' => $client->id];
    $this->get($pickerUrl)->assertOk()->assertSee('id="customer-'.$client->id.'"', false);
    $this->post(route('orders.creation.select-customer'), $selection)->assertRedirectToRoute('orders.creation.details', ['draft' => $draft]);

    $this->delete(route('clients.destroy', ['client' => $client]))->assertRedirectToRoute('clients.index')->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('customers', ['id' => $client->id]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => AuditAction::ClientDeleted->value,
        'actor_id' => $actor->id,
        'subject_type' => 'client',
        'subject_id' => $client->id,
        'subject_name' => $client->company_name,
    ]);
    $this->get(route('clients.index'))->assertOk()->assertSee($active->company_name)->assertDontSee($client->company_name);
    $this->get($pickerUrl)->assertOk()->assertSee('id="customer-'.$active->id.'"', false)->assertDontSee('id="customer-'.$client->id.'"', false);
    $this->get(route('orders.creation.details', ['draft' => $draft]))->assertRedirect($pickerUrl)->assertSessionHasErrors('customer_id');
    $this->post(route('orders.creation.select-customer'), $selection)->assertRedirect($pickerUrl)->assertSessionHasErrors('customer_id');
})->with([
    'staff owner' => [false],
    'administrator acting across owners' => [true],
]);

test('a client with orders remains available with its order history after attempted deletion', function (bool $administrator): void {
    $owner = User::factory()->create();
    $actor = $administrator ? User::factory()->admin()->create() : $owner;
    $client = Customer::factory()->for($owner, 'creator')->create(['company_name' => 'Northstar Packaging']);
    $order = Order::factory()->for($client)->for($owner, 'creator')->hasItems(1, ['product_name' => 'Printed kraft bags'])->create();
    $this->actingAs($actor)->from(route('clients.index'))->delete(route('clients.destroy', ['client' => $client]))
        ->assertRedirectToRoute('clients.index')->assertSessionHas('error')->assertSessionMissing('success');

    $this->assertDatabaseHas('customers', ['id' => $client->id]);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => $client->id]);
    $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::ClientDeleted->value, 'subject_id' => $client->id]);
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->get(route('clients.index'))->assertOk()->assertSee($client->company_name)->assertSee('This client has orders and cannot be deleted.');
    $this->get(route('orders.index'))->assertOk()->assertSee($client->company_name)->assertSee(route('orders.show', ['order' => $order]));
    $this->get(route('orders.show', ['order' => $order]))->assertOk()->assertSee($client->company_name)->assertSee('Printed kraft bags');

    $draft = $this->get(route('orders.create'))->assertOk()['submissionKey'];
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->get(route('orders.creation.customer', ['type' => 'existing', 'draft' => $draft]))
        ->assertOk()->assertSee('id="customer-'.$client->id.'"', false);
})->with([
    'staff owner' => [false],
    'administrator acting across owners' => [true],
]);
