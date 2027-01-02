@props([
    'leftHeading' => 'Hormat kami, PT MAS Supply',
    'leftSub' => 'Pemilik PT MAS Supply',
    'rightHeading' => 'Penerima, Pihak Rumah Sakit',
    'rightSub' => 'Perwakilan Rumah Sakit',
    'canEditOwner' => false,
    'ownerSignatureDataUri' => null,
])

{{-- KOLOM TANDA TANGAN DIGITAL INTERAKTIF (PEMILIK DIKUNCI KHUSUS SUPER ADMIN; RS DAPAT MENANDATANGANI PENERIMA) --}}
<div class="avoid-break mt-10 grid grid-cols-1 gap-8 border-t border-line pt-6 text-center text-small sm:grid-cols-2 print:grid-cols-2">
    <div>
        <p class="text-muted">{{ $leftHeading }}</p>

        @if ($canEditOwner)
            <div class="relative my-2 flex h-24 items-center justify-center">
                <template x-if="signatures.signer1">
                    <div class="group relative flex flex-col items-center">
                        <img :src="signatures.signer1" alt="Tanda tangan Iwan" class="h-20 max-w-[220px] object-contain">
                        <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                            Ditandatangani digital &middot; <span x-text="timestamps.signer1"></span>
                        </span>
                        <div class="no-print absolute -top-2 right-0 flex gap-1 rounded bg-white/95 p-0.5 shadow-sm sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                            <button type="button" @click="openSignModal('signer1', signer1Name, @js($leftSub))" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                            <button type="button" @click="removeSignature('signer1')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                        </div>
                    </div>
                </template>
                <template x-if="!signatures.signer1">
                    <div class="w-full">
                        <button type="button" @click="openSignModal('signer1', signer1Name, @js($leftSub))"
                                class="no-print mx-auto flex h-20 w-56 max-w-full flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10 cursor-pointer">
                            <span class="flex items-center gap-1.5 text-xs font-semibold">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                Tanda Tangani (Iwan)
                            </span>
                            <span class="text-[10px] text-muted">Klik untuk menulis di layar</span>
                        </button>
                        <div class="hidden h-20 print:block"></div>
                    </div>
                </template>
            </div>

            <div class="inline-block max-w-full border-b border-line px-2 pb-0.5">
                <input type="text" x-model="signer1Name" aria-label="Nama penanda tangan PT MAS Supply"
                    class="no-print w-60 max-w-full rounded border-0 bg-transparent px-2 py-0.5 text-center text-small font-semibold text-ink transition hover:bg-slate-50 focus:ring-1 focus:ring-primary"
                    placeholder="Ketik nama penanda tangan...">
                <span class="hidden font-semibold text-ink print:inline" x-text="signer1Name || 'Iwan'"></span>
            </div>
        @else
            <div class="my-2 flex h-24 flex-col items-center justify-center">
                @if (!empty($ownerSignatureDataUri))
                    <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Iwan" class="h-20 max-w-[220px] object-contain">
                @endif
            </div>
            <div class="inline-block max-w-full border-b border-line px-6 pb-0.5">
                <span class="font-semibold text-ink">Iwan</span>
            </div>
        @endif
        <p class="mt-1 text-xs text-muted">{{ $leftSub }}</p>
    </div>

    <div>
        <p class="text-muted">{{ $rightHeading }}</p>

        <div class="relative my-2 flex h-24 items-center justify-center">
            <template x-if="signatures.signer2">
                <div class="group relative flex flex-col items-center">
                    <img :src="signatures.signer2" alt="Tanda tangan Pihak Rumah Sakit" class="h-20 max-w-[220px] object-contain">
                    <span class="mt-0.5 text-[10px] text-muted print:text-[9px]">
                        Ditandatangani digital &middot; <span x-text="timestamps.signer2"></span>
                    </span>
                    <div class="no-print absolute -top-2 right-0 flex gap-1 rounded bg-white/95 p-0.5 shadow-sm sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100">
                        <button type="button" @click="openSignModal('signer2', signer2Name, @js($rightSub))" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-primary hover:bg-primary/10">Ubah</button>
                        <button type="button" @click="removeSignature('signer2')" class="rounded px-1.5 py-0.5 text-[10px] font-semibold text-danger-text hover:bg-danger-bg">Hapus</button>
                    </div>
                </div>
            </template>
            <template x-if="!signatures.signer2">
                <div class="w-full">
                    <button type="button" @click="openSignModal('signer2', signer2Name, @js($rightSub))"
                            class="no-print mx-auto flex h-20 w-56 max-w-full flex-col items-center justify-center rounded-xl border-2 border-dashed border-primary/30 bg-primary/5 text-primary transition hover:border-primary hover:bg-primary/10 cursor-pointer">
                        <span class="flex items-center gap-1.5 text-xs font-semibold">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            Tanda Tangani (Rumah Sakit)
                        </span>
                        <span class="text-[10px] text-muted">Klik untuk menulis di layar</span>
                    </button>
                    <div class="hidden h-20 print:block"></div>
                </div>
            </template>
        </div>

        <div class="inline-block max-w-full border-b border-line px-2 pb-0.5">
            <input type="text" x-model="signer2Name" aria-label="Nama penerima atau perwakilan rumah sakit"
                class="no-print w-60 max-w-full rounded border-0 bg-transparent px-2 py-0.5 text-center text-small font-semibold text-ink transition hover:bg-slate-50 focus:ring-1 focus:ring-primary"
                placeholder="Ketik nama perwakilan RS...">
            <span class="hidden font-semibold text-ink print:inline" x-text="signer2Name || '( ............................................ )'"></span>
        </div>
        <p class="mt-1 text-xs text-muted">{{ $rightSub }}</p>
    </div>
</div>
