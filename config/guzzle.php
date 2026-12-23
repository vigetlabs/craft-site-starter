<?php

// Stops a page hanging when S3 or another outside service doesn't respond.
// Applies to every request Craft makes with its own HTTP client.
return [
    // Seconds to wait for a connection
    'connect_timeout' => 5,
    // Give up after 30 seconds with no data. Slow transfers that keep moving can still finish.
    // S3 can go quiet while it copies a large file, so a much shorter limit could break moving or renaming one.
    'curl' => [
        CURLOPT_LOW_SPEED_LIMIT => 1,
        CURLOPT_LOW_SPEED_TIME => 30,
    ],
];
