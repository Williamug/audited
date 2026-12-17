<?php

use Williamug\Audited\Models\AuditLog;

function logAttributes(array $overrides = []): array
{
    return array_merge([
        'user_id' => null,
        'user_name' => 'Test User',
        'user_level' => null,
        'platform' => 'web',
        'action' => 'create',
        'module' => 'Products',
        'description' => 'Test log entry',
        'old_values' => null,
        'new_values' => null,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PHPUnit',
    ], $overrides);
}

test('it deletes audit logs older than configured months', function () {
    AuditLog::create(logAttributes(['created_at' => now()->subMonths(4)]));
    AuditLog::create(logAttributes(['created_at' => now()->subMonths(3)->subDay()]));
    $recent = AuditLog::create(logAttributes(['created_at' => now()->subMonths(2)]));

    $this->artisan('audit:prune')
        ->assertSuccessful()
        ->expectsOutputToContain('Pruned 2 audit log(s)');

    $this->assertDatabaseHas('audit_logs', ['id' => $recent->id]);
    $this->assertDatabaseCount('audit_logs', 1);
});

test('it accepts a custom months option', function () {
    AuditLog::create(logAttributes(['created_at' => now()->subMonths(7)]));
    $kept = AuditLog::create(logAttributes(['created_at' => now()->subMonths(5)]));

    $this->artisan('audit:prune', ['--months' => 6])
        ->assertSuccessful()
        ->expectsOutputToContain('Pruned 1 audit log(s)');

    $this->assertDatabaseHas('audit_logs', ['id' => $kept->id]);
});

test('it reports zero when no old logs exist', function () {
    AuditLog::create(logAttributes(['created_at' => now()->subMonth()]));

    $this->artisan('audit:prune')
        ->assertSuccessful()
        ->expectsOutputToContain('Pruned 0 audit log(s)');

    $this->assertDatabaseCount('audit_logs', 1);
});

test('it uses prune after months from config', function () {
    config(['audit.prune_after_months' => 1]);

    AuditLog::create(logAttributes(['created_at' => now()->subMonths(2)]));
    AuditLog::create(logAttributes(['created_at' => now()->subWeeks(2)]));

    $this->artisan('audit:prune')
        ->assertSuccessful()
        ->expectsOutputToContain('Pruned 1 audit log(s)');
});

test('it warns and deletes nothing when config is null and no months option given', function () {
    config(['audit.prune_after_months' => null]);

    AuditLog::create(logAttributes(['created_at' => now()->subMonths(12)]));

    $this->artisan('audit:prune')
        ->assertSuccessful()
        ->expectsOutputToContain('Pruning is disabled');

    $this->assertDatabaseCount('audit_logs', 1);
});

test('it accepts months option even when config is null', function () {
    config(['audit.prune_after_months' => null]);

    AuditLog::create(logAttributes(['created_at' => now()->subMonths(12)]));
    $kept = AuditLog::create(logAttributes(['created_at' => now()->subMonth()]));

    $this->artisan('audit:prune', ['--months' => 6])
        ->assertSuccessful()
        ->expectsOutputToContain('Pruned 1 audit log(s)');

    $this->assertDatabaseHas('audit_logs', ['id' => $kept->id]);
});

test('dry run reports count without deleting', function () {
    AuditLog::create(logAttributes(['created_at' => now()->subMonths(4)]));
    AuditLog::create(logAttributes(['created_at' => now()->subMonths(5)]));
    $kept = AuditLog::create(logAttributes(['created_at' => now()->subMonth()]));

    $this->artisan('audit:prune', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[dry-run] Would prune 2 audit log(s)');

    $this->assertDatabaseCount('audit_logs', 3);
    $this->assertDatabaseHas('audit_logs', ['id' => $kept->id]);
});

test('it rejects invalid months and deletes nothing', function (string $months) {
    AuditLog::create(logAttributes(['created_at' => now()->subYears(5)]));

    $this->artisan('audit:prune', ['--months' => $months])
        ->expectsOutputToContain('Nothing was deleted')
        ->assertFailed();

    $this->assertDatabaseCount('audit_logs', 1);
})->with(['0', '-1', 'abc', '1.5', '']);

class TenantAuditLog extends AuditLog
{
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn ($query) => $query->where('user_level', auth()->user()?->role));
    }
}

test('it warns about entries hidden by a global scope and keeps them', function () {
    config(['audit.model' => TenantAuditLog::class]);
    AuditLog::create(logAttributes(['user_level' => 'tenant-1', 'created_at' => now()->subYear()]));

    $this->artisan('audit:prune')
        ->expectsOutputToContain('1 expired audit log(s) are hidden by a global scope')
        ->assertSuccessful();

    $this->assertDatabaseCount('audit_logs', 1);
});

test('ignore-scopes prunes entries hidden by a global scope', function () {
    config(['audit.model' => TenantAuditLog::class]);
    AuditLog::create(logAttributes(['user_level' => 'tenant-1', 'created_at' => now()->subYear()]));
    AuditLog::create(logAttributes(['user_level' => 'tenant-1', 'created_at' => now()]));

    $this->artisan('audit:prune', ['--ignore-scopes' => true])->assertSuccessful();

    $this->assertDatabaseCount('audit_logs', 1);
});
