<?php

$phoneHref = (string) env('MITRA_PHONE', '+6285334772234');
$rawWhatsapp = preg_replace('/\D+/', '', (string) env('MITRA_WHATSAPP', '6285334772234')) ?: '';
// Hanya aktifkan tautan WhatsApp bila nomor seluler resmi Indonesia (628...) valid
$hasValidWhatsapp = (bool) preg_match('/^628\d{8,12}$/', $rawWhatsapp);
$whatsappMessage = (string) env('MITRA_WHATSAPP_MESSAGE', 'Halo Dapur Tiara, saya ingin bertanya tentang pemesanan katering.');
$whatsappUrl = $hasValidWhatsapp
    ? 'https://wa.me/'.$rawWhatsapp.'?text='.rawurlencode($whatsappMessage)
    : null;

return [
    'name' => env('MITRA_NAME', 'Dapur Tiara'),
    'city' => env('MITRA_CITY', 'Kota Kediri'),
    'logo' => env('MITRA_LOGO', 'images/Mitra.png'),
    'whatsapp_number' => $hasValidWhatsapp ? $rawWhatsapp : null,
    'whatsapp_message' => $whatsappMessage,
    'whatsapp_url' => $whatsappUrl,
    'phone_display' => env('MITRA_PHONE_DISPLAY', '0853-3477-2234'),
    'phone_href' => '+'.ltrim($phoneHref, '+'),
    'email' => env('MITRA_EMAIL', 'kontak@foodflow-catering.id'),
    'address' => env('MITRA_ADDRESS', 'Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127'),
    'hours_label' => env('MITRA_HOURS_LABEL', 'Setiap Hari, 04.00 – 16.00 WIB'),
    'hours_opens' => env('MITRA_HOURS_OPENS', '04:00'),
    'hours_closes' => env('MITRA_HOURS_CLOSES', '16:00'),
    'hours_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    'daily_production_capacity' => max(1, (int) env('DAILY_PRODUCTION_CAPACITY', 500)),
];
