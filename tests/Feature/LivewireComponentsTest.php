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
