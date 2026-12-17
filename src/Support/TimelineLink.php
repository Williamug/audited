<?php

namespace Williamug\Audited\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use LogicException;

/**
 * Creates and checks the signed links used by <audited-timeline>.
 *
 * A link grants read access to one record's history, for a limited time, and
 * only to the user it was created for. The application decides who gets a link
 * simply by deciding who sees the page that contains it.
 */
class TimelineLink
{
    public static function create(Model $subject, bool $showValues = false, int $perPage = 10): string
    {
        if ($subject->getKey() === null) {
            throw new LogicException('Cannot create an audit timeline link for a model that has not been saved.');
        }

        $guard = auth()->getDefaultDriver();

        // Signed without the host, so it survives proxies that change the scheme or domain.
        return URL::temporarySignedRoute(
            'audited.ui.timeline',
            now()->addMinutes((int) config('audit.ui_link_minutes', 120)),
            [
                'type'   => get_class($subject),
                'id'     => $subject->getKey(),
                'values' => (int) $showValues,
                'per'    => max(1, min($perPage, 100)),
                'guard'  => $guard,
                'user'   => (string) auth()->guard($guard)->id(),
            ],
            absolute: false,
        );
    }

    public static function isValid(Request $request): bool
    {
        if (! $request->hasValidSignatureWhileIgnoring(['page'], absolute: false)) {
            return false;
        }

        // Read only after the signature check, so the guard name is our own.
        $user = (string) $request->query('user');

        return $user === '' || $user === (string) auth()->guard($request->query('guard'))->id();
    }
}
