<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SiteVisit extends Model
{
    use HasFactory;

    public const OUTCOMES = ['pending', 'postponed_follow_up', 'agreed_proceed'];

    protected $fillable = [
        'lead_id',
        'sales_executive_id',
        'executive_selfie_r2_url',
        'visit_lat',
        'visit_lng',
        'latitude',
        'longitude',
        'location_map_url',
        'stamped_at',
        'visited_at',
        'visit_outcome',
        'remarks',
    ];

    protected $casts = [
        'visit_lat' => 'decimal:8',
        'visit_lng' => 'decimal:8',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'stamped_at' => 'datetime',
        'visited_at' => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'sales_executive_id');
    }
}
