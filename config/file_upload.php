<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default File Upload Configuration
    |--------------------------------------------------------------------------
    |
    | This is the default configuration for file uploads across the application.
    | You can override these settings for specific fields below.
    |
    */
    'default' => [
        'max_size' => 2048, // KB (2 MB)
        'mimes' => ['jpg', 'jpeg', 'png', 'pdf'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Field-Specific File Upload Configuration
    |--------------------------------------------------------------------------
    |
    | Define specific upload rules for different fields in your application.
    | Each field can have its own max_size and allowed mimes.
    |
    | Usage in validation:
    | 'field_name' => file_upload_validation_rule('field_name', true)
    |
    */
    'fields' => [
        'laporan_nc_file' => [
            'max_size' => 20480,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],
        'rapat_file' => [
            'max_size' => 20480,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],
        'pengujian_file' => [
            'max_size' => 20480,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],
        'kurva_s_adendum_file' => [
            'max_size' => 20480,
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],
        'foto_kapal' => [
            'max_size' => 5120, // 5 MB (file asli; dikompres client-side ke WebP <=1600px, hasil < 2 MB)
            'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        ],

        'sertifikat' => [
            'max_size' => 5120, // 5 MB
            'mimes' => ['pdf'],
        ],

        'dokumen_lain' => [
            // Uses default configuration
        ],

        // Scan Form NC bertanda tangan (temuan / penutupan)
        'laporan_nc_form' => [
            'max_size' => 20480, // 20 MB
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        ],

        'lampiran' => [
            'max_size' => 20480, // 20 MB
            'mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp', 'svg'],
        ],

        'laporan_external' => [
            'max_size' => 20480, // 20 MB
            'mimes' => ['pdf', 'png', 'jpg', 'jpeg'],
        ],

        'template_laporan_data_kapal' => [
            'max_size' => 20480, // 20 MB
            'mimes' => ['doc', 'docx'],
        ],
    ],
];
