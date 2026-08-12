<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::query();
        if (! $request->user()?->hasPermission('products:write')) {
            $companyCode = $request->query('company', config('app.public_company_code'));
            $query->where('status', 'active')->whereHas('company', fn ($q) => $q->where('code', $companyCode)->where('status', 'active'));
        }

        return response()->json(['ok' => true, 'products' => $query->orderBy('name')->get()->map(fn ($p) => $this->row($p))]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $companyId = $request->input('companyId', $request->user()->company_id);
        abort_unless($companyId && $request->user()->canAccessCompany($companyId), 403);
        $data = $request->validate(['code' => ['required', 'alpha_dash', 'max:50', Rule::unique('products', 'code')->where('company_id', $companyId)], 'sku' => ['nullable', 'string', 'max:80'], 'name' => ['required', 'string', 'max:120'], 'category' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:2000'], 'priceHalalas' => ['required', 'integer', 'min:0'], 'costHalalas' => ['nullable', 'integer', 'min:0'], 'taxRate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'isTaxInclusive' => ['nullable', 'boolean'], 'dailyCapacity' => ['required', 'integer', 'min:0', 'max:10000'], 'currency' => ['nullable', 'string', 'size:3'], 'status' => ['required', Rule::in(['draft', 'active', 'inactive'])]]);
        $p = Product::query()->create(['company_id' => $companyId, 'code' => $data['code'], 'sku' => $data['sku'] ?? null, 'name' => $data['name'], 'category' => $data['category'], 'description' => $data['description'] ?? null, 'price_halalas' => $data['priceHalalas'], 'cost_halalas' => $data['costHalalas'] ?? 0, 'tax_rate' => $data['taxRate'] ?? 15, 'is_tax_inclusive' => $data['isTaxInclusive'] ?? false, 'daily_capacity' => $data['dailyCapacity'], 'currency' => $data['currency'] ?? 'SAR', 'status' => $data['status']]);
        $audit->record($request, 'product.created', 'product', $p);

        return response()->json(['ok' => true, 'product' => $this->row($p)], 201);
    }

    public function update(Request $request, Product $product, AuditService $audit)
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'description' => ['sometimes', 'nullable', 'string', 'max:2000'], 'priceHalalas' => ['sometimes', 'integer', 'min:0'], 'costHalalas' => ['sometimes', 'integer', 'min:0'], 'taxRate' => ['sometimes', 'numeric', 'min:0', 'max:100'], 'isTaxInclusive' => ['sometimes', 'boolean'], 'dailyCapacity' => ['sometimes', 'integer', 'min:0'], 'status' => ['sometimes', Rule::in(['draft', 'active', 'inactive'])]]);
        $product->update(['name' => $data['name'] ?? $product->name, 'description' => array_key_exists('description', $data) ? $data['description'] : $product->description, 'price_halalas' => $data['priceHalalas'] ?? $product->price_halalas, 'cost_halalas' => $data['costHalalas'] ?? $product->cost_halalas, 'tax_rate' => $data['taxRate'] ?? $product->tax_rate, 'is_tax_inclusive' => $data['isTaxInclusive'] ?? $product->is_tax_inclusive, 'daily_capacity' => $data['dailyCapacity'] ?? $product->daily_capacity, 'status' => $data['status'] ?? $product->status]);
        $audit->record($request, 'product.updated', 'product', $product);

        return ['ok' => true, 'product' => $this->row($product)];
    }

    public function destroy(Request $request, Product $product, AuditService $audit)
    {
        abort_if($product->bookings()->exists(), 409, 'لا يمكن حذف خدمة مرتبطة بحجوزات؛ أوقفها بدلًا من ذلك');
        $audit->record($request, 'product.deleted', 'product', $product);
        $product->delete();

        return response()->json(['ok' => true]);
    }

    private function row(Product $p): array
    {
        return ['id' => $p->code, 'databaseId' => $p->id, 'code' => $p->code, 'sku' => $p->sku, 'name' => $p->name, 'category' => $p->category, 'description' => $p->description, 'priceHalalas' => $p->price_halalas, 'costHalalas' => $p->cost_halalas, 'taxRate' => (float) $p->tax_rate, 'isTaxInclusive' => (bool) $p->is_tax_inclusive, 'currency' => $p->currency, 'dailyCapacity' => $p->daily_capacity, 'status' => $p->status, 'createdAt' => $p->created_at?->toIso8601String()];
    }
}
