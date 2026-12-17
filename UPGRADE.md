# Upgrade Guide

Find the version you are upgrading **from**, then follow every section newer than it, from the bottom of this page up.

**Using an AI agent?** Ask it to "upgrade williamug/audited". With [Laravel Boost](README.md#ai-agents-and-laravel-boost) it follows this guide through the `audited-upgrade` skill. Without Boost, tell it to read `vendor/williamug/audited/resources/boost/skills/audited-upgrade/SKILL.md`.

Before you start, back up the audit table and commit your work. Then update:

```bash
composer show williamug/audited      # note the current version
composer update williamug/audited
php artisan view:clear
```

| Upgrading from | Sections to follow |
|---|---|
| 3.4.x | None |
| 3.3.x | [3.4.0](#340) |
| 3.2.5 | [3.4.0](#340), [3.3.0](#330) |
| 3.2.4 | [3.4.0](#340), [3.3.0](#330), [3.2.5](#325) |
| 3.1.x to 3.2.3 | The above, and [3.2.4](#324) |
| 3.0.x | The above, and [3.1.0](#310) |
| 1.x or 2.x | All of them, starting with [3.0.0](#300) |

## 3.4.0

The Livewire and Blade components have a new design. No code changes are needed.

- **If you published the views**, yours are still used and keep the old design. To get the new one, delete `resources/views/vendor/audited`, or republish with `php artisan vendor:publish --tag=audited-views --force`. Both discard your edits.
- **If you added the package to your Tailwind content paths** only for these components, you can remove that line. Keep it if you use `AuditAction::badgeColor()` or older published views.

## 3.3.0

**Decide who can read the logs.** Define a `viewAuditLogs` gate in `AppServiceProvider::boot()`:

```php
Gate::define('viewAuditLogs', fn (User $user) => $user->is_admin);
```

- The gate also protects the Livewire table and the JSON API, which are open without it.
- If your application **already** has a gate with this name, it now applies to them too. Check that the right people still have access.
- If you set `AUDIT_GATE`, nothing changes.

**Check for address clashes.** New routes are registered at `/audited` and `/audited/ui/*`. If your application uses them, change `ui_page` and `ui_prefix` in `config/audit.php`, or set `AUDIT_UI=false`.

## 3.2.5

**Check for exposed secrets.** Updating an attribute with an `encrypted` cast used to store its old value in plain text. Upgrading does not clean existing rows. On every environment, back up the table, then run:

```bash
php artisan audit:redact-encrypted --dry-run   # changes nothing
php artisan audit:redact-encrypted             # permanently overwrites the values
```

- Name fields decrypted by your own accessor or cast: `--field=national_id`.
- The command checks entries linked to a record. Entries written before 3.0.0 have no link, so check those by hand.
- If anything was found, rotate those credentials, and remember that database backups may hold them too.

**Check your retention setting.** `audit:prune` now rejects anything but a whole number of 1 or more. To turn pruning off, use `'prune_after_months' => null`, not `0`.

**If your log model has a global scope**, such as a tenant scope, scheduled pruning skips the entries it hides and logs a warning. Review the count with `php artisan audit:prune --ignore-scopes --dry-run`.

**If you published the Vue components**, republish them with `php artisan vendor:publish --tag=audited-vue --force`. This overwrites your edits.

## 3.2.4

Livewire components are named with a dot. Replace:

| Before | After |
|---|---|
| `<livewire:audited::log-table />` | `<livewire:audited.log-table />` |
| `<livewire:audited::timeline />` | `<livewire:audited.timeline />` |

The Blade component keeps its colons: `<x-audited::timeline>`.

## 3.1.0

**Add the missing column** with the [migration below](#add-missing-columns). Until you do, every audited save fails.

## 3.0.0

**Add the missing columns** with the [migration below](#add-missing-columns). Until you do, every audited save fails.

- Entries written before this version have no `subject_id`, so they appear in the main table but not in a record's own history.
- Restoring and force deleting soft-deleted models is now logged as well.
- `'prune_after_months' => 0` no longer turns pruning off. Use `null`.

## Add missing columns

This is needed when upgrading from any version before 3.1.0. `audit:install` does not do it, because it skips applications that already have the migration. Create one:

```bash
php artisan make:migration add_missing_columns_to_audit_logs_table
```

It adds only what is missing, so it is safe whichever version you come from:

```php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name    = config('audit.table', 'audit_logs');
        $missing = fn (string $column) => ! Schema::hasColumn($name, $column);

        // Added in 3.0.0
        if ($missing('tags')) {
            Schema::table($name, fn (Blueprint $table) => $table->json('tags')->nullable());
        }
        if ($missing('url')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('url', 2048)->nullable());
        }
        if ($missing('http_method')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('http_method', 10)->nullable());
        }
        if ($missing('route_name')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('route_name', 255)->nullable()->index());
        }
        if ($missing('auth_guard')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('auth_guard', 50)->nullable());
        }
        if ($missing('subject_id')) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('subject_type', 255)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable(); // string('subject_id', 36) for UUID or ULID keys
                $table->index(['subject_type', 'subject_id']);
            });
        }
        if ($missing('request_id')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('request_id', 36)->nullable()->index());
        }

        // Added in 3.1.0
        if ($missing('causer_type')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('causer_type', 50)->nullable());
        }
    }

    // No down(): some of these columns may have existed before this migration.
};
```

Run `php artisan migrate`. In production, run it as part of the same deployment, in maintenance mode if you can, because audited saves fail between the new code going live and the migration finishing. Adding indexes to a very large table can lock it, so choose a quiet time.

## Check the result

1. Change an audited record, and confirm that the new entry has a `subject_id` and a `request_id`.
2. Open `/audited` as someone who should have access, and as someone who should not.
3. Open any page that uses an Audited component.
