<?php

use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Tests\Fixtures\TestSecret;

test('encrypted attributes are never stored on create, update or delete', function () {
    $secret = TestSecret::create(['token' => 'PLAIN-1', 'options' => ['k' => 'PLAIN-2']]);
    $secret = TestSecret::find($secret->id);
    $secret->update(['token' => 'PLAIN-3', 'options' => ['k' => 'PLAIN-4']]);
    $secret->delete();

    $logs = AuditLog::orderBy('id')->get();

    expect($logs)->toHaveCount(3)
        ->and($logs[0]->new_values['token'])->toBe('[encrypted]')
        ->and($logs[1]->old_values['token'])->toBe('[encrypted]')
        ->and($logs[1]->new_values['options'])->toBe('[encrypted]')
        ->and($logs[2]->old_values['token'])->toBe('[encrypted]')
        ->and($logs->toJson())->not->toContain('PLAIN-');
});

test('setting an encrypted attribute from null keeps null visible', function () {
    $secret = TestSecret::create(['token' => null]);
    $secret->update(['token' => 'PLAIN']);

    $log = AuditLog::withAction('update')->first();

    expect($log->old_values['token'])->toBeNull()
        ->and($log->new_values['token'])->toBe('[encrypted]');
});

test('old values of attributes with an accessor are stored raw', function () {
    $secret = TestSecret::create(['pin' => base64_encode('1234')]);
    $secret->update(['pin' => base64_encode('9999')]);

    expect(AuditLog::withAction('update')->first()->old_values['pin'])->toBe(base64_encode('1234'));
});

test('built-in casts keep the format earlier versions stored', function () {
    $secret = TestSecret::create(['meta' => ['a' => 1], 'expires_at' => '2026-01-02 03:04:05']);
    $secret = TestSecret::find($secret->id);
    $secret->update(['meta' => ['a' => 2], 'expires_at' => '2027-01-02 03:04:05']);

    $old = AuditLog::withAction('update')->first()->old_values;

    expect($old['meta'])->toBe(['a' => 1])
        ->and($old['expires_at'])->toBe('2026-01-02T03:04:05.000000Z');
});

test('a protected auditExclude property is honoured', function () {
    TestSecret::create(['internal_note' => 'hidden']);

    expect(AuditLog::first()->new_values)->not->toHaveKey('internal_note');
});

function leakedLog(array $overrides = []): AuditLog
{
    return AuditLog::create(array_merge([
        'platform' => 'web', 'action' => 'update', 'module' => 'Secrets', 'description' => 'd',
        'subject_type' => TestSecret::class, 'subject_id' => 1,
        'old_values' => ['token' => 'LEAKED', 'meta' => ['a' => 1]],
        'new_values' => ['token' => null, 'pin' => '1234'],
    ], $overrides));
}

test('redact command dry run changes nothing', function () {
    $log = leakedLog();

    $this->artisan('audit:redact-encrypted', ['--dry-run' => true])
        ->expectsOutputToContain('Would redact 1')
        ->assertSuccessful();

    expect($log->fresh()->old_values['token'])->toBe('LEAKED');
});

test('redact command cleans only encrypted fields and keeps timestamps', function () {
    $log = leakedLog(['updated_at' => '2020-01-01 00:00:00']);
    leakedLog(['old_values' => ['meta' => 'x'], 'new_values' => null]);

    $this->artisan('audit:redact-encrypted', ['--force' => true])
        ->expectsOutputToContain('Redacted 1')
        ->assertSuccessful();

    $fresh = $log->fresh();

    expect($fresh->old_values)->toBe(['token' => '[encrypted]', 'meta' => ['a' => 1]])
        ->and($fresh->new_values)->toBe(['token' => null, 'pin' => '1234'])
        ->and($fresh->updated_at->year)->toBe(2020);
});

test('redact command accepts extra fields', function () {
    $log = leakedLog();

    $this->artisan('audit:redact-encrypted', ['--force' => true, '--field' => ['pin']])->assertSuccessful();

    expect($log->fresh()->new_values['pin'])->toBe('[encrypted]');
});

test('redact command does nothing unless confirmed', function () {
    $log = leakedLog();

    $this->artisan('audit:redact-encrypted')
        ->expectsConfirmation('This permanently overwrites values in your audit logs. Continue?', 'no')
        ->assertSuccessful();

    expect($log->fresh()->old_values['token'])->toBe('LEAKED');
});

test('redact command reports subject classes that no longer exist', function () {
    leakedLog(['subject_type' => 'App\\Models\\Gone']);

    $this->artisan('audit:redact-encrypted', ['--force' => true])
        ->expectsOutputToContain('class not found')
        ->assertSuccessful();
});
