<?php

namespace Williamug\Audited\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class AuditAccess
{
    /** Used automatically when the application defines it. */
    public const DEFAULT_ABILITY = 'viewAuditLogs';

    /**
     * The Gate ability that protects the logs, or null when none is set up.
     */
    public static function ability(): ?string
    {
        return config('audit.gate')
            ?: (Gate::has(self::DEFAULT_ABILITY) ? self::DEFAULT_ABILITY : null);
    }

    /**
     * Check for the JSON API and Livewire table, which predate the Gate: they
     * stay open when no ability is set up, so existing applications keep working.
     *
     * An ability that is configured but never defined denies everyone, which is
     * Laravel's own default.
     *
     * @throws AuthorizationException
     */
    public static function authorize(): void
    {
        if ($ability = self::ability()) {
            Gate::authorize($ability);
        }
    }

    /**
     * Check for the built-in page, which is closed by default: with no ability
     * set up, it opens only in the local environment.
     *
     * @throws AuthorizationException|AuthenticationException
     */
    public static function authorizePage(): void
    {
        $ability = self::ability();

        if ($ability === null) {
            if (app()->environment('local')) {
                return;
            }

            throw new AuthorizationException('Define the "' . self::DEFAULT_ABILITY . '" gate to open the audit log.');
        }

        if (Gate::allows($ability)) {
            return;
        }

        // Send guests to the login page, if the application has one.
        if (auth()->guest() && Route::has('login')) {
            throw new AuthenticationException;
        }

        throw new AuthorizationException;
    }
}
