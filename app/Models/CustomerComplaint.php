<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerComplaint extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'generation_issue',
        'inverter_fault',
        'panel_structure',
        'net_metering_delay',
        'subsidy_query',
        'other',
    ];

    public const CATEGORY_LABELS = [
        'generation_issue' => 'Low / No Solar Generation',
        'inverter_fault' => 'Inverter Fault / Error',
        'panel_structure' => 'Panel / Mounting Structure Issue',
        'net_metering_delay' => 'Net Metering Delay',
        'subsidy_query' => 'PM Surya Ghar / State Subsidy Query',
        'other' => 'Other Support Issue',
    ];

    public const STATUSES = [
        'open',
        'in_progress',
        'installer_assigned',
        'resolved',
    ];

    public const STATUS_LABELS = [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'installer_assigned' => 'Technician Assigned',
        'resolved' => 'Resolved',
    ];

    protected $fillable = [
        'complaint_code',
        'project_id',
        'consumer_name',
        'phone',
        'ca_number',
        'address',
        'pincode',
        'category',
        'description',
        'attachment_r2_path',
        'status',
        'assigned_manager_id',
        'assigned_installer_id',
        'repair_proof_r2_path',
        'resolution_notes',
        'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (CustomerComplaint $complaint) {
            if (empty($complaint->complaint_code)) {
                $complaint->complaint_code = static::generateUniqueComplaintCode();
            }
        });
    }

    /**
     * Atomically generate the next sequential ZTC-{YEAR}-0001 complaint ticket code.
     */
    public static function generateUniqueComplaintCode(?int $year = null): string
    {
        $targetYear = $year ?? (int) now('Asia/Kolkata')->format('Y');
        $prefix = "ZTC-{$targetYear}-";

        $codes = static::where('complaint_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('complaint_code');

        $maxSeq = 0;
        foreach ($codes as $code) {
            $suffix = substr((string) $code, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $maxSeq = max($maxSeq, (int) $suffix);
            }
        }

        $next = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        while (static::where('complaint_code', $candidate)->exists()) {
            $next++;
            $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function assignedManager()
    {
        return $this->belongsTo(User::class, 'assigned_manager_id');
    }

    public function assignedInstaller()
    {
        return $this->belongsTo(User::class, 'assigned_installer_id');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
