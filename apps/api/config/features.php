<?php

declare(strict_types=1);

/*
 * Growth services ship behind their own flags (DEVELOPMENT_PLAN Stage 11). On by default outside
 * production; in production each is turned on deliberately once its launch checks are done.
 */
$default = env('APP_ENV') !== 'production';

return [
    'ugc' => (bool) env('FEATURE_UGC', $default),
    'whatsapp' => (bool) env('FEATURE_WHATSAPP', $default),
    'website' => (bool) env('FEATURE_WEBSITE', $default),
    'gbp' => (bool) env('FEATURE_GBP', $default),
    'growth' => (bool) env('FEATURE_GROWTH', $default),
    'crm' => (bool) env('FEATURE_CRM', $default),
    'advertising' => (bool) env('FEATURE_ADVERTISING', $default),
];
