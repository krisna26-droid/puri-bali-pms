<?php

namespace App\Modules\Property\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Identity\Services\RbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PropertyController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly RbacService $rbac,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $assignments = $this->rbac->getUserPropertyAssignments($request->user()->id);
        return $this->ok($assignments, 'Authorized properties listed.', 200, $request);
    }

    public function settings(Request $request): JsonResponse
    {
        $property = $this->context->property();
        $settings = DB::table('property_settings')->where('property_id', $property->id)->first();

        return $this->ok([
            'property' => $property,
            'settings' => $settings,
        ], 'Property settings retrieved.', 200, $request);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hk_inspection_required' => ['sometimes', 'boolean'],
            'allow_overbooking_override' => ['sometimes', 'boolean'],
            'late_checkout_grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'refund_manager_threshold' => ['sometimes', 'numeric', 'min:0'],
            'refund_owner_threshold' => ['sometimes', 'numeric', 'min:0'],
            'discount_approval_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'default_locale' => ['sometimes', 'in:id,en'],
        ]);

        $property = $this->context->property();
        $before = (array) DB::table('property_settings')->where('property_id', $property->id)->first();

        DB::table('property_settings')
            ->where('property_id', $property->id)
            ->update(array_merge($validated, [
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]));

        $after = (array) DB::table('property_settings')->where('property_id', $property->id)->first();

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'property.settings_updated',
            entityType: 'property_settings',
            entityId: $after['id'] ?? null,
            beforeState: $before,
            afterState: $after,
        );

        return $this->ok($after, 'Property settings updated.', 200, $request);
    }

    public function taxRules(Request $request): JsonResponse
    {
        $rules = DB::table('tax_fee_rules')
            ->where('property_id', $this->context->propertyId())
            ->orderBy('code')
            ->orderByDesc('version')
            ->get();

        return $this->ok($rules, 'Versioned tax & fee rules retrieved.', 200, $request);
    }

    /**
     * Create a new effective-dated tax rule version (Blueprint v1.1 A-005 / ADR-014).
     */
    public function storeTaxRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
            'calc_type' => ['required', 'in:percentage,fixed_per_night,fixed_per_stay'],
            'rate' => ['required', 'numeric', 'min:0'],
            'is_compounded' => ['required', 'boolean'],
            'apply_order' => ['required', 'integer', 'min:1'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $property = $this->context->property();
        $latest = DB::table('tax_fee_rules')
            ->where('property_id', $property->id)
            ->where('code', $validated['code'])
            ->orderByDesc('version')
            ->first();

        $nextVersion = $latest ? ((int) $latest->version + 1) : 1;
        $ruleId = (string) Str::uuid();

        DB::table('tax_fee_rules')->insert([
            'id' => $ruleId,
            'property_id' => $property->id,
            'code' => strtoupper($validated['code']),
            'version' => $nextVersion,
            'name' => $validated['name'],
            'calc_type' => $validated['calc_type'],
            'rate' => $validated['rate'],
            'is_compounded' => $validated['is_compounded'],
            'apply_order' => $validated['apply_order'],
            'effective_from' => $validated['effective_from'],
            'effective_to' => $validated['effective_to'] ?? null,
            'supersedes_rule_id' => $latest?->id,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = (array) DB::table('tax_fee_rules')->where('id', $ruleId)->first();

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'tax_rule.version_created',
            entityType: 'tax_fee_rules',
            entityId: $ruleId,
            afterState: $created,
        );

        return $this->ok($created, 'Effective-dated tax rule version created.', 201, $request);
    }
}
