<?php

// The site's routes. Craft reads routes.php from the config folder itself, not through the config
// service, so SiteConfigFallback doesn't cover it.
return require CRAFT_ROOT_PATH . '/config/routes.php';
