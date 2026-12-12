<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Item extends Model
{
    protected $fillable = ['name', 'category', 'price', 'stock'];

    public function inventoryRecord(): HasOne
    {
        return $this->hasOne(Inventory::class, 'menu_item_id');
    }
}
