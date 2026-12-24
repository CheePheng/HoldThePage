<?php

namespace App\Models;

use App\Enums\Level;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $draft_id
 * @property string $check
 * @property Level $level
 * @property string $field
 * @property int $at
 * @property int $length
 * @property string|null $said
 * @property string|null $should_be
 * @property string $message
 */
class Finding extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['level' => Level::class];
    }
}
