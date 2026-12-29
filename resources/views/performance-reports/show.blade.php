@extends('layouts.app')
@section('title', $document->title)
@section('page_title', 'Detail Laporan Kinerja')

@section('breadcrumbs')
    <a href="{{ route('dashboard') }}" class="breadcrumb-link">Dashboard</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('performance-reports.index') }}" class="breadcrumb-link">Laporan Kinerja</a>
    <span class="breadcrumb-separator">/</span>
    <span class="breadcrumb-current">{{ $document->title }}</span>
@endsection

@section('content')
<div class="space-y-6">

    @php
        $user = Auth::user();
        $hasAttachment = $document->attachments->count() > 0;
        $pendingKspi = $document->approvals->where('approval_level', 1)->where('action', null)->first();
        $pendingDir  = $document->approvals->where('approval_level', 2)->where('action', null)->first();
    @endphp

    {{-- Performance Report Header Info --}}
    <div class="card">
        <div class="card-header flex flex-col md:flex-row md:items-start justify-between gap-4">
            <div>
                <h2 class="card-title text-xl font-bold text-charcoal">{{ $document->title }}</h2>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-charcoal-muted mt-2">
                    @if($document->report_month)
                        <span>Periode: <strong class="text-charcoal">{{ \Carbon\Carbon::create(null, $document->report_month)->translatedFormat('F') }} {{ $document->report_year }}</strong></span>
                        <span class="text-surface-300">•</span>
                    @endif
                    <span>Dibuat oleh <strong class="text-charcoal">{{ $document->creator?->name ?? '-' }}</strong> pada {{ $document->created_at->format('d F Y') }}</span>
                </div>
            </div>
            
            <div class="flex flex-col sm:flex-row items-center gap-3 flex-shrink-0">
                <span class="badge {{ $document->status_color }}">{{ $document->status_label }}</span>
                
                {{-- Actions --}}
                <div class="flex items-center gap-2">
                    @if($document->canBeEditedBy($user))
                        <a href="{{ route('performance-reports.edit', $document) }}" class="btn-secondary text-sm flex items-center shadow-sm">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            Edit Lampiran
                        </a>
                    @endif
                    <a href="{{ route('performance-reports.index') }}" class="btn-secondary text-sm flex items-center shadow-sm">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Deskripsi / Konten Dokumen --}}
    @if(!empty($document->content))
    <div class="card shadow-sm">
        <div class="card-header bg-surface-50 border-b border-surface-200 py-3.5 px-5">
            <h3 class="text-sm font-bold text-charcoal flex items-center gap-2">
                <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>
                Deskripsi Laporan
            </h3>
        </div>
        <div class="card-body p-5">
            <p class="text-sm text-charcoal leading-relaxed whitespace-pre-wrap">{{ $document->content }}</p>
        </div>
    </div>
    @endif

    {{-- Berkas Lampiran Laporan Kinerja --}}
    <div class="card shadow-sm">
        <div class="card-header bg-surface-50 border-b border-surface-200 py-3.5 px-5 flex items-center justify-between">
            <h3 class="text-sm font-bold text-charcoal flex items-center gap-2">
                <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Berkas Lampiran Dokumen ({{ $document->attachments->count() }})
            </h3>
        </div>
        <div class="card-body p-5 space-y-3">
            @forelse($document->attachments as $attachment)
                @php
                    $ext = strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION));
                    $previewUrl = route('attachments.view', $attachment->id);
                    $downloadUrl = route('attachments.download', $attachment->id);
                    $fileSizeFormatted = method_exists($attachment, 'getFileSizeFormattedAttribute') 
                        ? $attachment->file_size_formatted 
                        : number_format($attachment->file_size / 1024, 1) . ' KB';
                @endphp
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border border-emerald-400 rounded-xl bg-emerald-50/20 hover:bg-emerald-50/40 hover:border-emerald-500 transition-all shadow-2xs">
                    <div class="flex items-center gap-3.5 overflow-hidden">
                        <x-file-type-icon :ext="$ext" size="lg" />
                        <div class="min-w-0 truncate">
                            <div class="flex items-center gap-2">
                                <h4 class="text-sm font-bold text-charcoal truncate" title="{{ $attachment->file_name }}">{{ $attachment->file_name }}</h4>
                                <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-800 bg-emerald-100 px-1.5 py-0.2 rounded border border-emerald-400/80 flex-shrink-0">
                                    <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    Terunggah
                                </span>
                            </div>
                            <p class="text-xs text-charcoal-muted mt-1">
                                {{ $fileSizeFormatted }} • Diunggah oleh {{ $attachment->uploader->name ?? ($document->creator?->name ?? '-') }} pada {{ $attachment->created_at->format('d F Y, H:i') }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0 self-end sm:self-auto">
                        @if($attachment->pdf_path)
                        <a href="{{ $previewUrl }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-400 hover:opacity-90 shadow-sm transition-all" title="Lihat Dokumen">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </a>
                        @endif
                        <a href="{{ $downloadUrl }}" class="btn-icon bg-emerald-600 text-white hover:bg-emerald-500 hover:opacity-90 shadow-sm transition-all" title="Unduh Dokumen">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        </a>
                    </div>
                </div>
            @empty
                <p class="text-xs text-charcoal-muted italic text-center py-4">Belum ada berkas terlampir.</p>
            @endforelse
        </div>
    </div>

    @include('partials.signed-document-panel', ['document' => $document])

    {{-- Multi-level Approval Actions (Submit, Review, Sign) --}}
    {{-- Submitter: Submit to KSPI --}}
    @if(in_array($document->status, ['draft','revised']) && ($document->created_by === $user->id || $user->hasRole('admin')))
    <div class="card border-l-4 border-l-amber-400 shadow-sm">
        <div class="card-body p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h3 class="font-semibold text-charcoal">Kirim untuk Direview</h3>
                <p class="text-sm text-charcoal-muted mt-1">Laporan kinerja ini belum diajukan. Kirim ke KSPI untuk direview dan disetujui.</p>
            </div>
            <form action="{{ route('approvals.submit', ['type' => 'document', 'id' => $document->id]) }}" method="POST" class="flex-shrink-0">
                @csrf
                <button type="submit" class="btn-primary text-sm flex items-center gap-2"
                    onclick="return confirm('Kirim laporan kinerja ini ke KSPI untuk direview?')">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    Kirim ke KSPI
                </button>
            </form>
        </div>
    </div>
    @endif

    {{-- KSPI: Review & Approve / Revise --}}
    @if($document->status === 'pending_kspi' && $user->hasRole('kspi') && $pendingKspi)
    <div class="card border-l-4 border-l-blue-400 shadow-sm">
        <div class="card-body p-5">
            <h3 class="font-semibold text-charcoal mb-1">Tindakan Review KSPI</h3>
            <p class="text-sm text-charcoal-muted mb-4">Laporan kinerja ini menunggu persetujuan Anda sebagai KSPI. Anda dapat menyetujui atau meminta revisi.</p>
            <form action="{{ route('approvals.action', $pendingKspi) }}" method="POST">
                @csrf
                <textarea name="comments" class="form-textarea w-full mb-3 text-sm" rows="2" placeholder="Catatan (opsional untuk persetujuan, wajib jika meminta revisi)"></textarea>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="action" value="approve" class="btn-primary text-sm flex items-center justify-center gap-2"
                        onclick="return confirm('Setujui laporan kinerja ini dan teruskan ke Direktur?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Setujui & Teruskan ke Direktur
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex items-center justify-center gap-2"
                        onclick="return confirm('Kembalikan laporan ini untuk direvisi?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Minta Revisi
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Direktur: Review & Approve Substance / Revise --}}
    @if($document->status === 'pending_direktur' && $user->hasRole('direktur') && $pendingDir)
    <div class="card border-l-4 border-l-emerald-500 shadow-sm">
        <div class="card-body p-5">
            <h3 class="font-semibold text-charcoal mb-1">Persetujuan Substansi Direktur</h3>
            <p class="text-sm text-charcoal-muted mb-4">Laporan kinerja telah direview oleh KSPI dan menunggu persetujuan substansi Direktur sebelum dicetak untuk tanda tangan basah.</p>
            <form action="{{ route('approvals.action', $pendingDir) }}" method="POST">
                @csrf
                <textarea name="comments" class="form-textarea w-full mb-3 text-sm" rows="2" placeholder="Catatan (opsional untuk setujui, wajib jika meminta revisi)"></textarea>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="action" value="approve" class="btn-primary text-sm flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 border-emerald-600"
                        onclick="return confirm('Setujui substansi laporan kinerja ini agar siap dicetak dan ditandatangani basah?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Setujui Substansi (Siap Cetak TTD Basah)
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex items-center justify-center gap-2"
                        onclick="return confirm('Kembalikan laporan ini untuk direvisi?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Minta Revisi
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

</div>
@endsection

