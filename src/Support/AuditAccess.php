<?php

namespace Williamug\Audited\Support;

use Illuminate\Support\Facades\Gate;

class AuditAccess
{
    /**
     * Enforce the ability named in config('audit.gate') on the built-in readers.
     *
     * Does nothing when no ability is configured. An ability that is configured
     * but never defined denies everyone, which is Laravel's own default.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public static function authorize(): void
    {
        $ability = config('audit.gate');

        if ($ability) {
            Gate::authorize($ability);
        }
    }
}
