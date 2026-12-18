<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Models\Product;
use App\Models\StockReceipt;
use App\Services\Inventory\LocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class LocationController
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['category' => 'nullable|string|max:60', 'q' => 'nullable|string|max:100']);
        $products = Product::query()->leftJoin('commercial_categories as c', 'c.id', '=', 'products.commercial_category_id')
            ->select('products.*', 'c.name as category')
            ->when($filters['category'] ?? null, fn ($query, $name) => $query->where('c.name', $name))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($q) => $q
                ->where('products.name', 'ilike', "%$term%")->orWhere('barcode', $term)))
            ->orderBy('products.name')->orderBy('products.id')->paginate(15)->withQueryString();

        return view('inventory.locations', [
            'events' => DB::table('location_events as e')->join('products as p', 'p.id', '=', 'e.product_id')
                ->join('users as u', 'u.id', '=', 'e.user_id')->leftJoin('stock_receipts as r', 'r.id', '=', 'e.receipt_id')
                ->whereIn('e.product_id', $products->pluck('id'))->orderByDesc('e.id')->limit(20)
                ->get(['e.*', 'p.name as product', 'u.name as actor', 'r.lot']),
            'lots' => StockReceipt::whereIn('product_id', $products->pluck('id'))->where('remaining_quantity', '>', 0)
                ->orderBy('expires_on')->get()->groupBy('product_id'),
            'products' => $products,
            'categories' => DB::table('commercial_categories')->orderBy('name')->pluck('name'),
        ]);
    }

    public function classify(Request $request, Product $product): RedirectResponse
    {
        $name = $request->validate(['category' => 'present|nullable|string|max:60'])['category'];
        DB::transaction(function () use ($name, $product) {
            if ($name !== null) {
                DB::table('commercial_categories')->insertOrIgnore(['name' => $name]);
            }
            $product->commercial_category_id = $name === null ? null : DB::table('commercial_categories')->where('name', $name)->value('id');
            $product->save();
        });

        return back()->with('locationStatus', __('locations.saved'));
    }

    public function move(Request $request, Product $product, LocationService $locations): RedirectResponse
    {
        $loss = $request->routeIs('inventory.loss');
        $data = $request->validate([
            'operation' => ($loss ? 'required' : 'sometimes').'|uuid',
            'reason' => $loss ? 'required|string|max:150' : 'prohibited',
            'receipt_id' => 'nullable|integer|min:1', 'origin' => 'required|in:warehouse,display',
            'quantity' => 'required|integer|min:1|max:2147483647',
        ]);
        $locations->move($product->id, $request->user()->id, isset($data['receipt_id']) ? (int) $data['receipt_id'] : null,
            $data['origin'], (int) $data['quantity'], $loss ? $data['reason'] : null, $data['operation'] ?? null);

        return back()->with('locationStatus', __('locations.moved'));
    }
}
