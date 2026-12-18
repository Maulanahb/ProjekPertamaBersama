<?php

$phoneHref = (string) env('MITRA_PHONE', '+6281234567890');
$rawWhatsapp = preg_replace('/\D+/', '', (string) env('MITRA_WHATSAPP', '6281234567890')) ?: '';
$hasValidWhatsapp = (bool) preg_match('/^628\d{8,12}$/', $rawWhatsapp);
$whatsappMessage = (string) env('MITRA_WHATSAPP_MESSAGE', 'Halo PT MAS Supply, saya ingin mengonfirmasi pesanan bahan baku rumah sakit.');
$whatsappUrl = $hasValidWhatsapp
    ? 'https://wa.me/'.$rawWhatsapp.'?text='.rawurlencode($whatsappMessage)
    : null;

return [
    'name' => env('MITRA_NAME', 'PT MAS Supply'),
    'city' => env('MITRA_CITY', 'Malang'),
    'logo' => env('MITRA_LOGO', null),
    'whatsapp_number' => $hasValidWhatsapp ? $rawWhatsapp : null,
    'whatsapp_message' => $whatsappMessage,
    'whatsapp_url' => $whatsappUrl,
    'phone_display' => env('MITRA_PHONE_DISPLAY', '0812-3456-7890'),
    'phone_href' => '+'.ltrim($phoneHref, '+'),
    'email' => env('MITRA_EMAIL', 'admin@ptmas.test'),
    'address' => env('MITRA_ADDRESS', 'Malang Raya, Jawa Timur'),
    'hours_label' => env('MITRA_HOURS_LABEL', 'Setiap Hari, 03.00 – 17.00 WIB'),
    'hours_opens' => env('MITRA_HOURS_OPENS', '03:00'),
    'hours_closes' => env('MITRA_HOURS_CLOSES', '17:00'),
    'hours_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
];
