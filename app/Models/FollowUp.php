<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FollowUp extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'document_id', 'auditee_department_id', 'finding', 'recommendation',
        'sebab', 'akibat', 'evaluasi_tl',
        'due_date', 'status', 'assigned_to', 'approval_status', 'notes', 'created_by',
        'pic_name', 'pic_email',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function auditeeDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'auditee_department_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(FollowUpEvidence::class);
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    public function scopeVisibleToAuditee($query, User $user)
    {
        $dept = $user->department;
        $allowedIds = $dept
            ? array_unique(array_merge($dept->getAllChildIds(), $dept->getAllParentIds()))
            : ($user->department_id ? [$user->department_id] : []);
        $userEmail = strtolower(trim($user->email ?? ''));

        return $query->where(function ($q) use ($allowedIds, $user, $userEmail) {
            if (!empty($allowedIds)) {
                $q->whereIn('auditee_department_id', $allowedIds);
            }
            $q->orWhere('assigned_to', $user->id);
            if ($userEmail !== '') {
                $q->orWhereRaw('LOWER(TRIM(pic_email)) = ?', [$userEmail]);
            }
        });
    }

    public function canBeAccessedByAuditee(User $user): bool
    {
        if ($this->assigned_to == $user->id) {
            return true;
        }

        $userEmail = strtolower(trim($user->email ?? ''));
        if ($userEmail !== '' && strtolower(trim($this->pic_email ?? '')) === $userEmail) {
            return true;
        }

        $dept = $user->department;
        $allowedIds = $dept
            ? array_unique(array_merge($dept->getAllChildIds(), $dept->getAllParentIds()))
            : ($user->department_id ? [$user->department_id] : []);

        return $this->auditee_department_id && in_array($this->auditee_department_id, $allowedIds);
    }

    public function isVerifiedBySpi(): bool
    {
        return $this->approval_status === 'approved'
            || in_array($this->status, ['closed', 'tdd']);
    }

    public function isOverdue(): bool
    {
        return !in_array($this->status, ['completed', 'closed', 'tdd'])
            && $this->due_date->isPast();
    }

    public function getDaysRemainingAttribute(): int
    {
        return now()->diffInDays($this->due_date, false);
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'open'        => 'Belum Ditindaklanjuti',
            'in_progress' => 'Dalam Proses',
            'completed'   => 'Selesai',
            'closed'      => 'Closed',
            'tdd'         => 'Tidak Dapat Ditindaklanjuti',
            'overdue'     => 'Melewati Jatuh Tempo',
            default       => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'open'        => 'badge-open',
            'in_progress' => 'badge-in-progress',
            'completed',
            'closed'      => 'badge-approved',
            'tdd'         => 'badge-draft',
            'overdue'     => 'badge-overdue',
            default       => 'badge-draft',
        };
    }

    public function getApprovalStatusLabelAttribute(): string
    {
        if ($this->status === 'closed' || $this->approval_status === 'approved') {
            return 'Closed';
        }
        if ($this->status === 'tdd') {
            return 'TDD';
        }

        $evCount = $this->evidences_count ?? $this->evidences()->count();
        if ($this->approval_status === 'pending') {
            return $evCount > 0 ? 'Draf (Belum Dikirim)' : 'Belum Unggah Bukti';
        }

        return match($this->approval_status) {
            'pending_auditor' => 'Menunggu Konfirmasi Auditor SPI',
            'pending_kspi'    => 'Menunggu Verifikasi KSPI',
            'pending_asman',
            'pending_manager' => 'Menunggu Review Internal',
            'rejected'        => 'Perlu Revisi',
            default           => ucwords(str_replace('_', ' ', $this->approval_status)),
        };
    }

    public function getApprovalStatusColorAttribute(): string
    {
        if ($this->status === 'closed' || $this->approval_status === 'approved') {
            return 'badge-approved';
        }
        if ($this->status === 'tdd') {
            return 'badge-draft';
        }

        $evCount = $this->evidences_count ?? $this->evidences()->count();
        if ($this->approval_status === 'pending') {
            return $evCount > 0 ? 'badge-in-progress' : 'badge-draft';
        }

        return match($this->approval_status) {
            'rejected' => 'badge-rejected',
            default    => 'badge-pending',
        };
    }
}
