<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'group_id', 'item_id', 'shopping_entry_id', 'user_id', 'operation',
        'quantity_change', 'note', 'operated_at',
    ];

    protected $casts = ['operated_at' => 'datetime'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
