<?php

namespace App\Http\Controllers;

use App\AuditRecorder;
use App\Http\Requests\SaveClientRequest;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $query = Customer::query()->visibleTo($request->user());

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $match) use ($pattern): void {
                foreach (['company_name', 'contact_person', 'address', 'contact_number'] as $column) {
                    $match->orWhereRaw("LOWER({$column}) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                }
            });
        }

        $perPage = 10;
        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(LengthAwarePaginator::resolveCurrentPage(), $lastPage);
        $clients = $query->orderByDesc('id')->paginate($perPage, page: $page, total: $total)
            ->appends(['search' => $search]);

        return view('clients.index', compact('clients', 'search'));
    }

    public function store(SaveClientRequest $request, AuditRecorder $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $actor = $request->user();
            $client = $actor->createdClients()->create($request->validated());
            $audit->clientCreated($actor, $client);
        });

        return to_route('clients.index', $request->only('search', 'page'))->with('success', 'Client created.');
    }

    public function update(SaveClientRequest $request, Customer $client, AuditRecorder $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $client, $audit): void {
            $actor = $request->user();
            $client = Customer::query()->visibleTo($actor)->lockForUpdate()->findOrFail($client->id);
            $client->update($request->validated());

            if ($client->wasChanged()) {
                $audit->clientUpdated($actor, $client);
            }
        });

        return to_route('clients.index', $request->only('search', 'page'))->with('success', 'Client updated.');
    }

    public function destroy(Request $request, Customer $client, AuditRecorder $audit): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($request, $client, $audit): bool {
            $actor = $request->user();
            $client = Customer::query()->visibleTo($actor)->lockForUpdate()->findOrFail($client->id);

            if ($client->orders()->exists()) {
                return false;
            }

            $client->delete();
            $audit->clientDeleted($actor, $client);

            return true;
        });

        $list = to_route('clients.index', $request->only('search', 'page'));

        return $deleted
            ? $list->with('success', 'Client deleted.')
            : $list->with('error', 'This client has orders and cannot be deleted.');
    }
}
