<?php

namespace App\Support;

use App\Models\Page;
use App\Models\ReusableBlock;
use App\Models\Template;

class VisualBuilder
{
    public const TYPES = [
        'page' => Page::class,
        'template' => Template::class,
        'block' => ReusableBlock::class,
    ];

    public static function urlFor(string $type, int $id): string
    {
        return route('builder.edit', ['type' => $type, 'id' => $id]);
    }

    public static function modelClass(string $type): string
    {
        return self::TYPES[$type] ?? abort(404);
    }
}
