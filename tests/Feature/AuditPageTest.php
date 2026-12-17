<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Williamug\Audited\Enums\AuditAction;
use Williamug\Audited\Services\ActivityLogService;
use Williamug\Audited\Tests\Fixtures\TestUser;

const PAGE_ROUTES = ['/audited', '/audited/ui/logs', '/audited/ui/filters'];

function pageUser(string $role): TestUser
{
    return TestUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'x', 'role' => $role]);
}

function allowAdmins(): void
{
    Gate::define('viewAuditLogs', fn ($user) => $user->role === 'admin');
}

test('without a gate the page is closed outside the local environment', function (string $url) {
    $this->actingAs(pageUser('admin'))->getJson($url)->assertForbidden();
})->with(PAGE_ROUTES);

test('without a gate the page opens locally', function (string $url) {
    $this->app['env'] = 'local';

    $this->get($url)->assertOk();
})->with(PAGE_ROUTES);

test('defining the viewAuditLogs gate is enough to control access', function (string $url) {
    allowAdmins();

    $this->getJson($url)->assertForbidden();
    $this->actingAs(pageUser('member'))->getJson($url)->assertForbidden();
    $this->actingAs(pageUser('admin'))->getJson($url)->assertOk();
})->with(PAGE_ROUTES);

test('a defined gate applies in the local environment too', function () {
    $this->app['env'] = 'local';
    allowAdmins();

    $this->actingAs(pageUser('member'))->get('/audited')->assertForbidden();
});

test('the configured ability name takes priority', function () {
    config(['audit.gate' => 'auditor']);
    allowAdmins();
    Gate::define('auditor', fn ($user) => $user->role === 'auditor');

    $this->actingAs(pageUser('admin'))->get('/audited')->assertForbidden();
    $this->actingAs(pageUser('auditor'))->get('/audited')->assertOk();
});

test('guests are sent to the login page when there is one', function () {
    allowAdmins();
    Route::get('/login', fn () => 'login')->name('login');
    Route::getRoutes()->refreshNameLookups();

    $this->get('/audited')->assertRedirect('/login');
});

test('logs can be filtered and include request details', function () {
    allowAdmins();
    $this->actingAs(pageUser('admin'));
    ActivityLogService::log(AuditAction::Create, 'Billing', 'Invoice A', null, ['n' => 1], tags: ['batch' => ['x']]);
    ActivityLogService::log(AuditAction::Update, 'Staff', 'Person B');

    $this->getJson('/audited/ui/logs')->assertJsonCount(2, 'entries')->assertJsonPath('has_more', false);

    $this->getJson('/audited/ui/logs?module=Billing')
        ->assertJsonCount(1, 'entries')
        ->assertJsonPath('entries.0.description', 'Invoice A')
        ->assertJsonPath('entries.0.changes.0.after', '1')
        ->assertJsonFragment(['label' => 'Tag: batch', 'value' => '["x"]']);

    $this->getJson('/audited/ui/logs?search=Person&action=update')->assertJsonCount(1, 'entries');
    $this->getJson('/audited/ui/logs?dateFrom=' . now()->addDay()->toDateString())->assertJsonCount(0, 'entries');
});

test('logs are split into pages', function () {
    allowAdmins();
    $this->actingAs(pageUser('admin'));
    foreach (range(1, 26) as $i) {
        ActivityLogService::log(AuditAction::Create, 'M', "Entry {$i}");
    }

    $this->getJson('/audited/ui/logs')->assertJsonCount(25, 'entries')->assertJsonPath('has_more', true);
    $this->getJson('/audited/ui/logs?page=2')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.description', 'Entry 1');
});

test('malformed filters are rejected', function (string $query) {
    allowAdmins();

    $this->actingAs(pageUser('admin'))->getJson("/audited/ui/logs?{$query}")->assertUnprocessable();
})->with(['dateFrom=nope', 'search[]=x', 'module[]=x']);

test('filter menus list the values in use', function () {
    allowAdmins();
    $this->actingAs(pageUser('admin'));
    ActivityLogService::log('bulk_import', 'Imports', 'x');

    $this->getJson('/audited/ui/filters')
        ->assertJsonPath('actions.0', ['value' => 'bulk_import', 'label' => 'Bulk Import'])
        ->assertJsonPath('modules.0', 'Imports')
        ->assertJsonPath('levels', []);
});

test('the page can be shown inside an application layout', function () {
    allowAdmins();
    $views = sys_get_temp_dir() . '/audited-test-views';
    \Illuminate\Support\Facades\File::ensureDirectoryExists($views . '/components');
    \Illuminate\Support\Facades\File::put($views . '/components/shell.blade.php', '<main class="my-app">{{ $title }}{{ $slot }}</main>');
    view()->addLocation($views);
    config(['audit.ui_layout' => 'shell']);

    $this->actingAs(pageUser('admin'))->get('/audited')
        ->assertOk()
        ->assertSee('<main class="my-app">Audit log', false)
        ->assertSee('<audited-log-table>', false)
        ->assertSee('audited.js', false);
});

test('the page renders when the application has no Vite build', function () {
    allowAdmins();

    $this->actingAs(pageUser('admin'))->get('/audited')->assertOk()->assertDontSee('resources/css/app.css');
});

test('inline code carries the application content security nonce', function () {
    allowAdmins();
    \Illuminate\Support\Facades\Vite::useCspNonce('abc123');

    $html = $this->actingAs(pageUser('admin'))->get('/audited')->assertOk()->getContent();

    expect(preg_match_all('/<(script|style)\b[^>]*>/', $html, $tags))->toBe(3)
        ->and(collect($tags[0])->every(fn ($tag) => str_contains($tag, 'nonce="abc123"')))->toBeTrue();
});
