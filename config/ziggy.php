<?php

return [
    /*
    | Kecualikan rute vendor, healthcheck, dan API token dari injeksi Ziggy HTML
    | agar payload @routes pada halaman SPA tetap ringkas tanpa memutus navigasi
    | setelah login SPA (semua rute web tamu & terautentikasi tetap dipertahankan).
    */
    'except' => [
        'api.*',
        'boost.*',
        'ignition.*',
        'sanctum.*',
        'up',
        '_*',
    ],
];
