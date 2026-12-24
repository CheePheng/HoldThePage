<?php

/** The websites to look at every morning, each with words that a visitor must be able to see. These are the author's own. */
$at = fn (string $name) => "https://{$name}.doctorwilddoctorwild.workers.dev/";

return [
    'sites' => [
        ['name' => 'Portfolio', 'url' => $at('portfolio'), 'shows' => 'Ng Chee Pheng'],
        ['name' => 'The old address', 'url' => 'https://cheepheng.github.io/', 'shows' => 'Ng Chee Pheng'],
        ['name' => 'Flagdown', 'url' => $at('flagdown'), 'shows' => 'Flagdown'],
        ['name' => 'SeatRush', 'url' => $at('seat-rush'), 'shows' => 'Seat Rush'],
        ['name' => 'Countercheck', 'url' => $at('countercheck'), 'shows' => 'Countercheck'],
        ['name' => 'Bothways', 'url' => $at('bothways'), 'shows' => 'Bothways'],
        ['name' => 'Ask the Shelf', 'url' => $at('ask-the-shelf'), 'shows' => 'Ask the Shelf'],
        ['name' => 'IncidentLens', 'url' => $at('incidentlens'), 'shows' => 'IncidentLens'],
    ],
];
