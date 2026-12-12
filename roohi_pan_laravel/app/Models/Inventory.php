<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    protected $table = 'inventory';

    protected $fillable = [
        'item_name',
        'quantity',
        'active',
        'menu_item_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'active' => 'boolean',
        ];
    }
}
