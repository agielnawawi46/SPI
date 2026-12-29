@extends('layouts.app')
@section('title', 'Detail Monitoring Tindak Lanjut')
@section('page_title', 'Detail Dokumen')

@section('breadcrumbs')
    <a href="{{ route('dashboard') }}" class="breadcrumb-link">Dashboard</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('other-activities.tl.index') }}" class="breadcrumb-link">Monitoring Tindak Lanjut</a>
    <span class="breadcrumb-separator">/</span>
    <span class="breadcrumb-current">{{ $document->title }}</span>
@endsection

@section('content')
<div class="space-y-6 max-w-7xl mx-auto">
    {{-- Header Info --}}
    <div class="card">
        <div class="card-header flex flex-col md:flex-row md:items-start justify-between gap-4">
            <div>
                <h2 class="card-title text-xl font-bold text-charcoal">{{ $document->title }}</h2>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-charcoal-muted mt-2">
                    <span>Dibuat oleh <strong class="text-charcoal">{{ $document->creator->name ?? '-' }}</strong> pada {{ $document->created_at->format('d F Y') }}</span>
                </div>
            </div>
            
            <div class="flex flex-col sm:flex-row items-center gap-3 flex-shrink-0">
                <span class="badge {{ $document->status_color }}">{{ $document->status_label }}</span>
                
                <div class="flex items-center gap-2">
                    @if(in_array($document->status, ['ready_for_signature', 'pending_signed_verification', 'approved']))
                        <a href="{{ route('other-activities.tl.pdf', $document) }}" class="btn-primary text-sm bg-red-600 hover:bg-red-700 border-red-600 hover:border-red-700 text-white flex items-center shadow-sm" target="_blank">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Export PDF
                        </a>
                    @endif
                    @if($document->canBeEditedBy(Auth::user()))
                        <a href="{{ route('other-activities.tl.edit', $document) }}" class="btn-secondary text-sm flex items-center shadow-sm">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            Edit
                        </a>
                    @endif
                    <a href="{{ route('other-activities.tl.index') }}" class="btn-secondary text-sm flex items-center shadow-sm">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>

    @include('partials.signed-document-panel', ['document' => $document, 'pdfRoute' => route('other-activities.tl.pdf', $document)])

    {{-- Approval Action Panel --}}
    @php
        $user = Auth::user();
        $pendingKspi = $document->approvals->where('approval_level', 1)->where('action', null)->first();
    @endphp

    {{-- Auditor: Submit to Auditee --}}
    @if(in_array($document->status, ['draft','revised']) && ($document->created_by === $user->id || $user->hasRole('admin')))
    <div class="card border-l-4 border-l-amber-400">
        <div class="card-body p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h3 class="font-semibold text-charcoal">Terbitkan &amp; Teruskan Penugasan ke Auditee</h3>
                <p class="text-sm text-charcoal-muted mt-1">Terbitkan dokumen monitoring dan kirimkan tugas tindak lanjut langsung ke masing-masing divisi PIC/Auditee.</p>
            </div>
            <form action="{{ route('approvals.submit', ['type' => 'document', 'id' => $document->id]) }}" method="POST" class="flex-shrink-0">
                @csrf
                <button type="submit" class="btn-primary text-sm flex items-center gap-2 shadow-sm cursor-pointer"
                    onclick="return confirm('Apakah Anda yakin menerbitkan dokumen ini dan meneruskan penugasan ke seluruh PIC/Auditee?')">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Terbitkan &amp; Teruskan ke Auditee
                </button>
            </form>
        </div>
    </div>
    @endif

    {{-- KSPI Approval (1x approve after ALL followUp items are verified Closed/TDD by Auditor) --}}
    @if($document->status === 'pending_kspi' && ($user->hasRole('kspi') || $user->hasRole('admin')) && $pendingKspi)
    @php
        $totalFollowUps = $document->followUps->count();
        $verifiedFollowUps = $document->followUps->filter(fn($fu) => $fu->isVerifiedBySpi())->count();
        $allVerified = $totalFollowUps > 0 && $verifiedFollowUps >= $totalFollowUps;
    @endphp
    <div class="card border-l-4 {{ $allVerified ? 'border-l-blue-400 bg-blue-50/20' : 'border-l-amber-400 bg-amber-50/20' }}">
        <div class="card-body p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                <div>
                    <h3 class="font-semibold text-charcoal">Tindakan Review &amp; Persetujuan KSPI</h3>
                    <p class="text-sm text-charcoal-muted mt-0.5">
                        @if($allVerified)
                            Seluruh temuan ({{ $verifiedFollowUps }}/{{ $totalFollowUps }}) telah diverifikasi oleh Auditor SPI. Silakan setujui dokumen agar siap dicetak dan ditandatangani basah.
                        @else
                            Menunggu verifikasi Auditor SPI atas bukti dari seluruh divisi PIC. Saat ini baru <strong class="text-amber-700 font-bold">{{ $verifiedFollowUps }} dari {{ $totalFollowUps }} temuan</strong> yang telah berstatus Closed/TDD.
                        @endif
                    </p>
                </div>
                <span class="badge {{ $allVerified ? 'badge-approved' : 'badge-pending' }} self-start sm:self-auto">
                    {{ $allVerified ? 'Siap Disetujui KSPI' : 'Menunggu Verifikasi Auditor' }}
                </span>
            </div>

            @if($allVerified && $user->hasRole('kspi'))
            <div class="mt-3 pt-3 border-t border-surface-200">
                <form action="{{ route('approvals.action', $pendingKspi) }}" method="POST" class="flex-1 space-y-3">
                    @csrf
                    <textarea name="comments" class="form-textarea w-full text-sm" rows="2" placeholder="Catatan (opsional untuk setujui, wajib diisi jika meminta revisi)"></textarea>
                    @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-col sm:flex-row gap-2">
                        <button type="submit" name="action" value="approve" class="btn-primary text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Setujui dokumen Monitoring TL ini? Dokumen akan masuk tahap siap cetak untuk tanda tangan basah Auditor & KSPI.')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Setujui Dokumen (Siap Cetak TTD Basah)
                        </button>
                        <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Kembalikan dokumen ini kepada Auditor untuk direvisi?')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            Kembalikan (Revisi)
                        </button>
                    </div>
                </form>
            </div>
            @elseif(!$allVerified)
            <div class="mt-2 p-3 bg-amber-50 rounded-lg border border-amber-200 text-xs text-amber-800 flex items-center gap-2">
                <svg class="w-4 h-4 flex-shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Persetujuan 1x oleh KSPI akan terbuka otomatis setelah seluruh temuan ({{ $totalFollowUps }} temuan) diverifikasi Closed/TDD oleh Auditor SPI.
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Daftar Tindak Lanjut --}}
    @if($document->followUps()->count() > 0)
    @php
        $totalPic = $document->followUps->count();
        $uploadedPic = $document->followUps->filter(fn($fu) => ($fu->evidences_count ?? $fu->evidences->count()) > 0)->count();
        $closedPic = $document->followUps->filter(fn($fu) => $fu->isVerifiedBySpi())->count();
        $allClosed = $totalPic > 0 && $closedPic >= $totalPic;
        $allUploaded = $totalPic > 0 && $uploadedPic >= $totalPic;
    @endphp

    {{-- Progress Banner PIC --}}
    <div class="card border-l-4 {{ $allClosed ? 'border-l-emerald-500 bg-emerald-50/40' : ($allUploaded ? 'border-l-blue-500 bg-blue-50/30' : 'border-l-amber-400 bg-amber-50/30') }} mb-4 shadow-sm">
        <div class="card-body p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
            <div>
                <h3 class="font-semibold {{ $allClosed ? 'text-emerald-800' : ($allUploaded ? 'text-blue-800' : 'text-charcoal') }} flex items-center gap-2">
                    @if($allClosed)
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Semua Temuan Telah Diverifikasi Auditor (Closed)
                    @elseif($allUploaded)
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Semua PIC Telah Mengunggah Bukti
                    @else
                        <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Progres Penyelesaian &amp; Verifikasi Tindak Lanjut
                    @endif
                </h3>
                <p class="text-sm {{ $allClosed ? 'text-emerald-700' : 'text-charcoal-muted' }} mt-0.5">
                    @if($allClosed)
                        Seluruh {{ $totalPic }} temuan telah diverifikasi selesai oleh Auditor SPI.
                    @else
                        <strong class="text-charcoal">{{ $closedPic }} dari {{ $totalPic }} temuan</strong> telah diverifikasi Closed oleh Auditor SPI ({{ $uploadedPic }}/{{ $totalPic }} PIC telah mengunggah bukti).
                    @endif
                </p>
            </div>
            {{-- Progress Bar --}}
            <div class="w-full sm:w-52 flex-shrink-0">
                <div class="flex justify-between text-xs font-medium mb-1">
                    <span class="{{ $allClosed ? 'text-emerald-700' : 'text-charcoal-muted' }}">{{ $closedPic }}/{{ $totalPic }} Closed</span>
                    <span class="{{ $allClosed ? 'text-emerald-600' : 'text-primary-600' }} font-bold">{{ $totalPic > 0 ? round(($closedPic/$totalPic)*100) : 0 }}%</span>
                </div>
                <div class="w-full bg-surface-200 rounded-full h-2.5 overflow-hidden">
                    <div class="h-2.5 rounded-full transition-all duration-500 {{ $allClosed ? 'bg-emerald-500' : ($closedPic > 0 ? 'bg-blue-500' : 'bg-amber-400') }}"
                         style="width: {{ $totalPic > 0 ? round(($closedPic/$totalPic)*100) : 0 }}%"></div>
                </div>
            </div>
        </div>
    </div>
    <div class="card mb-6 border-l-4 border-l-primary-500">
        <div class="card-header bg-primary-50">
            <h3 class="card-title text-primary-800">Daftar Penugasan Tindak Lanjut</h3>
            <p class="text-xs text-primary-600 mt-1">Daftar tugas unggah bukti yang diteruskan ke masing-masing PIC/Departemen Auditee.</p>
        </div>
        <div class="card-body p-0">
            <div class="hidden md:block overflow-x-auto">
                <table class="data-table w-full">
                    <thead>
                        <tr>
                            <th class="w-16 text-center">No</th>
                            <th>Temuan (LHA)</th>
                            <th>PIC / Email</th>
                            <th>Jatuh Tempo</th>
                            <th>Status Persetujuan Bukti</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($document->followUps as $index => $followUp)
                            @php
                                $user = Auth::user();
                                $canView = true;
                                if ($user->hasRole(['manager', 'asman', 'staff'])) {
                                    $canView = $followUp->canBeAccessedByAuditee($user);
                                }
                            @endphp
                            @if($canView)
                            <tr>
                                <td class="text-center text-charcoal-muted">{{ $index + 1 }}</td>
                                <td class="max-w-xs truncate" title="{{ $followUp->finding }}">{{ Str::limit($followUp->finding, 50) }}</td>
                                <td>
                                    <div class="font-medium text-charcoal">{{ $followUp->pic_name ?? '-' }}</div>
                                    <div class="text-xs text-charcoal-muted">{{ $followUp->pic_email ?? '-' }}</div>
                                </td>
                                <td class="{{ $followUp->status === 'overdue' ? 'text-red-600 font-medium' : 'text-charcoal-muted' }}">
                                    {{ \Carbon\Carbon::parse($followUp->due_date)->format('d M Y') }}
                                </td>
                                <td>
                                    <span class="badge {{ $followUp->approval_status_color }}">
                                        {{ $followUp->approval_status_label }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('auditee.show', $followUp) }}" class="btn-secondary btn-sm">
                                        {{ $user->hasRole(['auditor', 'kspi', 'admin']) ? 'Lihat & Konfirmasi' : 'Detail & Unggah' }}
                                    </a>
                                </td>
                            </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile Card View --}}
            <div class="md:hidden space-y-4 p-4">
                @foreach($document->followUps as $index => $followUp)
                    @php
                        $user = Auth::user();
                        $canView = true;
                        if ($user->hasRole(['manager', 'asman', 'staff'])) {
                            $canView = $followUp->canBeAccessedByAuditee($user);
                        }
                    @endphp
                    @if($canView)
                    <div class="bg-white rounded-xl shadow-sm border border-surface-200 overflow-hidden">
                        <div class="p-4">
                            <div class="flex justify-between items-start gap-4 mb-3">
                                <h3 class="font-semibold text-charcoal text-base leading-snug break-words line-clamp-2">
                                    {{ $followUp->finding }}
                                </h3>
                                <span class="flex-shrink-0">
                                    <span class="badge {{ $followUp->approval_status_color }}">
                                        {{ $followUp->approval_status_label }}
                                    </span>
                                </span>
                            </div>
                            
                            <div class="flex flex-col gap-2">
                                <div class="flex justify-between items-center text-sm border-b border-surface-100 pb-2">
                                    <span class="text-charcoal-muted">PIC</span>
                                    <span class="font-medium text-charcoal text-right">{{ $followUp->pic_name ?? '-' }}</span>
                                </div>
                                <div class="flex justify-between items-center text-sm">
                                    <span class="text-charcoal-muted">Jatuh Tempo</span>
                                    <span class="font-medium {{ $followUp->status === 'overdue' ? 'text-red-600 font-medium' : 'text-charcoal' }}">{{ \Carbon\Carbon::parse($followUp->due_date)->format('d M Y') }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="bg-surface-50 px-4 py-3 flex items-center justify-end border-t border-surface-200">
                            <a href="{{ route('auditee.show', $followUp) }}" class="btn-secondary btn-sm">
                                {{ $user->hasRole(['auditor', 'kspi', 'admin']) ? 'Lihat & Konfirmasi' : 'Detail & Unggah' }}
                            </a>
                        </div>
                    </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- A4 Paper Container Landscape -->
    <div class="bg-white shadow-xl mx-auto p-10 max-w-[297mm] min-h-[210mm] mb-8 text-black text-[10pt] flex flex-col leading-[1.15] overflow-x-auto" style="font-family: Arial, sans-serif;">
        
        <table class="w-full mb-6 border-none" style="table-layout: fixed;">
            <tr>
                <td class="w-1/2 align-top border-none">
                        <img src="{{ asset('pln.jpg') }}" alt="Logo" class="max-h-16 object-contain">
                </td>
                <td class="w-1/2 align-top text-right text-[8pt] border-none text-[#002060]">
                    <table class="w-auto float-right text-left">
                        <tr>
                            <td class="py-0.5">No. Formulir</td><td class="px-2 py-0.5">:</td><td class="py-0.5">{{ $document->nomor_formulir ?? '-' }}</td>
                        </tr>
                        <tr>
                            <td class="py-0.5">Tanggal</td><td class="px-2 py-0.5">:</td><td class="py-0.5">{{ $document->tanggal_formulir ? \Carbon\Carbon::parse($document->tanggal_formulir)->translatedFormat('d F Y') : '-' }}</td>
                        </tr>
                        <tr>
                            <td class="py-0.5">Halaman</td><td class="px-2 py-0.5">:</td><td class="py-0.5">1</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="text-center mb-6">
            <div class="font-bold whitespace-pre-line uppercase text-[10pt] leading-snug">{{ $document->header_text ?? "PT PELAYANAN ENERGI BATAM" }}</div>
            <div class="font-bold whitespace-pre-line uppercase text-[10pt] leading-snug">{{ $document->judul_dokumen ?? "MONITORING DAN EVALUASI TINDAK LANJUT" }}</div>
            @if($document->periode_audit)
                <div class="font-bold whitespace-pre-line uppercase text-[10pt] leading-snug">BERLAKU SAMPAI DENGAN: {{ \Carbon\Carbon::parse($document->periode_audit)->translatedFormat('d F Y') }}</div>
            @endif
            <div class="font-bold text-[10pt] mt-1">Nomor : {{ preg_replace('/^Nomor\s*:\s*/i', '', $document->title) }}</div>
        </div>

        @if($document->deskripsi_pembuka)
            <div class="font-bold text-[9pt] mb-2 text-left">{{ $document->deskripsi_pembuka }}</div>
        @endif

        @php
            $items = json_decode($document->content, true) ?? [];
            // Lookup data follow_ups untuk status dinamis per PIC
            $followUpsByEmail = $document->followUps
                ->groupBy('pic_email')
                ->map(fn($fus) => $fus->first());
        @endphp

        @if(count($items) > 0)
            <div class="w-full mb-4">
                <table class="w-full border-collapse border border-black text-[8pt]" style="table-layout: fixed; word-wrap: break-word;">
                    <thead>
                        <tr>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[3%]" style="background-color: #d9d9d9;">No</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[11%]" style="background-color: #d9d9d9;">LHA</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[11%]" style="background-color: #d9d9d9;">Sebab</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[11%]" style="background-color: #d9d9d9;">Akibat</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[11%]" style="background-color: #d9d9d9;">Rekomendasi</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[12%]" style="background-color: #d9d9d9;">PIC TL & Email</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[10%]" style="background-color: #d9d9d9;">Evidence TL</th>
                            <th colspan="3" class="border border-black p-1 text-center align-middle font-bold w-[17%]" style="background-color: #d9d9d9;">Status</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[9%]" style="background-color: #d9d9d9;">Evaluasi TL</th>
                            <th rowspan="2" class="border border-black p-1 text-center align-middle font-bold w-[9%]" style="background-color: #d9d9d9;">Tanggal Jatuh Tempo</th>
                        </tr>
                        <tr>
                            <th class="border border-black p-1 text-center align-middle font-bold w-[5%]" style="background-color: #d9d9d9;">Closed</th>
                            <th class="border border-black p-1 text-center align-middle font-bold w-[7%]" style="background-color: #d9d9d9;">On<br>Progress</th>
                            <th class="border border-black p-1 text-center align-middle font-bold w-[5%]" style="background-color: #d9d9d9;">TDD</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $countClosed = 0;
                            $countOnProgress = 0;
                            $countTdd = 0;
                        @endphp
                        @foreach($items as $groupIndex => $group)
                            @foreach($group['rows'] as $rowIndex => $item)
                                @php
                                    // Status dinamis dari follow_ups
                                    $picEmail = trim($item['pic_email'] ?? '');
                                    $relatedFollowUp = $picEmail ? ($followUpsByEmail[$picEmail] ?? null) : null;

                                    $isClosed = $relatedFollowUp && ($relatedFollowUp->approval_status === 'approved' || $relatedFollowUp->status === 'closed');
                                    $isTdd = $relatedFollowUp && $relatedFollowUp->status === 'tdd';
                                    $isOnProgress = $relatedFollowUp && !$isClosed && !$isTdd && (
                                        in_array($relatedFollowUp->approval_status, ['pending_asman','pending_manager','pending_auditor','pending_kspi','rejected']) ||
                                        (($relatedFollowUp->evidences_count ?? $relatedFollowUp->evidences->count()) > 0)
                                    );

                                    // Fallback ke nilai JSON lama jika follow_up belum ada
                                    if (!$relatedFollowUp) {
                                        $isClosed     = !empty(trim($item['status_closed'] ?? ''));
                                        $isOnProgress = !empty(trim($item['status_on_progress'] ?? ''));
                                        $isTdd        = !empty(trim($item['status_tdd'] ?? ''));
                                    }

                                    if ($isClosed)     $countClosed++;
                                    if ($isOnProgress) $countOnProgress++;
                                    if ($isTdd)        $countTdd++;
                                @endphp
                                <tr class="align-top bg-white">
                                    <td class="border border-black p-1 text-center">{{ $rowIndex === 0 ? ($groupIndex + 1) . '.' : '' }}</td>
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['lha'] ?? '' }}</td>
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['sebab'] ?? '' }}</td>
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['akibat'] ?? '' }}</td>
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['rekomendasi'] ?? '' }}</td>
                                    <td class="border border-black p-1 text-center break-words leading-tight">
                                        <div class="font-bold">{{ $item['pic_tl'] ?? '' }}</div>
                                        <div>{{ $item['pic_email'] ?? '' }}</div>
                                    </td>
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['evidence_tl'] ?? '' }}</td>
                                    
                                    <td class="border border-black p-1 text-center font-bold">{{ $isClosed ? '✓' : '' }}</td>
                                    <td class="border border-black p-1 text-center font-bold">{{ $isOnProgress ? '✓' : '' }}</td>
                                    <td class="border border-black p-1 text-center font-bold">{{ $isTdd ? '✓' : '' }}</td>
                                    
                                    <td class="border border-black p-1 text-center break-words whitespace-pre-wrap">{{ $item['evaluasi_tl'] ?? '' }}</td>
                                    <td class="border border-black p-1 text-center break-words">{{ !empty($item['jatuh_tempo']) ? \Carbon\Carbon::parse($item['jatuh_tempo'])->format('d M Y') : '' }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                @for ($i = 0; $i < 12; $i++)
                                    <td class="border border-black" style="background-color: #ffc000; height: 16px;"></td>
                                @endfor
                            </tr>
                        @endforeach
                        <tr>
                            <td class="border border-black" style="background-color: #b4c6e7;"></td>
                            <td class="border border-black p-2 font-bold text-left pl-3" style="background-color: #b4c6e7;">JUMLAH</td>
                            @for ($i = 0; $i < 5; $i++)
                                <td class="border border-black" style="background-color: #b4c6e7;"></td>
                            @endfor
                            <td class="border border-black p-2 font-bold text-center" style="background-color: #b4c6e7;">{{ $countClosed ?: '' }}</td>
                            <td class="border border-black p-2 font-bold text-center" style="background-color: #b4c6e7;">{{ $countOnProgress ?: '' }}</td>
                            <td class="border border-black p-2 font-bold text-center" style="background-color: #b4c6e7;">{{ $countTdd ?: '' }}</td>
                            <td class="border border-black" style="background-color: #b4c6e7;"></td>
                            <td class="border border-black" style="background-color: #b4c6e7;"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-center text-gray-500 flex-grow py-10">Belum ada temuan.</p>
        @endif

        {{-- Signature Spaces (TTD Basah) --}}
        <div class="mt-4 flex justify-between w-full">
            <div class="w-1/3 text-center">
                <p class="font-bold mb-2 text-xs uppercase">{{ $document->bidang_tugas ?? ($document->creator->department->name ?? 'AUDITOR') }}</p>
                <div class="w-24 h-24 mx-auto"></div>
                <p class="mt-2 text-xs font-bold underline uppercase">{{ $document->disusun_oleh ?? ($document->creator->name ?? '-') }}</p>
            </div>
            
            <div class="w-1/3 text-center">
                <p class="font-bold mb-2 text-xs uppercase">{{ $document->nama_jabatan ?? 'KEPALA SPI' }}</p>
                <div class="w-24 h-24 mx-auto"></div>
                <p class="mt-2 text-xs font-bold underline uppercase">{{ $document->nama_kspi ?? (\App\Models\User::role('kspi')->first()?->name ?? 'KSPI') }}</p>
            </div>
        </div>
        
    </div>
</div>
@endsection
