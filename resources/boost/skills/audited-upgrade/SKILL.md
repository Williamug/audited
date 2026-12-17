---
name: audited-upgrade
description: "Use when upgrading or updating the williamug/audited package in a Laravel application, when asked to move to the latest Audited version, or when something broke after such an update, for example missing audit_logs columns, audited views or Livewire components that look old or cannot be found, or a 403 on /audited. Covers finding the current version, backups, migrations, published views and per-version steps. Do not trigger for upgrading Laravel itself or other packages."
license: MIT
metadata:
  author: williamug
---
# Upgrade Audited

Work through these steps in order. The steps for each version are in `vendor/williamug/audited/UPGRADE.md`, which always matches the installed package.

## Ask first

Audit logs are often kept for legal reasons and cannot be recreated. Get the user's approval before you:

- change rows in the audit table (`audit:redact-encrypted` without `--dry-run`)
- delete entries (`audit:prune` without `--dry-run`) or change `prune_after_months`
- overwrite published files that contain the application's own edits (`vendor:publish --force`)
- run anything against a production database

Never run `migrate:fresh`, `migrate:refresh` or `db:wipe`, and never delete or edit a migration that has already run.

## 1. Record the starting point

Do this **before** updating, because the old version decides which steps apply:

```bash
git status --short
composer show williamug/audited
ls resources/views/vendor/audited resources/js/vendor/audited config/audit.php
```

If the package was already updated, read the old version from `git show HEAD:composer.lock` or an earlier commit. If uncommitted changes exist, ask the user to commit them or agree how to continue.

## 2. Update

```bash
composer update williamug/audited
```

From 1.x or 2.x, change the constraint first: `composer require "williamug/audited:^3.4"`.

## 3. Apply the version steps

Read `vendor/williamug/audited/UPGRADE.md`. Apply every section **newer than the old version**, from oldest to newest. Skip the rest.

Check the table before you finish, whatever the old version was. Missing columns make every audited save fail, or lose the entries with only a line in the application log when `silent_failures` is on. Compare with the columns listed under "Add missing columns" in `UPGRADE.md`:

```bash
php artisan tinker --execute="dump(Schema::getColumnListing(config('audit.table')))"
```

## 4. Refresh published files

Skip this if step 1 found none. Published copies do not receive fixes, so compare them with the package:

```bash
diff -r resources/views/vendor/audited vendor/williamug/audited/resources/views
diff -r resources/js/vendor/audited vendor/williamug/audited/resources/js/components
```

- **No edits by the application:** for views, delete the published folder so the package's own views are used. For Vue components, republish with `--tag=audited-vue --force`.
- **Edits by the application:** show the user what would be lost. Republish only with their approval, then reapply the edits.

An old copy always differs from the new package, so a difference alone does not prove the application edited it. Check `git log` for the folder.

`config/audit.php` does not need republishing. New settings use their defaults until you add them. Add a key only if the application needs another value.

## 5. Verify

```bash
php artisan view:clear
php artisan route:list --path=audited
php artisan test
```

Also check that:

1. Changing an audited model adds an entry with a `subject_id` and a `request_id`.
2. `/audited` opens for someone the `viewAuditLogs` gate allows, and refuses someone it does not.
3. Any page that uses an Audited component still renders.

Local `/audited` access proves nothing about production when no gate is defined, because the local environment is exempt.

## 6. Report

Tell the user:

- the old and new versions
- what you changed, and what you checked
- what they must run on each deployed environment: usually `php artisan migrate --force` and `php artisan view:clear`, and the encrypted-values check if it applies
- anything waiting for their decision, especially the findings of `audit:redact-encrypted --dry-run`

If you found exposed secrets, say so plainly, and mention that backups may contain them too.
