<?php
// --------- CONFIG ---------
// 1) Create a MySQL DB (see schema.sql)
// 2) Put your DB credentials here

return [
  'db_host' => 'localhost',
  'db_name' => 'haber_site',
  'db_user' => 'root',
  'db_pass' => '',
  'categories' => [
    'GUNDEM' => 'GÜNDEM',
    'EKONOMI' => 'EKONOMİ',
    'SPOR' => 'SPOR',
    'MAGAZIN' => 'MAGAZİN',
    'TEKNOLOJI' => 'TEKNOLOJİ',
  ],
  // Upload limits (soft checks; server/php.ini may impose stricter limits)
  'max_upload_mb' => 5,
];
