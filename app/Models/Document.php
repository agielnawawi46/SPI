<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_KSPI = 'pending_kspi';
    public const STATUS_PENDING_DIREKTUR = 'pending_direktur';
    public const STATUS_READY_FOR_SIGNATURE = 'ready_for_signature';
    public const STATUS_PENDING_SIGNED_VERIFICATION = 'pending_signed_verification';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVISED = 'revised';

    public const DIGITAL_WORKFLOW_SLUGS = ['surat-tugas', 'st-qa', 'bak', 'monitoring-tl'];

    protected $fillable = [
        'uuid',
        'document_number',
        'document_type_id',
        'pkpt_id',
        'audit_assignment_id',
        'created_by',
        'department_id',
        'title',
        'header_text',
        'content',
        'audit_type',
        'status',
        'qr_code_path',
        'qr_code_path_auditee',
        'qr_code_path_auditor',
        'approved_at',
        'signed_rejection_note',
        'tgl_pka',
        'disusun_oleh',
        'disahkan_oleh',
        'tgl_entry',
        'peserta_entry',
        'tgl_kka',
        'direview_disahkan_oleh',
        'tgl_lha',
        'pengesahan_lha',
        'distribusi_lha',
        'tgl_distribusi_lha',
        'tgl_stg',
        'auditee',
        'auditee_id',
        'jadwal_audit',
        'jadwal_mulai',
        'jadwal_selesai',
        'lingkup_audit',
        'ketua_tim',
        'anggota_tim',
        'tujuan_audit',
        'periode_audit',
        'penandatangan_stg',
        'header_image',
        'judul_dokumen',
        'footer_image',
        'deskripsi_pembuka',
        'deskripsi_penutup',
        'tim_audit',
        'jabatan_direktur',
        'nama_direktur',
        'nama_kspi',
        'nama_pimpinan_klien',
        'nama_jabatan',
        'nip',
        'bidang_tugas',
        'deskripsi_permasalahan',
        'tujuan_konsultasi',
        'waktu_penyelesaian',
        'pengungkapan',
        'nomor_formulir',
        'tanggal_formulir',
        'review_permohonan',
        'kesimpulan',
        'alasan',
        'report_month',
        'report_year',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'tgl_pka' => 'date',
            'tgl_entry' => 'date',
            'tgl_kka' => 'date',
            'tgl_lha' => 'date',
            'tgl_distribusi_lha' => 'date',
            'tgl_stg' => 'date',
            'jadwal_mulai' => 'date',
            'jadwal_selesai' => 'date',
            'tim_audit' => 'array',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    // ============================================
    // Relationships
    // ============================================

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function auditAssignment(): BelongsTo
    {
        return $this->belongsTo(AuditAssignment::class);
    }

    public function pkpt(): BelongsTo
    {
        return $this->belongsTo(Pkpt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AuditAssignment::class);
    }

    public function auditeeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auditee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class);
    }

    public function supportingAttachments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class)
            ->where(function ($q) {
                $q->whereNull('category')
                  ->orWhere('category', DocumentAttachment::CATEGORY_SUPPORTING);
            });
    }

    public function signedDocuments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class)
            ->where('category', DocumentAttachment::CATEGORY_SIGNED_DOCUMENT);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    // ============================================
    // Scopes & Helpers
    // ============================================

    public function scopeVisibleToDivision($query, User $user)
    {
        $dept = $user->department;
        $allowedIds = $dept
            ? array_unique(array_merge($dept->getAllChildIds(), $dept->getAllParentIds()))
            : ($user->department_id ? [$user->department_id] : []);

        return $query->where(function ($q) use ($user, $allowedIds) {
            $q->where('created_by', $user->id)
              ->orWhere('auditee_id', $user->id);

            if (!empty($allowedIds)) {
                $q->orWhereIn('department_id', $allowedIds)
                  ->orWhereHas('creator', fn ($cq) => $cq->whereIn('department_id', $allowedIds));
            }
        });
    }

    public function belongsToUserDivision(User $user): bool
    {
        if ($this->created_by === $user->id || $this->auditee_id === $user->id) {
            return true;
        }

        $dept = $user->department;
        $allowedIds = $dept
            ? array_unique(array_merge($dept->getAllChildIds(), $dept->getAllParentIds()))
            : ($user->department_id ? [$user->department_id] : []);

        if (empty($allowedIds)) {
            return false;
        }

        if ($this->department_id && in_array($this->department_id, $allowedIds)) {
            return true;
        }

        $creatorDeptId = $this->creator?->department_id;
        return $creatorDeptId && in_array($creatorDeptId, $allowedIds);
    }

    public function isDigitalFormWorkflow(): bool
    {
        $slug = $this->documentType?->slug;

        if (in_array($slug, ['bak', 'monitoring-tl'])) {
            return true;
        }

        if (in_array($slug, ['surat-tugas', 'st-qa'])) {
            return $this->approvals()->exists()
                || in_array($this->status, [
                    self::STATUS_PENDING_DIREKTUR,
                    self::STATUS_READY_FOR_SIGNATURE,
                    self::STATUS_PENDING_SIGNED_VERIFICATION,
                ])
                || $this->supportingAttachments()->count() === 0;
        }

        return false;
    }

    public function canUploadSignedDocument(User $user): bool
    {
        if ($this->status !== self::STATUS_READY_FOR_SIGNATURE) {
            return false;
        }

        if ($user->hasRole(['auditor', 'kspi', 'admin'])) {
            return true;
        }

        // BAK (TTD Basah KSPI & Pimpinan Klien): pihak Auditee divisi terkait (Staff/Asman/Manager) juga dapat mengunggah scan PDF final
        if ($this->documentType?->slug === 'bak' && $user->hasRole(['staff', 'asman', 'manager'])) {
            return $this->belongsToUserDivision($user);
        }

        return false;
    }

    public function canVerifySignedDocument(User $user): bool
    {
        return $this->status === self::STATUS_PENDING_SIGNED_VERIFICATION
            && $user->hasRole(['kspi', 'admin']);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT                       => 'Draft',
            self::STATUS_PENDING_KSPI                => 'Menunggu Review KSPI',
            self::STATUS_PENDING_DIREKTUR            => 'Menunggu Review Direktur',
            self::STATUS_READY_FOR_SIGNATURE         => 'Menunggu Upload TTD Basah',
            self::STATUS_PENDING_SIGNED_VERIFICATION => 'Menunggu Konfirmasi Berkas TTD',
            self::STATUS_APPROVED                    => 'Closed',
            self::STATUS_REJECTED                    => 'Ditolak',
            self::STATUS_REVISED                     => 'Perlu Revisi',
            default                                  => $this->status,
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            self::STATUS_DRAFT                       => 'badge-draft',
            self::STATUS_PENDING_KSPI,
            self::STATUS_PENDING_DIREKTUR,
            self::STATUS_PENDING_SIGNED_VERIFICATION => 'badge-pending',
            self::STATUS_READY_FOR_SIGNATURE         => 'badge-in-progress',
            self::STATUS_APPROVED                    => 'badge-approved',
            self::STATUS_REJECTED                    => 'badge-rejected',
            self::STATUS_REVISED                     => 'badge-warning',
            default                                  => 'badge-draft',
        };
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function canBeEditedBy(User $user): bool
    {
        $typeSlug = $this->documentType?->slug;

        // Lock substantive edits once document is approved for wet-signature or beyond
        if (in_array($typeSlug, self::DIGITAL_WORKFLOW_SLUGS) && in_array($this->status, [
            self::STATUS_READY_FOR_SIGNATURE,
            self::STATUS_PENDING_SIGNED_VERIFICATION,
            self::STATUS_APPROVED,
        ])) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        // Surat Tugas Audit: allow auditor, kspi, direktur to edit before ready for signature
        if ($typeSlug === 'surat-tugas' && !in_array($this->status, [
            self::STATUS_READY_FOR_SIGNATURE,
            self::STATUS_PENDING_SIGNED_VERIFICATION,
            self::STATUS_APPROVED,
        ])) {
            if ($user->hasRole(['auditor', 'kspi', 'direktur'])) {
                return true;
            }
        }

        // For other documents created by auditor, they should be able to edit their drafts
        if ($user->hasRole('auditor') && in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISED]) && $this->created_by === $user->id) {
            return true;
        }

        // If the user is an auditor but didn't match the above, they cannot edit
        if ($user->hasRole('auditor')) {
            return false;
        }

        // Creator (or same-division Asman/Manager for BAK) can edit when draft or revised
        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISED])) {
            if ($this->created_by === $user->id) {
                return true;
            }
            if ($typeSlug === 'bak' && $user->hasRole(['asman', 'manager']) && $this->belongsToUserDivision($user)) {
                return true;
            }
        }

        // KSPI can edit when pending KSPI review
        if ($this->status === self::STATUS_PENDING_KSPI && $user->hasRole('kspi')) {
            return true;
        }

        // Direktur can edit when pending Direktur review
        if ($this->status === self::STATUS_PENDING_DIREKTUR && $user->hasRole('direktur')) {
            return true;
        }

        return false;
    }

    public function canBeDeletedBy(User $user): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        // Auditor is view-only for assurance documents
        if ($user->hasRole('auditor')) {
            return false;
        }

        // Creator can delete only when still draft or revised (not yet submitted)
        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISED]) && $this->created_by === $user->id) {
            return true;
        }

        // KSPI and Direktur with delete permission can delete — but NOT finalized / wet-sign locked documents
        if ($user->hasPermissionTo('assurance.delete')) {
            return !in_array($this->status, [
                self::STATUS_READY_FOR_SIGNATURE,
                self::STATUS_PENDING_SIGNED_VERIFICATION,
                self::STATUS_APPROVED,
            ]);
        }

        return false;
    }
}
