<?php

use Williamug\Audited\Enums\AuditAction;
use Williamug\Audited\Models\AuditLog;

// Tailwind only generates classes it finds in scanned files, and it never scans
// the PHP enum. Every badge class must therefore appear in each shipped view.
test('every badge class is listed for Tailwind', function (string $file) {
    $words = preg_split('/\s+/', file_get_contents(__DIR__ . '/../../resources/' . $file));

    $classes = collect(AuditAction::cases())
        ->map(fn ($action) => $action->badgeColor())
        ->push((new AuditLog(['action' => 'custom']))->action_badge_color)
        ->flatMap(fn ($value) => explode(' ', $value))
        ->unique();

    expect($classes->diff($words)->values()->all())->toBe([]);
})->with([
    'views/components/timeline.blade.php',
    'views/livewire/audit-timeline.blade.php',
    'views/livewire/audit-log-table.blade.php',
    'js/components/AuditLogTable.vue',
    'js/components/AuditTimeline.vue',
]);
