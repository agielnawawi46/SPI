@extends('layouts.app')
@section('title', $document->title)
@section('page_title', 'Detail Dokumen Advisory')

@section('breadcrumbs')
    <a href="{{ route('dashboard') }}" class="breadcrumb-link">Dashboard</a>
    <span class="breadcrumb-separator">/</span>
    <a href="{{ route('advisory.index', ['type' => $document->documentType?->slug]) }}" class="breadcrumb-link">Advisory</a>
    <span class="breadcrumb-separator">/</span>
    <span class="breadcrumb-current">{{ $document->title }}</span>
@endsection

@section('content')
<div class="space-y-6">

    @php
        $user = Auth::user();
        $canSubmitToKspi = $document->documentType?->slug !== 'lap-konsultasi'
            && in_array($document->status, ['draft','revised'])
            && ($document->created_by === $user->id || $user->hasRole('admin') || ($document->documentType?->slug === 'bak' && $user->hasRole(['asman', 'manager']) && $document->belongsToUserDivision($user)));
    @endphp

    {{-- Advisory Header Info --}}
    <x-detail-header
        :title="$document->title"
        :statusLabel="$document->status_label"
        :statusColor="$document->status_color"
        :backUrl="route('advisory.index', ['type' => $document->documentType?->slug])"
        :meta="[
            ['label' => 'Jenis', 'value' => $document->documentType?->name ?? '-'],
            ['label' => 'Dibuat oleh', 'value' => $document->creator->name ?? '-'],
            ['label' => 'Tanggal', 'value' => $document->created_at->format('d F Y')],
        ]"
    >
        <x-slot:actions>
            @if($document->documentType?->slug === 'bak')
                <a href="{{ route('advisory.pdf', $document) }}" target="_blank" class="btn-secondary bg-white text-red-700 border-red-200 hover:bg-red-50 text-sm shadow-2xs print:hidden">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Export PDF</span>
                </a>
            @endif
            @if($document->canBeEditedBy($user))
                <a href="{{ route('advisory.edit', $document) }}" class="btn-secondary bg-white text-sm shadow-2xs print:hidden">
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
                    <button type="submit" class="btn-primary text-sm shadow-sm cursor-pointer"
                        onclick="return confirm('Kirim dokumen ini ke KSPI untuk direview?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        <span>Kirim ke KSPI</span>
                    </button>
                </form>
            </x-slot:primary>
        @endif
    </x-detail-header>

    @php
        $pendingKspi = $document->approvals->where('approval_level', 1)->where('action', null)->first();
        $pendingDir  = $document->approvals->where('approval_level', 2)->where('action', null)->first();
        $hasTopSections = $document->approvals->isNotEmpty()
            || $document->supportingAttachments->isNotEmpty()
            || in_array($document->status, [
                \App\Models\Document::STATUS_PENDING_KSPI,
                \App\Models\Document::STATUS_PENDING_DIREKTUR,
                \App\Models\Document::STATUS_READY_FOR_SIGNATURE,
                \App\Models\Document::STATUS_PENDING_SIGNED_VERIFICATION,
                \App\Models\Document::STATUS_APPROVED,
            ]);
    @endphp

    @if($document->documentType?->slug === 'bak')
    {{-- CARD 2: Persetujuan, Lampiran, & Pratinjau Formulir BAK --}}
    <div class="card overflow-hidden {{ $document->status === \App\Models\Document::STATUS_APPROVED ? 'border-emerald-200' : '' }} print:border-0 print:shadow-none">
        @include('partials.signed-document-panel', ['document' => $document, 'pdfRoute' => route('advisory.pdf', $document), 'embedded' => true])

        {{-- Berkas Lampiran Pendukung Dokumen Advisory (Jika Ada) --}}
        @if($document->supportingAttachments->isNotEmpty())
        <div class="p-5 bg-white border-t border-surface-200 space-y-3 print:hidden">
            <h3 class="text-sm font-bold text-charcoal flex items-center gap-2">
                <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Berkas Lampiran Dokumen ({{ $document->supportingAttachments->count() }})
            </h3>
            @foreach($document->supportingAttachments as $attachment)
                @php
                    $ext = strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION));
                    $previewUrl = route('attachments.view', $attachment->id);
                    $downloadUrl = route('attachments.download', $attachment->id);
                    $fileSizeFormatted = method_exists($attachment, 'getFileSizeFormattedAttribute')
                        ? $attachment->file_size_formatted
                        : number_format($attachment->file_size / 1024, 1) . ' KB';
                @endphp
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border border-surface-200 rounded-xl bg-surface-50/40 hover:border-surface-300 transition-all">
                    <div class="flex items-center gap-3.5 overflow-hidden">
                        <x-file-type-icon :ext="$ext" size="lg" />
                        <div class="min-w-0 truncate">
                            <h4 class="text-sm font-bold text-charcoal truncate" title="{{ $attachment->file_name }}">{{ $attachment->file_name }}</h4>
                            <p class="text-xs text-charcoal-muted mt-1">
                                {{ $fileSizeFormatted }} &bull; Diunggah oleh {{ $attachment->uploader->name ?? ($document->creator?->name ?? '-') }} pada {{ $attachment->created_at->format('d F Y, H:i') }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0 self-end sm:self-auto">
                        @if($attachment->pdf_path || in_array($ext, ['pdf', 'png', 'jpg', 'jpeg']))
                        <a href="{{ $previewUrl }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-400 hover:opacity-90 shadow-sm transition-all" title="Lihat Dokumen">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </a>
                        @endif
                        <a href="{{ $downloadUrl }}" download class="btn-icon bg-emerald-600 text-white hover:bg-emerald-500 hover:opacity-90 shadow-sm transition-all" title="Unduh Dokumen">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
        @endif

        {{-- KSPI: Review & Approve (Ready for Wet Signature) or Request Revision --}}
        @if($document->status === 'pending_kspi' && $user->hasRole('kspi') && $pendingKspi)
        <div class="p-5 bg-blue-50/20 border-t border-surface-200 print:hidden">
            <h3 class="font-semibold text-charcoal mb-1">Tindakan Review Substansi KSPI</h3>
            <p class="text-sm text-charcoal-muted mb-4">Lengkapi review permohonan dan alasan (atau kembalikan untuk revisi). Setelah disetujui, dokumen siap dicetak untuk tanda tangan basah KSPI &amp; Pimpinan Klien.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <form action="{{ route('approvals.action', $pendingKspi) }}" method="POST" class="flex-1 space-y-3">
                    @csrf
                    <div class="space-y-3">
                        <div class="form-group">
                            <label class="text-sm font-semibold text-charcoal">Review Permohonan Konsultasi</label>
                            <textarea name="review_permohonan" class="form-textarea w-full text-sm" rows="2" placeholder="Tuliskan review permohonan konsultasi...">{{ old('review_permohonan', $document->review_permohonan) }}</textarea>
                        </div>
                        <div class="form-group">
                            <label class="text-sm font-semibold text-charcoal">Alasan</label>
                            <textarea name="alasan" class="form-textarea w-full text-sm" rows="2" placeholder="Tuliskan alasan penerimaan...">{{ old('alasan', $document->alasan) }}</textarea>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="text-xs font-semibold text-charcoal-muted">Catatan (opsional untuk setujui, wajib diisi jika mengembalikan untuk revisi)</label>
                        <textarea name="comments" class="form-textarea w-full text-sm" rows="2" placeholder="Tuliskan catatan persetujuan atau alasan revisi..."></textarea>
                        @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <button type="submit" name="action" value="approve" class="btn-primary text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Setujui substansi dokumen ini? Dokumen akan masuk tahap siap cetak untuk tanda tangan basah.')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Setujui Substansi (Siap Cetak TTD Basah)
                        </button>
                        <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Kembalikan dokumen ini kepada pemohon untuk direvisi?')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            Kembalikan (Revisi)
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- Direktur: Approve or Request Revision (untuk tipe non-BAK jika ada) --}}
        @if($document->status === 'pending_direktur' && $user->hasRole('direktur') && $pendingDir)
        <div class="p-5 bg-purple-50/20 border-t border-surface-200 print:hidden">
            <h3 class="font-semibold text-charcoal mb-1">Persetujuan Substansi Direktur</h3>
            <p class="text-sm text-charcoal-muted mb-4">Dokumen telah disetujui KSPI dan menunggu persetujuan substansi Direktur sebelum dicetak untuk tanda tangan basah.</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <form action="{{ route('approvals.action', $pendingDir) }}" method="POST" class="flex-1">
                    @csrf
                    <textarea name="comments" class="form-textarea w-full mb-2 text-sm" rows="2" placeholder="Catatan (opsional untuk approve, wajib untuk revisi)"></textarea>
                    @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-col sm:flex-row gap-2">
                        <button type="submit" name="action" value="approve" class="btn-primary text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Setujui substansi dokumen ini agar siap dicetak untuk tanda tangan basah?')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Setujui Substansi (Siap Cetak TTD Basah)
                        </button>
                        <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                            onclick="return confirm('Kembalikan dokumen ini untuk direvisi?')">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            Kembalikan (Revisi)
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        {{-- Pratinjau Formulir BAK Embedded Inside Card 2 --}}
        <div class="px-5 py-3.5 bg-surface-50/80 border-b border-surface-200 flex flex-wrap items-center justify-between gap-2 print:hidden {{ $hasTopSections ? 'border-t' : '' }}">
            <div>
                <h4 class="text-sm font-bold text-charcoal">Dokumen Resmi Berita Acara Konsultansi</h4>
                <p class="text-xs text-charcoal-muted">Lembar sampul dan formulir konsultansi resmi sistem (2 halaman).</p>
            </div>
            <span class="badge badge-draft">Pratinjau A4</span>
        </div>

        <div class="p-4 sm:p-6 bg-surface-100/75 overflow-x-auto print:p-0 print:bg-transparent">
            <!-- A4 Paper Container for Berita Acara Konsultasi -->
            <style>
                @media print {
                    @page { size: A4; margin: 0 15mm; }
                    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    .print-container { padding: 0 !important; margin: 0 !important; box-shadow: none !important; max-width: none !important; min-height: 0 !important; page-break-after: always; }
                    .print-container:last-child { page-break-after: auto; }
                    .page-number::after { counter-increment: page; content: counter(page); }
                }
            </style>

            <!-- HALAMAN 1 (COVER) -->
            <div class="bg-white shadow-xl mx-auto pt-7 pb-6 px-0 max-w-[210mm] min-h-[297mm] mb-6 text-black text-[11pt] leading-[1.3] print-container flex flex-col" style="font-family: Arial, sans-serif;">
        <table class="w-full text-left flex-grow" style="table-layout: fixed; height: 100%;">
            <thead>
                <tr>
                    <td class="pb-4 pl-[28px] pr-[38px]">
                        <div class="flex justify-between items-center">
                            <div class="w-1/2">
                                    <img src="{{ asset('pln.jpg') }}?v={{ filemtime(public_path('pln.jpg')) }}" alt="Logo Instansi" class="h-20 object-contain">
                            </div>
                            <div class="w-1/2 flex justify-end">
                                <div class="text-[8pt] leading-tight text-[#002060] font-normal font-sans text-left">
                                    <p>No. Formulir : {{ $document->nomor_formulir ?? 'FMR-003-06' }}</p>
                                    <p>Tanggal : {{ $document->tanggal_formulir ? \Carbon\Carbon::parse($document->tanggal_formulir)->translatedFormat('d F Y') : ($document->created_at ? $document->created_at->translatedFormat('d F Y') : '-') }}</p>
                                    <p>Halaman : 1</p>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            </thead>
            <tfoot>
                <tr>
                    <td class="pt-4 pl-[38px] pr-[22px]">
                        <div class="w-full mt-auto flex justify-center">
                            <img src="{{ asset('pln2.jpg') }}?v={{ filemtime(public_path('pln2.jpg')) }}" alt="Footer Image" class="w-full object-contain">
                        </div>
                    </td>
                </tr>
            </tfoot>
            <tbody>
                <tr>
                    <td class="align-top pt-10 px-[78px]" style="height: 100%;">
                        <div class="flex flex-col items-center text-center">
                            <h4 class="font-bold text-[21pt] uppercase text-[#006563]">{{ $document->judul_dokumen ?? 'BERITA ACARA KONSULTANSI' }}</h4>
                            <h4 class="font-bold text-[21pt] uppercase text-[#006563] mt-10">{{ $document->auditee ?? 'SATUAN PENGAWASAN INTERN' }}</h4>
                            <div class="mt-1 text-[14pt] text-[#006563]">
                                <p class="font-bold">NOMOR : {{ $document->title }}</p>
                                <p class="font-bold">TGL {{ $document->tgl_stg ? \Carbon\Carbon::parse($document->tgl_stg)->translatedFormat('d M Y') : '-' }}</p>
                            </div>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- HALAMAN 2 (FORMULIR) -->
    <div class="bg-white shadow-xl mx-auto pt-7 pb-6 px-0 max-w-[210mm] min-h-[297mm] mb-0 text-black text-[11pt] leading-[1.3] print-container flex flex-col" style="font-family: Arial, sans-serif;">
        <table class="w-full text-left flex-grow" style="table-layout: fixed; height: 100%;">
            <thead>
                <tr>
                    <td class="pb-4 pl-[28px] pr-[38px]">
                        <div class="flex justify-between items-center">
                            <div class="w-1/2">
                                    <img src="{{ asset('pln.jpg') }}?v={{ filemtime(public_path('pln.jpg')) }}" alt="Logo Instansi" class="h-20 object-contain">
                            </div>
                            <div class="w-1/2 flex justify-end">
                                <div class="text-[8pt] leading-tight text-[#002060] font-normal font-sans text-left">
                                    <p>No. Formulir : {{ $document->nomor_formulir ?? 'FMR-003-06' }}</p>
                                    <p>Tanggal : {{ $document->tanggal_formulir ? \Carbon\Carbon::parse($document->tanggal_formulir)->translatedFormat('d F Y') : ($document->created_at ? $document->created_at->translatedFormat('d F Y') : '-') }}</p>
                                    <p>Halaman : 2</p>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            </thead>
            <tfoot>
                <tr>
                    <td class="pt-4 pl-[38px] pr-[22px]">
                        <div class="w-full mt-auto flex justify-center">
                            <img src="{{ asset('pln2.jpg') }}?v={{ filemtime(public_path('pln2.jpg')) }}" alt="Footer Image" class="w-full object-contain">
                        </div>
                    </td>
                </tr>
            </tfoot>
            <tbody>
                <tr>
                    <td class="pt-4 align-top px-[78px]" style="height: 100%;">
                        <div class="text-center mb-6">

                        <div class="text-center mb-6">
                            <h4 class="font-bold text-[12pt] uppercase underline">FORMULIR LAYANAN KONSULTASI</h4>
                            <p class="font-bold text-[11pt]">Nomor: {{ $document->title }}</p>
                        </div>

                                                <table class="w-full text-left border-collapse border border-black mb-1" style="table-layout: fixed;">
                            <tbody>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top" style="width: 38%;">Nama / Jabatan</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center" style="width: 3%;">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top" style="width: 59%;">{{ $document->nama_jabatan ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top">Nomor Induk Pegawai (NIP)</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top">{{ $document->nip ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top">Bidang Tugas (Bidang/Satuan/Tim Kerja)</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top">{{ $document->bidang_tugas ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top h-20">Deskripsi Permasalahan</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top text-justify">{{ $document->deskripsi_permasalahan ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top h-20">Tujuan Konsultasi</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top text-justify">{{ $document->tujuan_konsultasi ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top">Waktu penyelesaian yang dibutuhkan</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top">{{ $document->waktu_penyelesaian ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top h-20">Pengungkapan Potensi Pengurangan Independensi dan Objektifitas Auditor</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top text-justify">{{ $document->pengungkapan ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top h-20">Review Permohonan Konsultasi *)</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top text-justify">{{ $document->review_permohonan ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-1.5 px-2 align-top h-32">Kesimpulan *)</td>
                                    <td class="border border-black py-1.5 px-1 align-top text-center">:</td>
                                    <td class="border border-black py-1.5 px-2 align-top">
                                        <div class="mb-4">
                                            <span class="font-bold">Terima (dilanjutkan)</span>
                                        </div>
                                        <div>
                                            <p class="mb-1">Alasan :</p>
                                            <p class="text-justify">{{ $document->alasan ?? '-' }}</p>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="border border-black py-3 px-2" colspan="3"></td>
                                </tr>
                            </tbody>
                        </table>
                        
                        <p class="text-[10pt] italic mb-4 text-left">*) diisi oleh KSPI</p>

                        <table class="w-full text-center border-collapse border border-black" style="table-layout: fixed;">
                            <tbody>
                                <tr>
                                    <td class="border border-black align-top pt-2 pb-2 w-1/2">
                                        <p>&nbsp;</p>
                                        <p class="mb-8">Kepala Satuan Pengawasan Intern</p>
                                        <div class="my-2 flex justify-center h-20"></div>
                                        <p class="font-bold uppercase">{{ $document->nama_kspi ?? '' }}</p>
                                    </td>
                                    <td class="border border-black align-top pt-2 pb-2 w-1/2">
                                        <p>Batam, {{ $document->created_at->format('d F Y') }}</p>
                                        <p class="mb-8">Pimpinan Klien</p>
                                        <div class="my-2 flex justify-center h-20"></div>
                                        <p class="font-bold uppercase">{{ $document->nama_pimpinan_klien ?? (explode('/', $document->nama_jabatan)[0] ?? '______________________') }}</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
        </div>
    </div>
    @endif

    {{-- Dokumen Utama & Pengesahan for Laporan Konsultasi --}}
    @if($document->documentType?->slug === 'lap-konsultasi')
    <div class="card">
        <div class="card-header bg-surface-50 border-b border-surface-200 flex justify-between items-center">
            <h3 class="card-title text-charcoal flex items-center gap-2">
                <svg class="w-5 h-5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Dokumen Laporan Konsultasi
            </h3>
        </div>
        <div class="card-body p-6">
            <h4 class="font-semibold text-charcoal mb-3 text-sm">File Dokumen yang Diunggah:</h4>
            @if($document->attachments->count() > 0)
                @foreach($document->attachments as $attachment)
                @php
                    $ext = strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION));
                @endphp
                <div class="p-4 border border-emerald-400 rounded-xl bg-emerald-50/20 hover:bg-emerald-50/40 hover:border-emerald-500 transition-all shadow-2xs mb-4 last:mb-0">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3.5 min-w-0 overflow-hidden">
                            <x-file-type-icon :ext="$ext" size="lg" />
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <p class="text-sm font-semibold text-charcoal truncate" title="{{ $attachment->file_name }}">{{ $attachment->file_name }}</p>
                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-800 bg-emerald-100 px-1.5 py-0.2 rounded border border-emerald-400/80 flex-shrink-0">
                                        <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Terunggah
                                    </span>
                                </div>
                                <p class="text-xs text-charcoal-muted mt-0.5">{{ $attachment->file_size_formatted }} &bull; Diunggah oleh {{ $attachment->uploader->name ?? '-' }} pada {{ $attachment->created_at->format('d/m/Y H:i') }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            <a href="{{ route('attachments.view', $attachment->id) }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-400 hover:opacity-90 shadow-sm transition-all" title="Lihat Dokumen">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <a href="{{ route('attachments.download', $attachment->id) }}" class="btn-icon bg-emerald-600 text-white hover:bg-emerald-500 hover:opacity-90 shadow-sm transition-all" title="Unduh Dokumen">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            </a>
                        </div>
                    </div>
                </div>
                @endforeach
            @else
                <p class="text-sm text-charcoal-muted">Belum ada file yang diunggah.</p>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection

