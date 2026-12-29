{{-- Reusable Approval Panel Partial --}}
{{-- Usage: @include('partials.approval-panel', ['document' => $document, 'submitRoute' => route('...')]) --}}

@php 
    $pendingApproval = $document->approvals()->whereNull('action')->first(); 
    $user = Auth::user();
@endphp

@include('partials.signed-document-panel', ['document' => $document, 'pdfRoute' => $pdfRoute ?? null])

{{-- Submit for Review Card --}}
@if(in_array($document->status, ['draft', 'revised']) && ($document->created_by === Auth::id() || Auth::user()->hasRole('admin')))
    <div class="card border-l-4 border-l-amber-400 shadow-2xs mt-4">
        <div class="card-body p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h3 class="font-semibold text-charcoal">Kirim untuk Direview</h3>
                <p class="text-sm text-charcoal-muted mt-1">Dokumen ini belum diajukan. Kirim ke pejabat terkait untuk direview substansinya sebelum cetak TTD basah.</p>
            </div>
            <form action="{{ $submitRoute }}" method="POST" class="flex-shrink-0" onsubmit="return confirm('Kirim dokumen ini untuk direview oleh KSPI?')">
                @csrf
                <button type="submit" class="btn-primary text-sm flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    Kirim untuk Direview (KSPI)
                </button>
            </form>
        </div>
    </div>
@endif

{{-- Approval Action Panel (for KSPI / Direktur) --}}
@if($pendingApproval && Auth::user()->hasRole($pendingApproval->approval_role))
    <div class="card border-l-4 border-l-blue-400 shadow-2xs mt-4">
        <div class="card-body p-5">
            <h3 class="font-semibold text-charcoal mb-1">Tindakan Review Substansi &mdash; {{ strtoupper(str_replace('_', ' ', $pendingApproval->approval_role)) }}</h3>
            <p class="text-sm text-charcoal-muted mb-4">Periksa isi dokumen. Anda dapat menyetujui substansi atau mengembalikan untuk direvisi sebelum dicetak.</p>
            <form action="{{ route('approvals.action', $pendingApproval) }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="form-label">Catatan (opsional untuk setujui, wajib untuk revisi)</label>
                    <textarea name="comments" class="form-textarea w-full text-sm" rows="3" placeholder="Tuliskan catatan persetujuan atau revisi..."></textarea>
                </div>
                <div class="flex flex-col sm:flex-row gap-3">
                    <button type="submit" name="action" value="approve" class="btn-primary text-sm flex items-center justify-center gap-2"
                        onclick="return confirm('Setujui substansi dokumen ini?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Setujui Substansi
                    </button>
                    <button type="submit" name="action" value="reject" class="btn-secondary text-red-600 border-red-200 hover:bg-red-50 text-sm flex items-center justify-center gap-2"
                        onclick="return confirm('Kembalikan dokumen ini untuk direvisi?')">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Kembalikan (Minta Revisi)
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
