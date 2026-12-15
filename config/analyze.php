<?php

declare(strict_types=1);

return [
    'ga4_property_id' => env('ANALYZE_GA4_PROPERTY_ID', ''),
    'max_pages_per_day' => (int) env('ANALYZE_MAX_PAGES_PER_DAY', 1000),
];
