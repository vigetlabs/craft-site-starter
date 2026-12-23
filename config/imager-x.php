<?php

use craft\helpers\App;

return [
    // Without a serverless URL, Craft resizes images on this server and saves them in web/imager
    'transformer' => App::env('IMAGERX_SERVERLESS_DISTRIBUTION_URL') ? 'awsserverless' : 'craft',
    // Log a missing original instead of breaking the page, such as when S3 isn't set up locally
    'suppressExceptions' => true,
    'removeMetadata' => true,
    'cacheRemoteFiles' => true,
    'allowUpscale' => false,
    'preserveColorProfiles' => true,
    'transformAnimatedGifs' => false,
    'transformSvgs' => false,
    'fillTransforms' => true,
];
