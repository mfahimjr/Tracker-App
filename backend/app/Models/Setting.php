<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Company-wide settings as JSON values, keyed by name (tracker-2-phase4-ai, requirement 9.4). */
class Setting extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function read(string $key, mixed $default = null): mixed
    {
        $row = static::query()->find($key);

        return $row === null ? $default : $row->value;
    }

    public static function write(string $key, mixed $value, ?User $by = null): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by?->id]);
    }
}
