<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Halaman Inertia
    |--------------------------------------------------------------------------
    |
    | Proyek ini menyimpan komponen halaman di `resources/js/pages` (huruf
    | kecil). Nilai bawaan paket memakai `resources/js/Pages` sehingga lolos
    | di Windows (tidak peka huruf besar/kecil) tetapi gagal di Linux/CI.
    | Samakan path di sini agar `assertInertia()` menemukan komponen halaman.
    |
    */

    'ensure_pages_exist' => false,

    'page_paths' => [
        resource_path('js/pages'),
    ],

    'page_extensions' => [
        'js',
        'jsx',
        'svelte',
        'ts',
        'tsx',
        'vue',
    ],

    'testing' => [

        'ensure_pages_exist' => true,

        'page_paths' => [
            resource_path('js/pages'),
        ],

        'page_extensions' => [
            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',
        ],

    ],

];
