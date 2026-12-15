<?php

declare(strict_types=1);

return [
    // Where licensed content may be used. Social keys match connector provider keys.
    'channels' => [
        'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn', 'x' => 'X', 'pinterest' => 'Pinterest', 'website' => 'Website',
        'paid_ads' => 'Paid ads', 'test_network' => 'Test Network',
    ],
    'content_classes' => [
        'authentic' => 'Shot by the creator',
        'ai_assisted' => 'Shot by the creator, edited or translated with AI',
        'synthetic' => 'Synthetic (AI avatar or voice, with documented consent)',
        'scripted' => 'Scripted performance (not a customer testimonial)',
    ],
    'release_kinds' => [
        'talent' => 'Talent release', 'likeness_voice' => 'Likeness and voice consent', 'location' => 'Location release',
        'music' => 'Music licence', 'third_party' => 'Other third-party rights',
    ],
    // Warn this many days before a licence ends.
    'expiry_warning_days' => 14,
];
