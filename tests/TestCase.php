<?php

namespace Williamug\Audited\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Williamug\Audited\AuditServiceProvider;
use Williamug\Audited\Tests\Fixtures\TestUser;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDatabase();
    }

    protected function getPackageProviders($app): array
    {
        // Livewire is optional, so the suite must also pass without it.
        return class_exists(\Livewire\LivewireServiceProvider::class)
            ? [\Livewire\LivewireServiceProvider::class, AuditServiceProvider::class]
            : [AuditServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Audited' => \Williamug\Audited\Facades\Audited::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('audit.user_model', TestUser::class);
        $app['config']->set('auth.providers.users.model', TestUser::class);
    }

    private function setUpDatabase(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('stock_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('secrets', function (Blueprint $table) {
            $table->id();
            $table->text('token')->nullable();
            $table->text('options')->nullable();
            $table->text('meta')->nullable();
            $table->string('pin')->nullable();
            $table->string('internal_note')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('user_level')->nullable();
            $table->string('causer_type', 50)->nullable();
            $table->string('platform', 20);
            $table->string('action', 50)->index();
            $table->string('module', 80)->index();
            $table->text('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('tags')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('http_method', 10)->nullable();
            $table->string('route_name', 255)->nullable()->index();
            $table->string('auth_guard', 50)->nullable();
            $table->string('subject_type', 255)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->string('request_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->timestamp('updated_at')->nullable();
        });
    }
}
