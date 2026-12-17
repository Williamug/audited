<?php

namespace Williamug\Audited\Support;

class ValueFormatter
{
    /**
     * Turn a logged value into text for the Blade views. Pivot changes and
     * JSON attributes are logged as arrays, which Blade cannot echo directly.
     */
    public static function format(mixed $value): string
    {
        return match (true) {
            $value === null   => '—',
            is_scalar($value) => (string) $value,
            default           => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
