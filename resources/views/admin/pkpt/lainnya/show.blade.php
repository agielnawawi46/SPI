@extends('layouts.app')

@section('title', 'Detail Objek Audit (Lainnya)')
@section('page_title', 'Detail Objek Audit (Lainnya)')

@section('breadcrumbs')
    <a href="{{ route('dashboard') }}" class="breadcrumb-link">Dashboard</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('pkpt.index') }}" class="breadcrumb-link">PKPT</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('pkpt.lainnya.index') }}" class="breadcrumb-link">Lainnya</a>
    <span class="breadcrumb-separator">/</span>
    <span class="breadcrumb-current">{{ $lainnya->audit_object }}</span>
@endsection

@section('content')
<div class="space-y-6">
    
    {{-- PKPT Lainnya Header Info --}}
    @php
        $auditeeText = '-';
        if ($lainnya->auditeeDepartment) {
            $auditeeText = $lainnya->auditeeDepartment->code . ' - ' . $lainnya->auditeeDepartment->name;
        } elseif ($lainnya->custom_auditee_name) {
            $auditeeText = $lainnya->custom_auditee_name . ' (Lainnya)';
        }

        $jadwalText = ($lainnya->planned_start && $lainnya->planned_end)
            ? $lainnya->planned_start->format('d M Y') . ' s/d ' . $lainnya->planned_end->format('d M Y')
            : 'Belum dijadwalkan';
    @endphp
    <x-detail-header
        :title="$lainnya->audit_object"
        :backUrl="route('pkpt.lainnya.index')"
        :meta="[
            ['label' => 'Terkait PKPT', 'value' => ($lainnya->pkpt->title ?? '-') . ' (' . ($lainnya->pkpt->period_year ?? '-') . ')'],
            ['label' => 'Auditee', 'value' => $auditeeText],
            ['label' => 'Jadwal', 'value' => $jadwalText],
        ]"
    >
        <x-slot:actions>
            @can('pkpt.edit')
                <a href="{{ route('pkpt.lainnya.edit', $lainnya) }}" class="btn-secondary bg-white text-sm shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>Edit</span>
                </a>
            @endcan
        </x-slot:actions>
    </x-detail-header>

    @if($lainnya->attachment_path && \App\Support\DocumentStorage::exists($lainnya->attachment_path))
    @php
        $fileName = basename($lainnya->attachment_path);
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    @endphp
    <div class="card shadow-sm">
        <div class="card-header bg-surface-50 border-b border-surface-200 py-3.5 px-5 flex items-center justify-between">
            <h3 class="text-sm font-bold text-charcoal flex items-center gap-2">
                <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Berkas Lampiran Dokumen
            </h3>
            <span class="badge badge-approved">Terunggah</span>
        </div>
        <div class="card-body p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border border-emerald-400 rounded-xl bg-emerald-50/20 hover:bg-emerald-50/40 hover:border-emerald-500 transition-all shadow-2xs">
                <div class="flex items-center gap-3.5 overflow-hidden">
                    <x-file-type-icon :ext="$ext" size="lg" />
                    <div class="min-w-0 truncate">
                        <div class="flex items-center gap-2">
                            <h4 class="text-sm font-bold text-charcoal truncate" title="{{ $fileName }}">{{ $fileName }}</h4>
                            <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-800 bg-emerald-100 px-1.5 py-0.2 rounded border border-emerald-400/80 flex-shrink-0">
                                <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                Terunggah
                            </span>
                        </div>
                        <p class="text-xs text-charcoal-muted mt-1">
                            Dokumen lampiran terkait auditee dan jadwal objek audit ini
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 flex-shrink-0 self-end sm:self-auto">
                    <a href="{{ route('pkpt.lainnya.view-file', $lainnya) }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-600 shadow-sm transition-all" title="Lihat Dokumen">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    </a>
                    <a href="{{ route('pkpt.lainnya.download', $lainnya) }}" class="btn-icon bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm transition-all" title="Unduh Dokumen">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
