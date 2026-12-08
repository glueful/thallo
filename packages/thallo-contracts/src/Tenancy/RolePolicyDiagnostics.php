<?php

declare(strict_types=1);

namespace Thallo\Contracts\Tenancy;

interface RolePolicyDiagnostics
{
    /** @return list<array{tenant_uuid:string,role_slug:string,capability:string}> */
    public function driftRows(): array;

    /**
     * Workspace role slugs that hold `commerce.manage` but not `commerce.costs.view` in the
     * configured role matrix. Read-only: a restriction may be deliberate, so it is only reported.
     *
     * @return list<string>
     */
    public function costCapabilityGaps(): array;
}
