<?php

namespace Williamug\Audited\Support;

use Illuminate\Foundation\Vite;
use Throwable;
use Williamug\Audited\Http\Controllers\AuditUiController;

class UiScript
{
    /**
     * The script tag printed by @auditedScripts. Empty when the UI is disabled.
     */
    public static function tag(): string
    {
        if (! config('audit.ui', true)) {
            return '';
        }

        $version = substr(md5_file(AuditUiController::SCRIPT), 0, 12);
        $url     = route('audited.ui.script', ['v' => $version], absolute: false);

        return '<script src="' . e($url) . '"' . self::nonce() . ' defer></script>';
    }

    /**
     * The application's own stylesheets, so the plain page can use its design
     * tokens. Entries missing from the Vite build are skipped.
     */
    public static function applicationStyles(): string
    {
        return collect(config('audit.ui_css', []))->map(function (string $entry) {
            try {
                return (string) app(Vite::class)([$entry]);
            } catch (Throwable) {
                return '';
            }
        })->implode('');
    }

    /** Nonce attribute, when the application uses one for its security policy. */
    public static function nonce(): string
    {
        $nonce = app(Vite::class)->cspNonce();

        return $nonce ? ' nonce="' . e($nonce) . '"' : '';
    }
}
