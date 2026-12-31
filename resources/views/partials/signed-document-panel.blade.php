@php
    $user = $user ?? Auth::user();
    $signedDocs = $document->signedDocuments;
    $isFinalApproved = $document->status === \App\Models\Document::STATUS_APPROVED;
    $isEmbedded = !empty($embedded);
@endphp

{{-- Unified Approval History & Official Archive Section / Card --}}
@if($document->approvals->isNotEmpty() || $isFinalApproved)
@if(!$isEmbedded)
<div class="card overflow-hidden {{ $isFinalApproved ? 'border-emerald-200' : 'border-surface-200' }} shadow-2xs mb-4">
@else
<div class="print:hidden">
@endif
    <div class="px-5 py-3 border-b flex flex-wrap items-center justify-between gap-2 {{ $isFinalApproved ? 'bg-emerald-50/60 border-emerald-200/80' : 'bg-surface-50/60 border-surface-200/80' }}">
        <h3 class="text-sm font-semibold text-charcoal flex items-center gap-2">
            <svg class="w-4 h-4 {{ $isFinalApproved ? 'text-emerald-600' : 'text-primary-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>Riwayat Persetujuan</span>
        </h3>

        @if($isFinalApproved)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wide bg-emerald-100 text-emerald-800 border border-emerald-300">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                {{ $signedDocs->isNotEmpty() ? 'TTD Basah Terkonfirmasi' : 'Arsip Resmi (Closed)' }}
            </span>
        @endif
    </div>

    @if($document->approvals->isNotEmpty())
        <div class="card-body py-4 px-5 overflow-x-auto bg-white">
            <div class="flex items-start w-full min-w-[320px]">
                @foreach($document->approvals->sortBy('created_at') as $approval)
                @php
                    $roleDisplay = match($approval->approval_role) {
                        'kspi'           => 'KSPI',
                        'direktur'       => 'Direktur',
                        'auditor'        => 'Auditor',
                        'verifikasi_ttd' => 'Konfirmasi TTD Basah',
                        default          => ucwords(str_replace('_', ' ', $approval->approval_role)),
                    };
                    $statusText = $approval->action === 'approve' ? 'Disetujui' : ($approval->action === 'reject' ? 'Revisi' : 'Menunggu');
                    $statusPillClass = $approval->action === 'approve'
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                        : ($approval->action === 'reject'
                            ? 'bg-red-50 text-red-700 border-red-200'
                            : 'bg-amber-50 text-amber-700 border-amber-200');
                    $rawComment = trim((string) $approval->comments);
                    $isAutoComment = \Illuminate\Support\Str::startsWith($rawComment, [
                        'Disahkan secara langsung sebagai arsip resmi',
                        'Dokumen disusun oleh Auditor.',
                    ]);
                @endphp
                <div class="relative flex-1 text-center group px-2">
                    @if(!$loop->last)
                    <div class="absolute top-3.5 left-[50%] w-full h-0.5 {{ $approval->action === 'approve' ? 'bg-emerald-400' : 'bg-surface-200' }} z-0 mt-[1px]"></div>
                    @endif

                    <div class="relative z-10 mx-auto w-7 h-7 flex items-center justify-center rounded-full border-2 border-white shadow-sm {{
                        $approval->action === 'approve' ? 'bg-emerald-100 text-emerald-600' :
                        ($approval->action === 'reject' ? 'bg-red-100 text-red-600' : 'bg-amber-100 text-amber-600')
                    }}">
                        @if($approval->action === 'approve')
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        @elseif($approval->action === 'reject')
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        @else
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        @endif
                    </div>

                    <div class="mt-2 space-y-1">
                        <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                            <span class="text-xs font-semibold text-charcoal leading-tight">
                                Level {{ $approval->approval_level }} &mdash; {{ $roleDisplay }}
                            </span>
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $statusPillClass }}">
                                {{ $statusText }}
                            </span>
                        </div>
                        @if(($approval->approver && $approval->action) || $approval->acted_at)
                        <p class="text-[11px] text-charcoal-muted leading-tight">
                            {{ $approval->approver?->name ?? '' }}{{ ($approval->approver && $approval->acted_at) ? ' • ' : '' }}{{ $approval->acted_at ? $approval->acted_at->format('d M Y, H:i') : '' }}
                        </p>
                        @endif
                        @if($rawComment !== '' && !$isAutoComment)
                        <p class="inline-block max-w-md text-[11px] text-charcoal mt-1 bg-surface-50 px-2.5 py-1 rounded-md border border-surface-200 text-center font-medium">"{{ $rawComment }}"</p>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    @elseif($isFinalApproved)
        <div class="card-body py-3.5 px-5 bg-white text-xs text-charcoal-muted">
            Disahkan pada <strong class="text-charcoal">{{ $document->approved_at?->format('d M Y, H:i') ?? $document->updated_at->format('d M Y') }}</strong>.
        </div>
    @endif

    @if($isFinalApproved && $signedDocs->isNotEmpty())
        <div class="px-5 py-4 bg-emerald-50/35 border-t border-emerald-200/80 space-y-2.5">
            <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-900 flex items-center gap-1.5">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Dokumen Resmi Bertanda Tangan Basah</span>
            </h4>
            @foreach($signedDocs as $signedDoc)
            @php $ext = strtolower(pathinfo($signedDoc->file_name, PATHINFO_EXTENSION)); @endphp
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-3.5 border border-emerald-300 rounded-xl bg-white">
                <div class="flex items-center gap-3.5 overflow-hidden">
                    <x-file-type-icon :ext="$ext" size="lg" />
                    <div class="min-w-0 truncate">
                        <h5 class="text-sm font-bold text-charcoal truncate">{{ $signedDoc->file_name }}</h5>
                        <p class="text-xs text-charcoal-muted mt-0.5">
                            {{ $signedDoc->file_size_formatted }} &bull; Diunggah oleh {{ $signedDoc->uploader->name ?? '-' }} pada {{ $signedDoc->created_at->format('d M Y, H:i') }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('attachments.view', $signedDoc->id) }}" target="_blank" class="btn-secondary bg-white text-emerald-900 border-emerald-200 hover:bg-emerald-50 text-xs py-1.5 px-3 shadow-2xs" title="Lihat Scan TTD Basah">
                        Lihat Scan TTD
                    </a>
                    <a href="{{ route('attachments.download', $signedDoc->id) }}" class="btn-primary bg-emerald-600 hover:bg-emerald-700 border-emerald-600 text-xs py-1.5 px-3 shadow-2xs" title="Unduh Dokumen">
                        Unduh PDF
                    </a>
                </div>
            </div>
            @endforeach
        </div>
    @endif
