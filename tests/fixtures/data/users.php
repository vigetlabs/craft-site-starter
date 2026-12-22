<?php

use tests\fixtures\UsersFixture;

// The site uses emails as usernames (useEmailAsUsername in config/general.php)
return [
    UsersFixture::EDITOR => [
        'username' => 'editor@example.com',
        'email' => 'editor@example.com',
        'active' => true,
    ],
    UsersFixture::AUTHOR => [
        'username' => 'author@example.com',
        'email' => 'author@example.com',
        'active' => true,
    ],
];
