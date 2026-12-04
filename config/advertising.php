<?php

return [
    'google_version' => env('ADVERTISING_GOOGLE_API_VERSION', 'v26'),
    'meta_version' => env('ADVERTISING_META_API_VERSION', 'v27.0'),
    'meta_page_app_secret' => env('ADVERTISING_META_PAGE_APP_SECRET'),
    'map_tiles' => env('ADVERTISING_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
];
