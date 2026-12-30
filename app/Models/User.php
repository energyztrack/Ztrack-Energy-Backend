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

    public const ROLES = [
        'super_admin',
        'admin',
        'employee',
    ];

    public const SUB_ROLES = [
        'tele_sales',
        'sales_executive',
        'manager',
        'installer',
        'documentator',
        'subsidy_team',
        'collection_team',
    ];

    protected $fillable = [
        'custom_id',
        'name',
        'email',
        'phone',
        'password',
        'pin_hash',
        'role',
        'sub_role',
        'is_supervisor',
        'preferred_language',
        'fcm_token',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'pin_hash',
        'remember_token',
        'two_factor_secret',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'is_supervisor' => 'boolean',
        // Encrypted at rest (APP_KEY); never mass-assignable, set only by the 2FA controller
        'two_factor_secret' => 'encrypted',
        'two_factor_confirmed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (User $user) {
            if (empty($user->custom_id)) {
                $prefix = match ($user->role) {
                    'super_admin' => 'SRS',
                    'admin' => 'SRA',
                    default => 'SRE',
                };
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

    public function effectiveRole(): string
    {
        if (in_array($this->role, ['super_admin', 'admin'], true)) {
            return $this->role;
        }

        return $this->sub_role ?: 'employee';
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['super_admin', 'admin'], true);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && !empty($this->two_factor_secret);
    }

    public function isSupervisor(): bool
    {
        return (bool) $this->is_supervisor
            && $this->role === 'employee'
            && !empty($this->sub_role);
    }

    public function scopeSupervisors($query)
    {
        return $query->where('role', 'employee')->where('is_supervisor', true);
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
        if (empty($this->pin_hash)) {
            return false;
        }

        if (strlen($this->pin_hash) === 4) {
            // Legacy plaintext PIN: verify once, then transparently upgrade to a salted bcrypt hash
            if (!hash_equals($this->pin_hash, $pin)) {
                return false;
            }
            $this->forceFill(['pin_hash' => Hash::make($pin)])->saveQuietly();

            return true;
        }

        return Hash::check($pin, $this->pin_hash);
    }

    public function setPin(string $pin): void
    {
        $this->pin_hash = Hash::make($pin);
    }

    public function getAssignedPincodesAttribute(): array
    {
        return $this->employeeProfile?->assigned_pincodes ?? [];
    }

    public function getMaxDailyVisitsAttribute(): int
    {
        return (int) ($this->employeeProfile?->max_daily_visits ?? 5);
    }

    public function employeeProfile()
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function teleSalesLeads()
    {
        return $this->hasMany(Lead::class, 'tele_sales_id');
    }

    public function salesExecutiveLeads()
    {
        return $this->hasMany(Lead::class, 'sales_executive_id');
    }

    public function managerProjects()
    {
        return $this->hasMany(Project::class, 'manager_id');
    }

    public function installerProjects()
    {
        return $this->hasMany(Project::class, 'installer_id');
    }

    public function assignedComplaints()
    {
        return $this->hasMany(CustomerComplaint::class, 'assigned_installer_id');
    }

    public function documentatorProjects()
    {
        return $this->hasMany(Project::class, 'documentator_id');
    }

    public function subsidyProjects()
    {
        return $this->hasMany(Project::class, 'subsidy_team_id');
    }

    public function collectionProjects()
    {
        return $this->hasMany(Project::class, 'collection_team_id');
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class, 'created_by_user_id');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    public function dailyVisitCount(?string $date = null): int
    {
        $targetDate = $date
            ? \Carbon\Carbon::parse($date)->toDateString()
            : now()->toDateString();

        return $this->salesExecutiveLeads()
            ->where('scheduled_visit_date', $targetDate)
            ->whereNotIn('current_stage', array_merge(['lost'], Lead::FOLLOW_UP_STAGES))
            ->count();
    }

    public function totalVisitsAssignedCount(): int
    {
        return $this->salesExecutiveLeads()->count();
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
        return $query->whereHas('employeeProfile', function ($q) use ($pincode) {
            if ($q->getConnection()->getDriverName() === 'sqlite') {
                $q->where('assigned_pincodes', 'like', '%"' . $pincode . '"%');
            } else {
                $q->whereJsonContains('assigned_pincodes', $pincode);
            }
        });
    }
}
