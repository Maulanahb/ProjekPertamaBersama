<?php

$phoneHref = (string) env('MITRA_PHONE', '+62354491234');
$rawWhatsapp = preg_replace('/\D+/', '', (string) env('MITRA_WHATSAPP', '')) ?: '';
// Hanya aktifkan tautan WhatsApp bila nomor seluler resmi Indonesia (628...) dikonfigurasi eksplisit
$hasValidWhatsapp = (bool) preg_match('/^628\d{8,12}$/', $rawWhatsapp);

return [
    'name' => env('MITRA_NAME', 'Dapur Tiara'),
    'city' => env('MITRA_CITY', 'Kota Kediri'),
    'logo' => env('MITRA_LOGO', 'images/Mitra.png'),
    'whatsapp_number' => $hasValidWhatsapp ? $rawWhatsapp : null,
    'whatsapp_url' => $hasValidWhatsapp ? 'https://wa.me/'.$rawWhatsapp : null,
    'phone_display' => env('MITRA_PHONE_DISPLAY', '(0354) 491-234'),
    'phone_href' => '+'.ltrim($phoneHref, '+'),
    'email' => env('MITRA_EMAIL', 'kontak@foodflow-catering.id'),
    'address' => env('MITRA_ADDRESS', 'Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127'),
    'hours_label' => env('MITRA_HOURS_LABEL', 'Setiap Hari, 04.00 – 16.00 WIB'),
    'hours_opens' => env('MITRA_HOURS_OPENS', '04:00'),
    'hours_closes' => env('MITRA_HOURS_CLOSES', '16:00'),
    'hours_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    'daily_production_capacity' => max(1, (int) env('DAILY_PRODUCTION_CAPACITY', 500)),
];
