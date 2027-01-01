@php
    $kopMarkPath = public_path('images/logo-ptmas-mark.png');
    $kopLogoPath = is_file($kopMarkPath) ? $kopMarkPath : public_path('images/logo-ptmas.png');
    $kopLogoBytes = is_file($kopLogoPath) ? file_get_contents($kopLogoPath) : false;
    $kopLogoDataUri = ($kopLogoBytes !== false && $kopLogoBytes !== '')
        ? 'data:image/png;base64,'.base64_encode($kopLogoBytes)
        : null;
    $kopName = (string) config('mitra.name', 'PT. Manggala Areta Solusindo');
    $kopAddress = (string) config('mitra.address', 'Ruko Griya Maharaja AR5, Bocek - Karangploso - Kabupaten Malang');
    $kopPhone = (string) config('mitra.phone_display', '+62 81 25 25 5334');
    $kopSubtitle = $subtitle ?? 'PT MAS Supply — Supplier Bahan Makanan Rumah Sakit';
    $kopBorderColor = $borderColor ?? '#1d4ed8';
    $kopBrandColor = $brandColor ?? '#1d4ed8';
@endphp
<div style="border-bottom: 2px solid {{ $kopBorderColor }}; padding-bottom: 8px; margin-bottom: 12px;">
    <table style="width: 100%; border-collapse: collapse; table-layout: auto;">
        <tr>
            @if ($kopLogoDataUri)
                <td style="width: 96px; vertical-align: middle; padding: 0 12px 0 0;">
                    <img src="{{ $kopLogoDataUri }}" alt="Logo PT. Manggala Areta Solusindo" class="kop-logo" width="84" height="25" style="width: 84px; height: 25px; display: block;">
                </td>
            @endif
            <td style="vertical-align: middle; padding: 0;">
                <div style="font-size: 13.5px; font-weight: bold; color: {{ $kopBrandColor }}; letter-spacing: 0.2px; line-height: 1.2;">{{ $kopName }}</div>
                <div style="font-size: 8.5px; font-weight: bold; color: #334155; margin-top: 2px;">{{ $kopSubtitle }}</div>
                <div style="font-size: 8.2px; color: #475569; margin-top: 2px;">{{ $kopAddress }} &middot; HP: {{ $kopPhone }}</div>
            </td>
        </tr>
    </table>
    @if (!empty($docTitle))
        <div style="font-size: 14px; font-weight: bold; color: #0f172a; margin-top: 8px;">{{ $docTitle }}</div>
    @endif
    @if (!empty($docMetaNote))
        <div style="color: #92400e; font-size: 10.5px; font-weight: bold; margin-top: 2px;">{{ $docMetaNote }}</div>
    @endif
</div>
