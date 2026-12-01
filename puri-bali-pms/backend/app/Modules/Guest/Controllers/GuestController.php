<?php

namespace App\Modules\Guest\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $propertyId = $this->context->propertyId();

        $guests = DB::table('guests')
            ->where('property_id', $propertyId)
            ->where('status', 'active')
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($sub) use ($q): void {
                    $sub->where('first_name', 'like', "%{$q}%")
                        ->orWhere('last_name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%");
                });
            })
            ->orderBy('last_name')
            ->limit(100)
            ->get()
            ->map(fn ($g) => $this->formatMaskedGuest($g));

        return $this->ok($guests, 'Guest directory retrieved.', 200, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'nationality' => ['nullable', 'string', 'size:2'],
            'id_type' => ['nullable', 'in:ktp,passport,sim,other'],
            'id_number' => ['nullable', 'string', 'max:64'],
            'vip_tier' => ['nullable', 'in:none,silver,gold,platinum'],
            'preferences' => ['nullable', 'string', 'max:500'],
        ]);

        $property = $this->context->property();
        $id = (string) Str::uuid();
        $rawIdNum = $validated['id_number'] ?? null;

        DB::table('guests')->insert([
            'id' => $id,
            'property_id' => $property->id,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => isset($validated['email']) ? strtolower($validated['email']) : null,
            'phone' => $validated['phone'] ?? null,
            'nationality' => isset($validated['nationality']) ? strtoupper($validated['nationality']) : null,
            'id_type' => $validated['id_type'] ?? null,
            'id_number_encrypted' => $rawIdNum ? Crypt::encryptString($rawIdNum) : null,
            'id_number_last4' => $rawIdNum ? substr($rawIdNum, -4) : null,
            'vip_tier' => $validated['vip_tier'] ?? 'none',
            'preferences' => $validated['preferences'] ?? null,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $guest = DB::table('guests')->where('id', $id)->first();
        return $this->ok($this->formatMaskedGuest($guest), 'Guest profile created.', 201, $request);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $guest = DB::table('guests')
            ->where('property_id', $this->context->propertyId())
            ->where('id', $id)
            ->first();

        if (! $guest) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Guest not found in active property.', 404, [], $request);
        }

        return $this->ok($this->formatMaskedGuest($guest), 'Guest profile retrieved.', 200, $request);
    }

    /**
     * Audited reveal of encrypted guest ID number (BR-032 / TC-027).
     */
    public function revealPii(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $guest = DB::table('guests')
            ->where('property_id', $property->id)
            ->where('id', $id)
            ->first();

        if (! $guest) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Guest not found in active property.', 404, [], $request);
        }

        $plainId = $guest->id_number_encrypted ? Crypt::decryptString($guest->id_number_encrypted) : null;

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'privacy.guest_pii_revealed',
            entityType: 'guest',
            entityId: $guest->id,
            reason: (string) $request->input('reason', 'Front desk identity verification'),
        );

        return $this->ok([
            'guest_id' => $guest->id,
            'id_type' => $guest->id_type,
            'id_number' => $plainId,
        ], 'Guest PII revealed and audited.', 200, $request);
    }

    public function duplicates(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $dupEmails = DB::table('guests')
            ->where('property_id', $propertyId)
            ->where('status', 'active')
            ->whereNotNull('email')
            ->groupBy('email')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('email')
            ->all();

        $groups = [];
        foreach ($dupEmails as $email) {
            $profiles = DB::table('guests')
                ->where('property_id', $propertyId)
                ->where('status', 'active')
                ->where('email', $email)
                ->orderBy('created_at')
                ->get()
                ->map(fn ($g) => $this->formatMaskedGuest($g))
                ->all();
            $groups[] = ['match_key' => $email, 'match_type' => 'email', 'profiles' => $profiles];
        }

        return $this->ok($groups, 'Duplicate guest candidates detected.', 200, $request);
    }

    /**
     * Atomic survivorship guest merge (BR-031 / TC-026).
     */
    public function merge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'survivor_guest_id' => ['required', 'string'],
            'merged_guest_id' => ['required', 'string', 'different:survivor_guest_id'],
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $property = $this->context->property();
        $survivor = DB::table('guests')->where('property_id', $property->id)->where('id', $validated['survivor_guest_id'])->first();
        $duplicate = DB::table('guests')->where('property_id', $property->id)->where('id', $validated['merged_guest_id'])->first();

        if (! $survivor || ! $duplicate) {
            return $this->fail('RESOURCE_NOT_FOUND', 'One or both guest profiles were not found in active property.', 404, [], $request);
        }

        if ($survivor->status !== 'active' || $duplicate->status !== 'active') {
            return $this->fail('INVALID_MERGE_STATE', 'Both guest profiles must be active to merge.', 422, [], $request);
        }

        DB::transaction(function () use ($property, $survivor, $duplicate, $request): void {
            DB::table('guest_consents')
                ->where('property_id', $property->id)
                ->where('guest_id', $duplicate->id)
                ->update(['guest_id' => $survivor->id]);

            DB::table('guests')
                ->where('id', $duplicate->id)
                ->update([
                    'status' => 'merged',
                    'merged_into_guest_id' => $survivor->id,
                    'updated_at' => now(),
                ]);

            DB::table('guest_merge_history')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $property->id,
                'survivor_guest_id' => $survivor->id,
                'merged_guest_id' => $duplicate->id,
                'merged_snapshot' => json_encode($this->formatMaskedGuest($duplicate)),
                'merged_by' => $request->user()->id,
                'merged_at' => now(),
            ]);
        });

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'guest.merged',
            entityType: 'guest',
            entityId: $survivor->id,
            beforeState: ['merged_guest_id' => $duplicate->id],
            afterState: ['survivor_guest_id' => $survivor->id, 'duplicate_status' => 'merged'],
            reason: $validated['reason'] ?? 'Duplicate profile merge',
        );

        return $this->ok([
            'survivor_guest_id' => $survivor->id,
            'merged_guest_id' => $duplicate->id,
            'status' => 'merged',
        ], 'Guest profiles merged with survivorship history.', 200, $request);
    }

    private function formatMaskedGuest(object $g): array
    {
        return [
            'id' => $g->id,
            'property_id' => $g->property_id,
            'first_name' => $g->first_name,
            'last_name' => $g->last_name,
            'email' => $g->email,
            'phone' => $g->phone,
            'nationality' => $g->nationality,
            'id_type' => $g->id_type,
            'id_number_masked' => $g->id_number_last4 ? ('****'.$g->id_number_last4) : null,
            'vip_tier' => $g->vip_tier,
            'preferences' => $g->preferences,
            'status' => $g->status,
        ];
    }
}
