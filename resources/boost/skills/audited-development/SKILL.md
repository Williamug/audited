---
name: audited-development
description: "Use when working with audit logs in a Laravel application that has williamug/audited installed. Trigger when adding the Auditable trait to a model, recording custom actions with audited() or the Audited facade, logging from jobs or commands, showing audit history or an audit log table in Blade, Livewire, Vue, React or Svelte, controlling who can read audit logs, pruning old entries, or testing audit logging. Do not trigger for general application logging with Log or for upgrading the package; use audited-upgrade for upgrades."
license: MIT
metadata:
  author: williamug
---
# Audited

Records who changed what. Full documentation for the installed version is in `vendor/williamug/audited/README.md`; search it before guessing an option.

## Set up

```bash
composer require williamug/audited
php artisan audit:install   # publishes config/audit.php and the migration
php artisan migrate
```

Then define who may read the logs, in `AppServiceProvider::boot()`. Ask the user who that should be if the application has no clear administrator role.

```php
Gate::define('viewAuditLogs', fn (User $user) => $user->is_admin);
```

Without this gate the `/audited` page opens only in the local environment, but the Livewire table and JSON API are **not** restricted. Always define it.

## Log a model automatically

```php
use Williamug\Audited\Traits\Auditable;

class Invoice extends Model
{
    use Auditable;

    protected string $auditModule = 'Billing';              // default: class name
    public array $auditExclude = ['last_viewed_at'];        // never stored
    public array $auditRelationships = ['tags'];            // belongsToMany changes; off by default

    public function auditLabel(): string                    // default: "Invoice #1"
    {
        return "Invoice {$this->number}";
    }
}
```

Create, update, delete, restore and force delete are now logged with before and after values. Do not also log them by hand.

## Log anything else

```php
use Williamug\Audited\Enums\AuditAction;

audited(AuditAction::Approve, 'Billing', "Approved invoice {$invoice->number}.", subject: $invoice);

audited('reminder_sent', 'Billing', 'Payment reminder sent.', subject: $invoice, tags: ['channel' => 'email']);
```

- Arguments: `action`, `module`, `description`, `oldValues`, `newValues`, `causer`, `subject`, `tags`.
- Pass `subject` whenever the entry is about a record, or it will not appear in that record's history.
- `Audited::log()` takes the same arguments. Import `Williamug\Audited\Facades\Audited`.
- The signed-in user is recorded automatically. In jobs, commands and scheduled tasks, name the actor:

```php
use Williamug\Audited\Causers\SystemCauser;

audited('import', 'Members', 'Imported members.', causer: new SystemCauser('ImportMembersJob', 'job'));
```

## Show the logs

`/audited` is a ready-made page. To show it inside the application's layout, set `'ui_layout' => 'layouts.app'` in `config/audit.php`.

To place a table or one record's history in your own pages, add `@auditedScripts` once to the `<head>` of the root Blade layout (also for Inertia), then:

| Stack | All entries | One record |
|---|---|---|
| Blade, Svelte | `<audited-log-table></audited-log-table>` | `<audited-timeline src="..."></audited-timeline>` |
| Vue | `<component is="audited-log-table" />` | `<component is="audited-timeline" :src="historyUrl" />` |
| React | `<audited-log-table />` | `<audited-timeline src={historyUrl} />` |
| Livewire | `<livewire:audited.log-table />` | `<livewire:audited.timeline :subject="$invoice" />` |
| Blade, no JavaScript | | `<x-audited::timeline :subject="$invoice" />` |

Create `src` on the server, after authorizing the page:

```php
'historyUrl' => $invoice->auditTimelineUrl(showValues: true),
```

The link works only for the current user and expires, so never store it. React with TypeScript also needs `php artisan vendor:publish --tag=audited-react-types`.

All of these follow the application's fonts, colours and dark mode. If colours do not match, set `--audited-border`, `--audited-muted`, `--audited-accent` or `--audited-radius` in CSS. Do not publish the views only to restyle them: published copies stop receiving fixes.

## Query

```php
use Williamug\Audited\Models\AuditLog;

AuditLog::forSubject($invoice)->latest()->get();
AuditLog::forUser($user)->forModule('Billing')->withAction(AuditAction::Update)->between($from, $to)->get();
```

## Test

```php
$this->assertDatabaseHas('audit_logs', ['action' => 'create', 'module' => 'Billing', 'user_id' => $user->id]);

Invoice::withoutAudit(fn () => Invoice::factory()->count(10)->create()); // no entries, other observers still run
```

## Common pitfalls

- **Not logged:** anything that skips Eloquent events, such as `Invoice::where(...)->update()`, `->delete()` on a query, `insert()`, `upsert()` and `saveQuietly()`. Loop over models, or write one `audited()` entry that describes the bulk change.
- **Secrets:** fields in `sensitive_fields` (config) and `$auditExclude` are dropped, and `encrypted` casts are stored as `[encrypted]`. Add API keys and tokens stored in plain columns yourself. Never put secrets in `description` or `tags`.
- **Pruning is on by default:** entries older than `prune_after_months` (3) are deleted by the scheduler. If records must be kept longer, raise it, or set it to `null` to keep everything. Ask the user; do not choose a retention period for them.
- **UUID or ULID keys:** `user_id` and `subject_id` are integer columns. Change them to `string` in the published migration before running it.
- **Morph maps:** entries store the class name, so `$model->auditLogs()` is empty for mapped models. Use `AuditLog::forSubject($model)`.
- **Queueing:** with `AUDIT_QUEUE` set, entries appear only while a worker is running.
- Never edit files in `vendor/`.
