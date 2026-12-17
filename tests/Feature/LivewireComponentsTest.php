<?php

use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Williamug\Audited\Livewire\AuditLogTable;
use Williamug\Audited\Livewire\AuditTimeline;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Tests\Fixtures\TestPermission;
use Williamug\Audited\Tests\Fixtures\TestProduct;
use Williamug\Audited\Tests\Fixtures\TestRole;
use Williamug\Audited\Tests\Fixtures\TestUser;

beforeEach(function () {
    if (! class_exists(Livewire::class)) {
        $this->markTestSkipped('Livewire is not installed.');
    }
});

test('timeline properties cannot be changed from the browser', function (string $property, mixed $value) {
    $product = TestProduct::create(['name' => 'Widget']);

    expect(fn () => Livewire::test(AuditTimeline::class, ['subject' => $product])->set($property, $value))
        ->toThrow(Exception::class, 'locked');
})->with([
    ['subjectType', TestRole::class],
    ['subjectId', 99],
    ['perPage', 5000],
    ['showValues', true],
]);

test('timeline still renders after its subject is deleted', function () {
    $product = TestProduct::create(['name' => 'Widget']);
    $component = Livewire::test(AuditTimeline::class, ['subject' => $product]);

    $product->delete();

    $component->call('$refresh')->assertSee('Deleted TestProduct');
});

test('log table expands a pivot change', function () {
    $role = TestRole::create(['name' => 'Admin']);
    $role->permissions()->attach(TestPermission::create(['name' => 'edit'])->id);

    Livewire::test(AuditLogTable::class)
        ->call('toggleExpand', AuditLog::latest('id')->first()->id)
        ->assertSee('[1]');
});

test('log table is open when no gate is configured', function () {
    Livewire::test(AuditLogTable::class)->assertOk();
});

test('log table enforces the configured gate', function () {
    config(['audit.gate' => 'viewAuditLogs']);
    Gate::define('viewAuditLogs', fn ($user) => $user->role === 'admin');

    $member = TestUser::create(['name' => 'M', 'email' => 'm@example.com', 'password' => 'x', 'role' => 'member']);
    $admin  = TestUser::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x', 'role' => 'admin']);

    Livewire::actingAs($member)->test(AuditLogTable::class)->assertForbidden();
    Livewire::actingAs($admin)->test(AuditLogTable::class)->assertOk();
});

test('log table rechecks the gate on later requests', function () {
    config(['audit.gate' => 'viewAuditLogs']);
    $allowed = true;
    Gate::define('viewAuditLogs', function ($user) use (&$allowed) { return $allowed; });

    $user = TestUser::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x']);
    $component = Livewire::actingAs($user)->test(AuditLogTable::class)->assertOk();

    $allowed = false;

    $component->call('clearFilters')->assertForbidden();
});

test('log table pages through results with its own buttons', function () {
    foreach (range(1, 40) as $i) {
        TestProduct::create(['name' => "Widget {$i}"]);
    }

    Livewire::test(AuditLogTable::class)
        ->assertSee('Showing 1–15 of 40 entries')
        ->assertSeeHtml('aria-label="Page 3"')
        ->call('nextPage', 'page')->assertSee('Showing 16–30 of 40 entries')
        ->call('gotoPage', 3, 'page')->assertSee('Showing 31–40 of 40 entries')
        ->call('previousPage', 'page')->assertSee('Showing 16–30 of 40 entries');
});

test('timeline shows page buttons only when there is more than one page', function () {
    $product = TestProduct::create(['name' => 'Widget', 'price' => 0]);
    Livewire::test(AuditTimeline::class, ['subject' => $product])->assertDontSeeHtml('aria-label="Pagination"');

    $product->update(['price' => 1]);
    Livewire::test(AuditTimeline::class, ['subject' => $product, 'perPage' => 1])
        ->assertSee('Showing 1–1 of 2 entries')
        ->call('nextPage', 'page')->assertSee('Created TestProduct');
});

test('entries saved in the same second are listed newest first', function () {
    $this->freezeSecond();
    foreach (['First', 'Second', 'Third'] as $name) {
        TestProduct::create(['name' => $name]);
    }

    $logs = Livewire::test(AuditLogTable::class)->viewData('logs');

    expect($logs->pluck('id')->all())->toBe($logs->pluck('id')->sortDesc()->values()->all());
});
