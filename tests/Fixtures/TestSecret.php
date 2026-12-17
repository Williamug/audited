<?php

namespace Williamug\Audited\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Williamug\Audited\Traits\Auditable;

class TestSecret extends Model
{
    use Auditable;

    protected $table = 'secrets';

    protected $guarded = [];

    protected $casts = [
        'token'      => 'encrypted',
        'options'    => 'encrypted:array',
        'meta'       => 'array',
        'expires_at' => 'datetime',
    ];

    // Protected on purpose: the package must be able to read it.
    protected array $auditExclude = ['internal_note'];

    // An application-level accessor that reveals a stored value.
    public function getPinAttribute(?string $value): ?string
    {
        return $value === null ? null : base64_decode($value);
    }
}
