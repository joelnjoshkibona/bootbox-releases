<?php

return [
    // Free account + license key at https://www.maxmind.com/en/geolite2/signup-2
    'license_key' => env('MAX_MIND_LICENSE_KEY'),

    // Country-only edition -- ~7-10MB, sub-millisecond local lookups, no
    // per-request network call. This is what the login history records.
    'database_path' => storage_path('app/geoip/GeoLite2-Country.mmdb'),
    // Optional: the free city edition (60-80MB), which a product installs itself. When the file is there, the sign-in
    // email names the city as well as the country; nothing else needs it.
    'city_database_path' => storage_path('app/geoip/GeoLite2-City.mmdb'),
];
