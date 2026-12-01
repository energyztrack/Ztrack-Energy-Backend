<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DynamicFormDefinition extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_name',
        'field_key',
        'field_label',
        'field_type',
        'options_json',
        'is_required',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'options_json' => 'array',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }
}
