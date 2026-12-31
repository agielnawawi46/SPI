<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * Roles that can only be assigned by an Administrator (never self-selected during onboarding).
     */
    public const PRIVILEGED_ROLES = ['kspi', 'auditor', 'direktur', 'komisaris', 'admin'];

    /**
     * Roles that new self-registered Google SSO users may select during onboarding.
     */
    public const SELF_SELECTABLE_ROLES = ['manager', 'asman', 'staff'];

    /**
     * Roles whose department is either null (standalone) or automatically derived from the role (SPI).
     */
    public const STANDALONE_OR_AUTO_DEPT_ROLES = ['direktur', 'komisaris', 'admin', 'kspi', 'auditor'];

    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'avatar',
        'department_id',
        'position',
        'nip',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    // ============================================
    // Relationships
    // ============================================

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'created_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'approver_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(SpiNotification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    // ============================================
    // Helper Methods
    // ============================================

    /**
     * Get the primary role name for display.
     */
    public function getRoleNameAttribute(): string
    {
        return $this->getRoleNames()->first() ?? '-';
    }

    /**
     * Get unread notification count.
     */
    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->where('is_read', false)->count();
    }

    /**
     * Check if user is in the SPI internal team (Auditor, KSPI).
     */
    public function isSpiTeam(): bool
    {
        return $this->hasAnyRole(['kspi', 'auditor']);
    }

    /**
     * Check if user is an Auditee (either manager or staff level).
     */
    public function isAuditee(): bool
    {
        return $this->hasAnyRole(['manager', 'asman', 'staff']);
    }

    /**
     * Check if user is a Komisaris.
     */
    public function isKomisaris(): bool
    {
        return $this->hasRole('komisaris');
    }

    /**
     * Check if user holds a standalone or auto-assigned role that does not require manual department selection.
     */
    public function isStandaloneRole(): bool
    {
        return $this->hasAnyRole(self::STANDALONE_OR_AUTO_DEPT_ROLES);
    }

    /**
     * Resolve the department_id automatically for privileged roles, or keep the selected department for auditee roles.
     */
    public static function resolveDepartmentForRole(string $role, mixed $requestedDepartmentId = null): ?int
    {
        $role = strtolower(trim($role));

        if (in_array($role, ['direktur', 'komisaris', 'admin'], true)) {
            return null;
        }

        if ($role === 'kspi') {
            return Department::where('code', 'SPI')->value('id');
        }

        if ($role === 'auditor') {
            return Department::where('code', 'ST_AUDIT')->value('id')
                ?? Department::where('code', 'SPI')->value('id');
        }

        return !empty($requestedDepartmentId) ? (int) $requestedDepartmentId : null;
    }

    /**
     * Resolve custom department creation when LAIN is selected, or return resolved department ID.
     */
    public static function resolveOrCreateDepartment(string $role, mixed $requestedDepartmentId, ?string $customDepartment): ?int
    {
        $role = strtolower(trim($role));

        if (in_array($role, self::STANDALONE_OR_AUTO_DEPT_ROLES, true)) {
            return self::resolveDepartmentForRole($role, null);
        }

        $lainDept = Department::where('code', 'LAIN')->first();
        if ($lainDept && (string) $requestedDepartmentId === (string) $lainDept->id && !empty(trim((string) $customDepartment))) {
            $customDeptName = trim((string) $customDepartment);
            $code = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', $customDeptName), 0, 4));
            if (empty($code)) {
                $code = 'CUST';
            }

            $roleLevel = in_array($role, self::SELF_SELECTABLE_ROLES, true) ? $role : 'staff';
            $newDept = Department::firstOrCreate(
                ['name' => $customDeptName],
                ['code' => $code, 'description' => $customDeptName, 'level' => $roleLevel, 'is_active' => true]
            );

            return $newDept->id;
        }

        return !empty($requestedDepartmentId) ? (int) $requestedDepartmentId : null;
    }

    /**
     * Check if user is ready to access the application.
     *
     * - Unregistered Google SSO users start with no role and must complete onboarding.
     * - Privileged roles (admin, auditor, kspi, direktur, komisaris) can only be provisioned by Admin
     *   and may enter directly even if NIP was left optional during Admin creation.
     * - Auditee roles require an assigned official department.
     */
    public function isProfileComplete(): bool
    {
        if ($this->roles()->count() === 0) {
            return false;
        }

        if ($this->hasAnyRole(self::PRIVILEGED_ROLES)) {
            return true;
        }

        return !empty($this->department_id);
    }
}