</div>
@endif

{{-- Step: Ready for Wet Signature & Manual Scan Upload --}}
@if($document->status === \App\Models\Document::STATUS_READY_FOR_SIGNATURE)
    @if(!$isEmbedded)
        @if($document->signed_rejection_note)
        <div class="alert alert-error mb-4 border-l-4 border-l-red-500">
            <p class="font-bold text-sm">Berkas Scan TTD Basah Ditolak KSPI/Admin</p>
            <p class="text-xs mt-1">Alasan: {{ $document->signed_rejection_note }}</p>
        </div>
        @endif
        <div class="card border-l-4 border-l-blue-500 bg-blue-50/20 shadow-sm mb-4">
            <div class="card-body p-5 space-y-4">
    @else
        <div class="p-5 bg-blue-50/25 border-t border-surface-200 space-y-4 print:hidden">
            @if($document->signed_rejection_note)
            <div class="alert alert-error border-l-4 border-l-red-500">
                <div>
                    <p class="font-bold text-sm">Berkas Scan TTD Basah Ditolak KSPI/Admin</p>
                    <p class="text-xs mt-1">Alasan: {{ $document->signed_rejection_note }}</p>
                </div>
            </div>
            @endif
    @endif
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <span class="badge badge-in-progress mb-1">Menunggu TTD Basah &amp; Upload Scan</span>
                    <h3 class="font-bold text-charcoal text-base">Substansi Disetujui — Siap Cetak &amp; Tanda Tangan Basah</h3>
                    <p class="text-sm text-charcoal-muted mt-1">
                        @if($document->documentType?->slug === 'bak')
                            Isi BAK telah disetujui KSPI. Silakan cetak/ekspor PDF, selesaikan tanda tangan basah 2 pihak (KSPI &amp; Pimpinan Klien), lalu pihak Auditee (Staff/Asman/Manager) atau SPI mengunggah hasil scan PDF finalnya.
                        @else
                            Isi dokumen telah disetujui dan dikunci. Silakan cetak/ekspor PDF, lakukan tanda tangan basah di luar sistem, lalu unggah hasil scan PDF yang sudah bertanda tangan.
                        @endif
                    </p>
                </div>
                @if(!empty($pdfRoute))
                <a href="{{ $pdfRoute }}" target="_blank" class="btn-secondary text-sm bg-white border-blue-300 text-blue-800 hover:bg-blue-50 flex items-center gap-2 flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Cetak / Export PDF
                </a>
                @endif
            </div>

            @if($document->canUploadSignedDocument($user))
            <form action="{{ route('approvals.upload_signed', $document) }}" method="POST" enctype="multipart/form-data" class="pt-4 border-t border-surface-200 space-y-3">
                @csrf
                <x-file-upload
                    name="signed_file"
                    label="Unggah Berkas Scan Bertanda Tangan Basah (PDF / Gambar)"
                    badge="Wajib"
                    :multiple="false"
                    accept=".pdf,.png,.jpg,.jpeg"
                    hint="Unggah file PDF (atau gambar scan) yang telah ditandatangani basah lengkap."
                    :required="true"
                />
                @error('signed_file')<p class="form-error">{{ $message }}</p>@enderror

                <div>
                    <label class="form-label text-xs">Catatan Unggah (Opsional)</label>
                    <input type="text" name="notes" class="form-input text-sm" placeholder="Contoh: Sudah ditandatangani basah lengkap tanggal ...">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary text-sm flex items-center gap-2 cursor-pointer" onclick="return confirm('Unggah berkas tanda tangan basah ini dan ajukan konfirmasi ke KSPI/Admin?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        Unggah Berkas TTD Basah
                    </button>
                </div>
            </form>
            @endif
    @if(!$isEmbedded)
        </div>
    </div>
    @else
        </div>
    @endif
@endif

{{-- Step: Pending KSPI/Admin Confirmation of Signed Scan --}}
@if($document->status === \App\Models\Document::STATUS_PENDING_SIGNED_VERIFICATION)
    @if(!$isEmbedded)
    <div class="card border-l-4 border-l-amber-500 bg-amber-50/20 shadow-sm mb-4">
        <div class="card-body p-5 space-y-4">
    @else
    <div class="p-5 bg-amber-50/25 border-t border-surface-200 space-y-4 print:hidden">
    @endif
            <div>
                <span class="badge badge-pending mb-1">Menunggu Konfirmasi Berkas TTD</span>
                <h3 class="font-bold text-charcoal text-base">Verifikasi Berkas Scan Tanda Tangan Basah</h3>
                <p class="text-sm text-charcoal-muted mt-1">
                    Berkas hasil scan tanda tangan basah telah diunggah dan menunggu konfirmasi dari KSPI atau Admin sebelum dokumen resmi berstatus Closed.
                </p>
            </div>

            @foreach($signedDocs as $signedDoc)
            @php $ext = strtolower(pathinfo($signedDoc->file_name, PATHINFO_EXTENSION)); @endphp
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border border-amber-300 rounded-xl bg-white">
                <div class="flex items-center gap-3.5 overflow-hidden">
                    <x-file-type-icon :ext="$ext" size="lg" />
                    <div class="min-w-0 truncate">
                        <h4 class="text-sm font-bold text-charcoal truncate">{{ $signedDoc->file_name }}</h4>
                        <p class="text-xs text-charcoal-muted mt-0.5">
                            {{ $signedDoc->file_size_formatted }} &bull; Diunggah oleh {{ $signedDoc->uploader->name ?? '-' }} pada {{ $signedDoc->created_at->format('d M Y, H:i') }}
                        </p>
                        @if($signedDoc->description)
                        <p class="text-xs text-charcoal-muted mt-0.5">{{ $signedDoc->description }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a href="{{ route('attachments.view', $signedDoc->id) }}" target="_blank" class="btn-secondary text-xs py-2 px-3">Lihat Berkas</a>
                    <a href="{{ route('attachments.download', $signedDoc->id) }}" class="btn-secondary text-xs py-2 px-3">Unduh</a>
                </div>
            </div>
            @endforeach

            @if($document->canVerifySignedDocument($user))
            <form action="{{ route('approvals.verify_signed', $document) }}" method="POST" class="pt-3 border-t border-surface-200 space-y-3">
                @csrf
                <div>
                    <label class="form-label text-xs">Catatan Konfirmasi (opsional untuk sahkan, wajib jika menolak berkas)</label>
                    <textarea name="comments" class="form-textarea w-full text-sm" rows="2" placeholder="Tuliskan catatan verifikasi atau alasan penolakan jika tanda tangan belum lengkap/buram..."></textarea>
                    @error('comments')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="action" value="confirm" class="btn-primary text-sm flex-1 flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 border-emerald-600 cursor-pointer"
                        onclick="return confirm('Konfirmasi bahwa berkas scan tanda tangan basah sudah benar dan sahkan dokumen ini sebagai Closed?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Konfirmasi Berkas Sah (Closed)
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex-1 flex items-center justify-center gap-2 cursor-pointer"
                        onclick="return confirm('Tolak berkas scan ini agar SPI mengunggah ulang berkas yang sesuai?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Tolak Berkas Scan
                    </button>
                </div>
            </form>
            @endif
    @if(!$isEmbedded)
        </div>
    </div>
    @else
        </div>
    @endif
@endif

{{-- End of unified Approval History & Official Signed Document section --}}
