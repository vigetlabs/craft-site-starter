<?php

// The site's Vite config, without the dev server and with an empty manifest, so templates render
// without built assets. Asset tags render nothing.
return array_merge(require CRAFT_ROOT_PATH . '/config/vite.php', [
    'useDevServer' => false,
    'manifestPath' => CRAFT_TESTS_PATH . '/_data/vite-manifest.json',
]);
