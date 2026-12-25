<?php

return [

    // The AI that writes. Any service with the common chat format works.
    'ai' => [
        'url' => env('AI_URL', 'http://127.0.0.1:8790/v1'),
        'key' => env('AI_KEY', ''),
        'model' => env('AI_MODEL', 'gemma-4-26b'),
        'timeout' => (int) env('AI_TIMEOUT', 45),
        // After this many failures in a row every worker stops asking for a while. Each time the AI still doesn't answer, the
        // pause doubles (seconds). Texts and pictures are counted separately.
        'failures_before_pause' => 3,
        'pause' => (int) env('AI_PAUSE', 10),
        'longest_pause' => (int) env('AI_LONGEST_PAUSE', 60),
    ],

    // The shop's cat: one model makes the picture, another one looks at it.
    'pictures' => [
        'model' => env('IMAGE_MODEL', 'flux-2-klein-4b'),
        'eyes' => env('VISION_MODEL', 'gemma-4-26b'),
        // Looking is quicker than painting, and both have to fit into the time of one job.
        'look_timeout' => (int) env('LOOK_TIMEOUT', 25),
        'max_tries' => 3,
    ],

    // The client's website.
    'press' => [
        'url' => env('PRESS_URL', 'http://127.0.0.1:8790/press'),
        'key' => env('PRESS_KEY', ''),
    ],

    // A page needs this score, and no mistake at all, to go online by itself.
    'pass_score' => 75,

    // Two pages may share this much of their wording.
    'alike_limit' => (float) env('DESK_ALIKE_LIMIT', 0.45),

    // Drafts the AI may write for one page before a person looks at it.
    'max_drafts' => 3,

    // A page that stopped this many workers in a row is held, so that it can't stop them all.
    'deaths' => (int) env('DESK_DEATHS', 4),

    // Whether two of the demo's fact sheets have a hole that a person has to fill.
    'with_gaps' => (bool) env('DESK_WITH_GAPS', true),

    // The board loads this many pages at first, and starts over when more than that have changed. For more there is the list
    // (/api/pages), a screen at a time.
    'wall' => 500,

    // Seconds after which a page without a job gets a new one.
    'rescue_after' => (int) env('DESK_RESCUE_AFTER', 15),

    // "browser" when PHP itself runs in a browser: requests then go through the page around it.
    'transport' => env('DESK_TRANSPORT', 'network'),

];
