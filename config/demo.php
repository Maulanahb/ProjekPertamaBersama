<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demo Role Switcher Feature Flag
    |--------------------------------------------------------------------------
    |
    | Default FALSE demi keamanan produksi. Aktifkan hanya di environment demo
    | dengan menyetel DEMO_ROLE_SWITCHER=true pada berkas .env.
    |
    */
    'role_switcher' => (bool) env('DEMO_ROLE_SWITCHER', false),
];
