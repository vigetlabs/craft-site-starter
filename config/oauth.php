<?php
/**
 * OAuth Configuration
 *
 * Craft's OAuth server is on even when its MCP server is off, and by default anyone can register
 * a client with any web redirect URL. An empty list refuses them all. To connect an MCP client,
 * add the start of its redirect URL, such as 'https://example.com/callback'. For an app with its
 * own URL scheme, such as 'myapp://', add 'myapp' to `customSchemes` instead.
 *
 * @see \craft\config\OAuthConfig
 */

return [
    'redirectDomains' => [],
];
