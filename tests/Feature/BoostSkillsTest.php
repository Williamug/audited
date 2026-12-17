<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Yaml\Yaml;

const BOOST_SKILLS = __DIR__ . '/../../resources/boost/skills';

dataset('skills', ['audited-development', 'audited-upgrade']);

// Laravel Boost silently skips a skill whose header it cannot read.
test('Laravel Boost can read the skill', function (string $skill) {
    $content = file_get_contents(BOOST_SKILLS . "/{$skill}/SKILL.md");

    expect(preg_match('/^---\n(.*?)\n---\n/s', $content, $matches))->toBe(1);
    $header = Yaml::parse($matches[1]);

    expect($header['name'])->toBe($skill)
        ->and(strlen($header['description']))->toBeGreaterThan(50)->toBeLessThanOrEqual(1024);
})->with('skills');

test('commands, publish tags and settings named in the agent docs exist', function (string $file) {
    $content  = file_get_contents(__DIR__ . '/../../' . $file);
    $commands = Artisan::all();

    preg_match_all('/\baudit:[a-z-]+/', $content, $matches);
    foreach (array_unique($matches[0]) as $command) {
        expect($commands)->toHaveKey($command);
    }

    preg_match_all('/--tag=([a-z-]+)/', $content, $matches);
    foreach (array_unique($matches[1]) as $tag) {
        expect(Illuminate\Support\ServiceProvider::$publishGroups)->toHaveKey($tag);
    }

    preg_match_all('/`\'?(ui_[a-z]+|prune_after_months|sensitive_fields|silent_failures)\b/', $content, $matches);
    foreach (array_unique($matches[1]) as $key) {
        expect(array_key_exists($key, config('audit')))->toBeTrue($key);
    }
})->with([
    'resources/boost/skills/audited-development/SKILL.md',
    'resources/boost/skills/audited-upgrade/SKILL.md',
    'UPGRADE.md',
]);

test('the upgrade guide migration adds every missing column and can run twice', function () {
    preg_match('/```php\n(use Illuminate\\\\Database\\\\Migrations.*?)```/s', file_get_contents(__DIR__ . '/../../UPGRADE.md'), $matches);
    $file = tempnam(sys_get_temp_dir(), 'audited');
    file_put_contents($file, "<?php\n" . $matches[1]);

    $current = Schema::getColumnListing('audit_logs');
    Schema::drop('audit_logs');

    // The table as 2.x created it
    Schema::create('audit_logs', function ($table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->string('user_name')->nullable();
        $table->string('user_level')->nullable();
        $table->string('platform', 20);
        $table->string('action', 50);
        $table->string('module', 80);
        $table->text('description');
        $table->json('old_values')->nullable();
        $table->json('new_values')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->timestamps();
    });

    $migration = require $file;
    $migration->up();
    $migration->up();
    unlink($file);

    expect(Schema::getColumnListing('audit_logs'))->toEqualCanonicalizing($current);
});
