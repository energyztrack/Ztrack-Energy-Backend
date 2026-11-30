<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, HasRoles;

    public const SUB_ROLES = [
        'tele_sales',
        'sales_executive',
        'installer',
        'documentator',
        'subsidy_team',
    ];

    protected $fillable = [
        'custom_id',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'sub_role',
        'assigned_pincodes',
        'max_daily_visits',
        'pin_code',
        'fcm_token',
        'preferred_language',
        'profile_photo',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'pin_code',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'assigned_pincodes' => 'array',
        'max_daily_visits' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (User $user) {
            if (empty($user->custom_id)) {
                $prefix = $user->role === 'admin' ? 'SRA' : 'SRE';
                $lastUser = static::withTrashed()
                    ->where('custom_id', 'like', $prefix . '%')
                    ->orderBy('id', 'desc')
                    ->first();

                $nextNumber = ($lastUser && $lastUser->custom_id)
                    ? ((int) substr($lastUser->custom_id, 3)) + 1
                    : 1;

                $user->custom_id = $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            }
        });
    }

    /**
     * Effective role slug used across Ztrack RBAC & Flutter navigation.
     */
    public function effectiveRole(): string
    {
        if ($this->role === 'admin') {
            return 'admin';
        }

        return $this->sub_role ?: 'employee';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasSubRole(string ...$subRoles): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array($this->sub_role, $subRoles, true);
    }

    public function verifyPin(string $pin): bool
    {
        if (empty($this->pin_code)) {
            return false;
        }

        if (strlen($this->pin_code) === 4) {
            return hash_equals($this->pin_code, $pin);
        }

        return Hash::check($pin, $this->pin_code);
    }

    public function setPin(string $pin): void
    {
        $this->pin_code = Hash::make($pin);
    }

    public function employeeProfile()
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function teleSalesLeads()
    {
        return $this->hasMany(Lead::class, 'assigned_tele_sales_id');
    }

    public function salesExecutiveLeads()
    {
        return $this->hasMany(Lead::class, 'assigned_sales_exec_id');
    }

    public function assignedProjects()
    {
        return $this->hasMany(Project::class, 'assigned_to');
    }

    public function installerProjects()
    {
        return $this->hasMany(Project::class, 'assigned_installer_id');
    }

    public function documentatorProjects()
    {
        return $this->hasMany(Project::class, 'assigned_documentator_id');
    }

    public function subsidyProjects()
    {
        return $this->hasMany(Project::class, 'assigned_subsidy_user_id');
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class);
    }

    public function dailyVisitCount(?string $date = null): int
    {
        $targetDate = $date ?: now()->toDateString();

        return $this->salesExecutiveLeads()
            ->whereDate('visit_scheduled_date', $targetDate)
            ->whereNotIn('status', ['lost', 'reverted'])
            ->count();
    }

    public function hasVisitCapacity(?string $date = null): bool
    {
        return $this->dailyVisitCount($date) < ($this->max_daily_visits ?: 5);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeBySubRole($query, string $subRole)
    {
        return $query->where('role', 'employee')->where('sub_role', $subRole);
    }

    public function scopeByPincode($query, string $pincode)
    {
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query->where('assigned_pincodes', 'like', '%"' . $pincode . '"%');
        }

        return $query->whereJsonContains('assigned_pincodes', $pincode);
    }

    public function scopeAvailable($query, ?string $date = null)
    {
        $targetDate = $date ?: now()->toDateString();

        return $query->active()
            ->where(function ($q) use ($targetDate) {
                $q->whereRaw(
                    '(SELECT COUNT(*) FROM leads WHERE leads.assigned_sales_exec_id = users.id AND DATE(leads.visit_scheduled_date) = ? AND leads.status NOT IN (?, ?) AND leads.deleted_at IS NULL) < users.max_daily_visits',
                    [$targetDate, 'lost', 'reverted']
                );
            });
    }
}
