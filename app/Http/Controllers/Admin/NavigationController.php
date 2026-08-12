<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NavigationItem;
use App\Services\AuditService;
use Illuminate\Http\Request;

class NavigationController extends Controller
{
    private const RETIRED_SECTIONS = [
        'payments_finance', 'quotes_orders', 'sales_hub', 'security', 'alerts',
        'campaigns', 'files', 'bookings', 'experience', 'crm',
        'business', 'marketing',
    ];

    public function index(Request $request)
    {
        $companyId = $request->user()->is_super_admin ? ($request->query('companyId') ?: $request->user()->company_id) : $request->user()->company_id;
        $items = NavigationItem::query()->where('company_id', $companyId)->whereNotIn('section_key', self::RETIRED_SECTIONS)->orderBy('sort_order')->get();

        return ['ok' => true, 'navigation' => $items->map(fn ($i) => ['id' => $i->id, 'sectionKey' => $i->section_key, 'label' => $i->label, 'icon' => $i->icon, 'permission' => $i->permission, 'sortOrder' => $i->sort_order, 'isVisible' => $i->is_visible])];
    }

    public function update(Request $request, NavigationItem $navigationItem, AuditService $audit)
    {
        abort_if(in_array($navigationItem->section_key, self::RETIRED_SECTIONS, true), 404, 'القسم محذوف من النظام');
        abort_unless($request->user()->canAccessCompany($navigationItem->company_id), 403);
        $data = $request->validate(['label' => ['sometimes', 'string', 'max:120'], 'icon' => ['sometimes', 'nullable', 'string', 'max:20'], 'sortOrder' => ['sometimes', 'integer', 'min:0', 'max:999'], 'isVisible' => ['sometimes', 'boolean']]);
        $navigationItem->update(['label' => $data['label'] ?? $navigationItem->label, 'icon' => array_key_exists('icon', $data) ? $data['icon'] : $navigationItem->icon, 'sort_order' => $data['sortOrder'] ?? $navigationItem->sort_order, 'is_visible' => $data['isVisible'] ?? $navigationItem->is_visible]);
        $audit->record($request, 'navigation.updated', 'navigation_item', $navigationItem, $data);

        return ['ok' => true];
    }

    public function destroy(Request $request, NavigationItem $navigationItem, AuditService $audit)
    {
        abort_if(in_array($navigationItem->section_key, self::RETIRED_SECTIONS, true), 404, 'القسم محذوف من النظام');
        abort_unless($request->user()->canAccessCompany($navigationItem->company_id), 403);
        abort_if($navigationItem->section_key === 'dashboard', 409, 'لا يمكن حذف مركز العمليات؛ يمكن تعديل اسمه فقط');
        $navigationItem->update(['is_visible' => false]);
        $audit->record($request, 'navigation.hidden', 'navigation_item', $navigationItem);

        return ['ok' => true];
    }
}
