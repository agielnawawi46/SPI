@extends('layouts.app')
@section('title', $document->title)
@section('page_title', 'Detail Dokumen QA')

@section('breadcrumbs')
    <a href="{{ route('dashboard') }}" class="breadcrumb-link">Dashboard</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('other-activities.qa.index', ['type' => $document->documentType?->slug]) }}" class="breadcrumb-link">Quality Assurance</a>
    <span class="breadcrumb-separator">/</span>
    <span class="breadcrumb-current">{{ $document->title }}</span>
@endsection

@section('content')
<div class="space-y-6">

    @php
        $user = Auth::user();
        $isStQaDigital = $document->documentType?->slug === 'st-qa' && $document->isDigitalFormWorkflow();
        $canSubmitToKspi = $isStQaDigital
            && in_array($document->status, ['draft','revised'])
            && ($document->created_by === $user->id || $user->hasRole('admin'));
    @endphp

    {{-- Header --}}
    <x-detail-header
        :title="$document->title"
        :statusLabel="$document->status_label"
        :statusColor="$document->status_color"
        :backUrl="route('other-activities.qa.index', ['type' => $document->documentType?->slug])"
        :meta="[
            ['label' => 'Jenis', 'value' => $document->documentType?->name ?? '-'],
            ['label' => 'Dibuat oleh', 'value' => $document->creator?->name ?? '-'],
            ['label' => 'Tanggal', 'value' => $document->created_at->format('d F Y')],
        ]"
    >
        <x-slot:actions>
            @if($isStQaDigital)
                <a href="{{ route('other-activities.qa.pdf', $document) }}" class="btn-secondary bg-white text-red-700 border-red-200 hover:bg-red-50 text-sm shadow-2xs" target="_blank">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Export PDF</span>
                </a>
            @endif
            @if($document->canBeEditedBy($user))
                <a href="{{ route('other-activities.qa.edit', $document) }}" class="btn-secondary bg-white text-sm shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>Edit</span>
                </a>
            @endif
        </x-slot:actions>

        @if($canSubmitToKspi)
            <x-slot:primary>
                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-lg">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    Belum diajukan ke KSPI
                </span>
                <form action="{{ route('approvals.submit', ['type' => 'document', 'id' => $document->id]) }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="btn-primary text-sm shadow-sm cursor-pointer" onclick="return confirm('Kirim dokumen ini ke KSPI untuk direview?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        <span>Kirim ke KSPI</span>
                    </button>
                </form>
            </x-slot:primary>
        @endif
    </x-detail-header>

    {{-- Approval section for STQ (Digital Form Workflow - Opsi 2) --}}
    @if($isStQaDigital)
    @php
        $pendingKspi = $document->approvals->where('approval_level', 1)->where('action', null)->first();
        $pendingDir  = $document->approvals->where('approval_level', 2)->where('action', null)->first();
        $hasTopSections = $document->approvals->isNotEmpty()
            || in_array($document->status, [
                \App\Models\Document::STATUS_PENDING_KSPI,
                \App\Models\Document::STATUS_PENDING_DIREKTUR,
                \App\Models\Document::STATUS_READY_FOR_SIGNATURE,
                \App\Models\Document::STATUS_PENDING_SIGNED_VERIFICATION,
                \App\Models\Document::STATUS_APPROVED,
            ]);
    @endphp

    {{-- CARD 2: Persetujuan & Dokumen Resmi Digital ST QA --}}
    <div class="card overflow-hidden {{ $document->status === \App\Models\Document::STATUS_APPROVED ? 'border-emerald-200' : '' }} print:border-0 print:shadow-none">
        @include('partials.signed-document-panel', ['document' => $document, 'pdfRoute' => route('other-activities.qa.pdf', $document), 'embedded' => true])

        @if($document->status === 'pending_kspi' && $user->hasRole('kspi') && $pendingKspi)
        <div class="p-5 bg-blue-50/20 border-t border-surface-200 print:hidden">
            <h3 class="font-semibold text-charcoal mb-1">Tindakan Review Substansi KSPI</h3>
            <p class="text-sm text-charcoal-muted mb-4">Periksa isi ST QA sebelum dilanjutkan ke Direktur.</p>
            <form action="{{ route('approvals.action', $pendingKspi) }}" method="POST" class="space-y-3">
                @csrf
                <textarea name="comments" class="form-textarea w-full text-sm" rows="2" placeholder="Catatan (opsional untuk setujui, wajib diisi jika meminta revisi)"></textarea>
                @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="action" value="approve" class="btn-primary text-sm flex-1 cursor-pointer" onclick="return confirm('Setujui substansi dokumen ini dan teruskan ke Direktur?')">
                        Setujui Substansi &amp; Teruskan ke Direktur
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 cursor-pointer" onclick="return confirm('Kembalikan dokumen ini untuk direvisi?')">
                        Kembalikan (Revisi)
                    </button>
                </div>
            </form>
        </div>
        @endif

        @if($document->status === 'pending_direktur' && $user->hasRole('direktur') && $pendingDir)
        <div class="p-5 bg-purple-50/20 border-t border-surface-200 print:hidden">
            <h3 class="font-semibold text-charcoal mb-1">Persetujuan Substansi Direktur (Siap Cetak)</h3>
            <p class="text-sm text-charcoal-muted mb-4">Dokumen telah disetujui KSPI. Setujui substansi agar dokumen siap dicetak dan ditandatangani basah.</p>
            <form action="{{ route('approvals.action', $pendingDir) }}" method="POST" class="space-y-3">
                @csrf
                <textarea name="comments" class="form-textarea w-full text-sm" rows="2" placeholder="Catatan (opsional untuk setujui, wajib diisi jika meminta revisi)"></textarea>
                @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="action" value="approve" class="btn-primary text-sm flex-1 cursor-pointer" onclick="return confirm('Setujui substansi dokumen ini agar siap dicetak dan ditandatangani basah?')">
                        Setujui Substansi (Siap Cetak TTD Basah)
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 cursor-pointer" onclick="return confirm('Kembalikan dokumen ini untuk direvisi?')">
                        Kembalikan (Revisi)
                    </button>
                </div>
            </form>
        </div>
        @endif

        {{-- STQ Document Preview Embedded Inside Card 2 --}}
        <div class="px-5 py-3.5 bg-surface-50/80 border-b border-surface-200 flex flex-wrap items-center justify-between gap-2 print:hidden {{ $hasTopSections ? 'border-t' : '' }}">
            <div>
                <h4 class="text-sm font-bold text-charcoal">Dokumen Resmi Digital Sistem</h4>
                <p class="text-xs text-charcoal-muted">Lembar formulir standar yang diterbitkan dan diverifikasi melalui sistem.</p>
            </div>
            <span class="badge badge-draft">Pratinjau A4</span>
        </div>
        <div class="p-4 sm:p-6 bg-surface-100/75 overflow-x-auto print:p-0 print:bg-transparent [&_.a4-page-wrapper:last-child]:mb-0">
            @include('assurance.partials.a4-preview')
        </div>
    </div>
    @endif

    {{-- Attachments (Dokumen Non-Digital / Upload-Only) --}}
    @if(!$document->isDigitalFormWorkflow() && ($document->supportingAttachments->count() > 0 || in_array($document->documentType?->slug, ['pk-qa', 'kk-qa', 'lap-qa'])))
    <div class="card border-l-4 {{ $document->isApproved() ? 'border-l-emerald-500' : 'border-l-amber-400' }}">
        <div class="card-header bg-surface-50 border-b border-surface-200 flex justify-between items-center">
            <h3 class="card-title text-charcoal flex items-center gap-2">
                <svg class="w-5 h-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Dokumen Utama & Pengesahan
            </h3>
            <span class="badge {{ $document->status_color }}">{{ $document->status_label }}</span>
        </div>
        <div class="card-body p-6">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2">
                    <h4 class="font-semibold text-charcoal mb-3 text-sm">File Dokumen yang Diunggah:</h4>
                    @if($document->supportingAttachments->count() > 0)
                        <div class="space-y-3">
                            @foreach($document->supportingAttachments as $attachment)
                            @php
                                $ext = strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION));
                            @endphp
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 border border-emerald-400 rounded-xl bg-emerald-50/20 hover:bg-emerald-50/40 hover:border-emerald-500 transition-all gap-3 shadow-xs">
                                <div class="flex items-center gap-3.5 min-w-0">
                                    <x-file-type-icon :ext="$ext" size="lg" />
                                    <div class="min-w-0 truncate">
                                        <div class="flex items-center gap-2">
                                            <p class="text-sm font-semibold text-charcoal truncate" title="{{ $attachment->file_name }}">{{ $attachment->file_name }}</p>
                                            <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-800 bg-emerald-100 px-1.5 py-0.2 rounded border border-emerald-400/80 flex-shrink-0">
                                                <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                Terunggah
                                            </span>
                                        </div>
                                        <p class="text-xs text-charcoal-muted mt-0.5">{{ $attachment->file_size_formatted }} &bull; Diunggah {{ $attachment->created_at->format('d/m/Y H:i') }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0 self-end sm:self-center">
                                    @if($attachment->pdf_path || in_array($ext, ['pdf', 'png', 'jpg', 'jpeg']))
                                        <a href="{{ route('attachments.view', $attachment->id) }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-400 hover:opacity-90 shadow-sm transition-all" title="Lihat Dokumen">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </a>
                                    @endif
                                    <a href="{{ route('attachments.download', $attachment->id) }}" class="btn-icon bg-emerald-600 text-white hover:bg-emerald-500 hover:opacity-90 shadow-sm transition-all" title="Unduh Dokumen">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                    </a>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-charcoal-muted">Belum ada file yang diunggah.</p>
                    @endif
                </div>
                <div>
                    <h4 class="font-semibold text-charcoal mb-3 text-sm">Status Pengesahan:</h4>
                    @if(in_array($document->status, ['draft', 'revised', 'pending_kspi']))
                        @if(Auth::user()->hasRole(['kspi', 'admin']))
                            <div class="bg-amber-50 p-4 rounded-xl border border-amber-200">
                                <form action="{{ route('approvals.approve_direct', $document->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-primary text-sm w-full shadow-sm" onclick="return confirm('Sahkan dokumen ini secara langsung?')">
                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Sahkan Dokumen
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="bg-amber-50 p-4 rounded-xl border border-amber-200 flex flex-col items-center text-center">
                                <p class="text-sm font-medium text-amber-700">Menunggu Pengesahan KSPI/Admin</p>
                            </div>
                        @endif
                    @elseif($document->isApproved())
                        <div class="bg-emerald-50 p-4 rounded-xl border border-emerald-200 flex items-center gap-3">
                            <div class="p-2.5 bg-emerald-100 text-emerald-700 rounded-xl flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div>
                                <p class="font-semibold text-emerald-900 text-sm">Telah Disahkan</p>
                                <p class="text-xs text-emerald-700 mt-0.5">{{ $document->approved_at ? $document->approved_at->format('d/m/Y H:i') : '-' }}</p>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
