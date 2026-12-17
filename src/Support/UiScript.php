<?php

namespace Williamug\Audited\Support;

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

        return '<script src="' . e($url) . '" defer></script>';
    }
}
