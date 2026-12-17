<?php

use Williamug\Audited\Enums\AuditAction;
use Williamug\Audited\Models\AuditLog;

// Tailwind only generates classes it finds in scanned files, and it never scans
// the PHP enum. Every badge class must therefore appear in a file it does scan.
test('every badge class is listed for Tailwind', function (string $file) {
    $words = preg_split('/\s+/', file_get_contents(__DIR__ . '/../../resources/' . $file));

    $classes = collect(AuditAction::cases())
        ->map(fn ($action) => $action->badgeColor())
        ->push((new AuditLog(['action' => 'custom']))->action_badge_color)
        ->flatMap(fn ($value) => explode(' ', $value))
        ->unique();

    expect($classes->diff($words)->values()->all())->toBe([]);
})->with([
    'views/partials/styles.blade.php', // for views published before v3.4.0
    'js/components/AuditLogTable.vue',
    'js/components/AuditTimeline.vue',
]);

test('the shipped Blade and Livewire views do not depend on Tailwind', function () {
    $views = glob(__DIR__ . '/../../resources/views/{components,livewire,partials}/*.blade.php', GLOB_BRACE);

    foreach ($views as $view) {
        preg_match_all('/class="([^"]*)"/', file_get_contents($view), $matches);
        $classes = preg_split('/\s+/', preg_replace('/\{\{.*?\}\}/', '', implode(' ', $matches[1])), -1, PREG_SPLIT_NO_EMPTY);

        expect(array_filter($classes, fn ($class) => ! str_starts_with($class, 'audited-')))->toBe([], basename($view));
    }
});
