<?php

use Illuminate\Support\Facades\Blade;
use Williamug\Audited\Models\AuditLog;
use Williamug\Audited\Tests\Fixtures\TestProduct;
use Williamug\Audited\Tests\Fixtures\TestRole;
use Williamug\Audited\Tests\Fixtures\TestUser;

function uiUser(string $email): TestUser
{
    return TestUser::create(['name' => $email, 'email' => $email, 'password' => 'x']);
}

test('a timeline link returns only that record, newest first', function () {
    $product = TestProduct::create(['name' => 'Widget', 'price' => 1]);
    $product->update(['price' => 2]);
    TestRole::create(['name' => 'Other']);

    $this->getJson($product->auditTimelineUrl())
        ->assertOk()
        ->assertJsonCount(2, 'entries')
        ->assertJsonPath('entries.0.action', 'update')
        ->assertJsonPath('entries.1.action', 'create')
        ->assertJsonPath('has_more', false);
});

test('values are included only when the link allows it', function () {
    $product = TestProduct::create(['name' => 'Widget', 'price' => 1]);
    $product->update(['price' => 2]);

    $this->getJson($product->auditTimelineUrl())->assertJsonPath('entries.0.changes', []);
    $this->getJson($product->auditTimelineUrl(showValues: true))
        ->assertJsonPath('entries.0.changes.0', ['field' => 'price', 'before' => '1', 'after' => '2']);
});

test('request details are never sent', function () {
    $product = TestProduct::create(['name' => 'Widget']);

    expect($this->getJson($product->auditTimelineUrl(true))->json('entries.0'))
        ->not->toHaveKeys(['ip_address', 'user_agent', 'url', 'request_id']);
});

test('a changed, unsigned or expired link is rejected', function () {
    $product = TestProduct::create(['name' => 'Widget']);
    $url = $product->auditTimelineUrl();

    $this->getJson(str_replace('id=' . $product->id, 'id=999', $url))->assertForbidden();
    $this->getJson(str_replace('values=0', 'values=1', $url))->assertForbidden();
    $this->getJson('/audited/ui/timeline?type=x&id=1')->assertForbidden();

    $this->travel(121)->minutes();
    $this->getJson($url)->assertForbidden();
});

test('a link works only for the user it was created for', function () {
    $product = TestProduct::create(['name' => 'Widget']);
    $owner   = uiUser('owner@example.com');

    $this->actingAs($owner);
    $url = $product->auditTimelineUrl();
    $this->getJson($url)->assertOk();

    $this->actingAs(uiUser('other@example.com'))->getJson($url)->assertForbidden();

    auth()->logout();
    $this->getJson($url)->assertForbidden();
});

test('the page parameter can change without breaking the signature', function () {
    $product = TestProduct::create(['name' => 'Widget', 'price' => 0]);
    foreach ([1, 2] as $price) {
        $product->update(['price' => $price]);
    }

    $url = $product->auditTimelineUrl(perPage: 2);

    $this->getJson($url . '&page=1')->assertJsonCount(2, 'entries')->assertJsonPath('has_more', true);
    $this->getJson($url . '&page=2')->assertJsonCount(1, 'entries')->assertJsonPath('has_more', false);
});

test('history stays readable after the record is deleted', function () {
    $product = TestProduct::create(['name' => 'Widget']);
    $url = $product->auditTimelineUrl();
    $product->delete();

    $this->getJson($url)->assertOk()->assertJsonPath('entries.0.action', 'delete');
});

test('an unsaved model cannot have a link', function () {
    (new TestProduct)->auditTimelineUrl();
})->throws(LogicException::class);

test('auditedScripts prints a versioned script tag that resolves', function () {
    $html = Blade::render('@auditedScripts');

    expect($html)->toMatch('#^<script src="/audited/ui/audited\.js\?v=[0-9a-f]{12}" defer></script>$#');

    preg_match('/src="([^"]+)"/', $html, $match);
    $response = $this->get($match[1])->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('javascript')
        ->and($response->headers->getCookies())->toBe([]);
});

test('auditedScripts prints nothing when the UI is disabled', function () {
    config(['audit.ui' => false]);

    expect(Blade::render('@auditedScripts'))->toBe('');
});

test('updated_at is stored but left out of the displayed changes', function () {
    $product = TestProduct::create(['name' => 'Widget', 'price' => 1]);
    $this->travel(5)->minutes();
    $product->update(['price' => 2]);

    expect(AuditLog::withAction('update')->first()->new_values)->toHaveKey('updated_at');

    $this->getJson($product->auditTimelineUrl(showValues: true))
        ->assertJsonCount(1, 'entries.0.changes')
        ->assertJsonPath('entries.0.changes.0.field', 'price');
});
