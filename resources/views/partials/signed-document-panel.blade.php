@php
    $user = $user ?? Auth::user();
    $signedDocs = $document->signedDocuments;
    $isFinalApproved = $document->status === \App\Models\Document::STATUS_APPROVED;
    $showRightCard = $isFinalApproved;
@endphp

{{-- Approval History Stepper & Official Signed Status Card --}}
@if($document->approvals->isNotEmpty() || $isFinalApproved)
<div class="grid grid-cols-1 {{ $showRightCard ? 'lg:grid-cols-3' : '' }} gap-4 mb-4">
    @if($document->approvals->isNotEmpty())
    <div class="card {{ $showRightCard ? 'lg:col-span-2' : '' }} border border-surface-200 shadow-2xs">
        <div class="card-body py-4 px-5 overflow-x-auto">
            <h3 class="text-sm font-semibold text-charcoal mb-4">Riwayat Persetujuan & Pengesahan</h3>
            <div class="flex items-start w-full min-w-[400px]">
                @foreach($document->approvals->sortBy('created_at') as $approval)
                @php
                    $roleDisplay = match($approval->approval_role) {
                        'kspi'           => 'KSPI',
                        'direktur'       => 'Direktur',
                        'auditor'        => 'Auditor',
                        'verifikasi_ttd' => 'Konfirmasi TTD Basah',
                        default          => ucwords(str_replace('_', ' ', $approval->approval_role)),
                    };
                @endphp
                <div class="relative flex-1 text-center group px-1">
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

                    <div class="mt-2">
                        <h4 class="text-[11px] font-semibold text-charcoal leading-tight">
                            Level {{ $approval->approval_level }} &mdash; {{ $roleDisplay }}
                        </h4>
                        <p class="text-[10px] font-bold mt-1 leading-none {{
                            $approval->action === 'approve' ? 'text-emerald-600' :
                            ($approval->action === 'reject' ? 'text-red-600' : 'text-amber-600')
                        }}">
                            {{ $approval->action === 'approve' ? 'Disetujui' : ($approval->action === 'reject' ? 'Revisi / Ditolak' : 'Menunggu') }}
                        </p>
                        @if($approval->approver && $approval->action)
                        <p class="text-[10px] text-charcoal-muted mt-0.5 truncate">{{ $approval->approver->name }}</p>
                        @endif
                        @if($approval->acted_at)
                        <p class="text-[10px] text-charcoal-muted mt-0.5 leading-none">{{ $approval->acted_at->format('d M Y, H:i') }}</p>
                        @endif
                        @if($approval->comments)
                        <p class="text-[10px] text-charcoal mt-1.5 bg-surface-50 p-1.5 rounded border border-surface-200 text-left font-medium">"{{ $approval->comments }}"</p>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    @if($isFinalApproved)
    <div class="card bg-gradient-to-br from-emerald-50 to-emerald-100/70 border border-emerald-200 {{ $document->approvals->isNotEmpty() ? 'lg:col-span-1' : '' }} h-full shadow-2xs">
        <div class="card-body p-4 md:p-5 flex items-center gap-4 h-full">
            <div class="w-12 h-12 rounded-2xl bg-emerald-600 text-white flex items-center justify-center flex-shrink-0 shadow-sm">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="text-left min-w-0 flex-1">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white text-emerald-800 border border-emerald-200">
                    Arsip Resmi (Closed)
                </span>
                <h3 class="font-bold text-emerald-950 text-sm md:text-base mt-1">
                    {{ $signedDocs->isNotEmpty() ? 'TTD Basah Terkonfirmasi' : 'Dokumen Resmi Disahkan' }}
                </h3>
                <p class="text-[11px] text-emerald-800 mt-0.5 font-medium">
                    Disahkan: {{ $document->approved_at?->format('d M Y, H:i') ?? $document->updated_at->format('d M Y') }}
                </p>
                @if($signedDocs->isNotEmpty())
                    @php $latestSigned = $signedDocs->last(); @endphp
                    <div class="flex flex-wrap gap-2 mt-2.5">
                        <a href="{{ route('attachments.view', $latestSigned->id) }}" target="_blank" class="text-[11px] font-bold text-emerald-900 bg-white hover:bg-emerald-50 py-1 px-2.5 rounded-lg border border-emerald-200 inline-flex items-center gap-1 shadow-2xs">
                            Lihat Scan TTD
                        </a>
                        <a href="{{ route('attachments.download', $latestSigned->id) }}" class="text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-700 py-1 px-2.5 rounded-lg inline-flex items-center gap-1 shadow-2xs">
                            Unduh PDF
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endif
</div>
@endif

{{-- Step: Ready for Wet Signature & Manual Scan Upload --}}
@if($document->status === \App\Models\Document::STATUS_READY_FOR_SIGNATURE)
    @if($document->signed_rejection_note)
    <div class="alert alert-error mb-4 border-l-4 border-l-red-500">
        <p class="font-bold text-sm">Berkas Scan TTD Basah Ditolak KSPI/Admin</p>
        <p class="text-xs mt-1">Alasan: {{ $document->signed_rejection_note }}</p>
    </div>
    @endif

    <div class="card border-l-4 border-l-blue-500 bg-blue-50/20 shadow-sm mb-4">
        <div class="card-body p-5 space-y-4">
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
        </div>
    </div>
@endif

{{-- Step: Pending KSPI/Admin Confirmation of Signed Scan --}}
@if($document->status === \App\Models\Document::STATUS_PENDING_SIGNED_VERIFICATION)
    <div class="card border-l-4 border-l-amber-500 bg-amber-50/20 shadow-sm mb-4">
        <div class="card-body p-5 space-y-4">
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
        </div>
    </div>
@endif

{{-- Official Signed Document Card when Approved --}}
@if($isFinalApproved && $signedDocs->isNotEmpty())
<div class="card border-l-4 border-l-emerald-500 shadow-sm mb-4">
    <div class="card-header bg-emerald-50/50 border-b border-emerald-200 py-3 px-5">
        <h3 class="text-sm font-bold text-emerald-950 flex items-center gap-2">
            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Dokumen Resmi Bertanda Tangan Basah
        </h3>
    </div>
    <div class="card-body p-4 space-y-3">
        @foreach($signedDocs as $signedDoc)
        @php $ext = strtolower(pathinfo($signedDoc->file_name, PATHINFO_EXTENSION)); @endphp
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 border border-emerald-300 rounded-xl bg-emerald-50/20">
            <div class="flex items-center gap-3.5 overflow-hidden">
                <x-file-type-icon :ext="$ext" size="lg" />
                <div class="min-w-0 truncate">
                    <h4 class="text-sm font-bold text-charcoal truncate">{{ $signedDoc->file_name }}</h4>
                    <p class="text-xs text-charcoal-muted mt-0.5">
                        {{ $signedDoc->file_size_formatted }} &bull; Diunggah oleh {{ $signedDoc->uploader->name ?? '-' }} pada {{ $signedDoc->created_at->format('d M Y, H:i') }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <a href="{{ route('attachments.view', $signedDoc->id) }}" target="_blank" class="btn-icon bg-primary-500 text-white hover:bg-primary-600 shadow-sm" title="Lihat Dokumen">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                </a>
                <a href="{{ route('attachments.download', $signedDoc->id) }}" class="btn-icon bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm" title="Unduh Dokumen">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                </a>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif
