<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkspaceOrderRequest;
use App\Models\Customer;
use App\OrderEntries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderWorkspaceController extends Controller
{
    public function clients(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['search'] ?? '');
        $clients = Customer::query()->visibleTo($request->user());

        if ($search !== '') {
            $clients->where(function (Builder $matches) use ($search): void {
                $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                foreach (['company_name', 'contact_person', 'contact_number'] as $column) {
                    $matches->orWhereRaw("LOWER({$column}) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                }

                $clientId = filter_var(ltrim($search, '#'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($clientId !== false) {
                    $matches->orWhere('id', $clientId);
                }
            });
        }

        return response()->json($clients->orderBy('company_name')->orderBy('id')
            ->simplePaginate(10, ['id', 'company_name', 'contact_person', 'contact_number'])->appends(['search' => $search]))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreWorkspaceOrderRequest $request, OrderEntries $orderEntries): RedirectResponse
    {
        $listQuery = $request->only('search', 'page', 'payment');

        try {
            $orderId = $orderEntries->create($request->validated(), $request->user());
        } catch (ModelNotFoundException $exception) {
            if ($exception->getModel() !== Customer::class) {
                throw $exception;
            }

            return to_route('orders.workspace.index', ['create' => 1] + $listQuery)->withInput()
                ->withErrors(['customer_id' => 'The selected client is no longer available. Select another client.']);
        } catch (QueryException $exception) {
            report($exception);

            return to_route('orders.workspace.index', ['create' => 1] + $listQuery)->withInput()
                ->withErrors(['order' => 'The order could not be saved. Please try again.']);
        }

        return to_route('orders.workspace.index', $listQuery)->with('success', 'Order #'.$orderId.' created.');
    }
}
