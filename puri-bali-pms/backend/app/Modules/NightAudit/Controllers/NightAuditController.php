<?php

namespace App\Modules\NightAudit\Controllers;

use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\NightAudit\Services\NightAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NightAuditController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly NightAuditService $nightAuditService
    )
    {
    }

    public function status(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $preCheck = $this->nightAuditService->preCheck($propertyId);
        $history = DB::table('night_audit_runs as n')
            ->leftJoin('users as u', 'u.id', '=', 'n.executed_by')
            ->where('n.property_id', $propertyId)
            ->orderByDesc('n.business_date')
            ->select('n.*', 'u.full_name as executed_by_name')
            ->limit(20)
            ->get();

        return $this->ok(['pre_check' => $preCheck, 'history' => $history]);
    }

    public function run(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $res = $this->nightAuditService->run(
            $propertyId,
            $request->user()->id,
            (string) $this->context->roleCode()
        );

        if ($res['status'] === 'blocked') {
            return $this->fail('NIGHT_AUDIT_BLOCKED', 'Resolve pending arrivals or departures before running Night Audit (M15)', 422, $res['pre_check']);
        }

        return $this->ok($res);
    }
}
