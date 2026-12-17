<?php

use Illuminate\Http\Request;
use Williamug\Audited\Enums\AuditAction;
use Williamug\Audited\Http\Concerns\ServesAuditLogs;
use Williamug\Audited\Services\ActivityLogService;

test('auditLogProps applies and returns the request filters', function () {
    ActivityLogService::log(AuditAction::Create, 'Billing', 'Invoice A');
    ActivityLogService::log(AuditAction::Update, 'Staff', 'Person B');

    $controller = new class {
        use ServesAuditLogs;

        public function props(Request $request): array
        {
            return $this->auditLogProps($request);
        }
    };

    $props = $controller->props(new Request(['module' => 'Staff', 'unrelated' => 'x']));

    expect($props['logs']->total())->toBe(1)
        ->and($props['logs']->items()[0]['description'])->toBe('Person B')
        ->and($props['filters'])->toBe(['module' => 'Staff'])
        ->and($props['allModules']->all())->toBe(['Billing', 'Staff']);
});
