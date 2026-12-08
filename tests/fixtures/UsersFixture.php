<?php

declare(strict_types=1);

namespace tests\fixtures;

use craft\test\fixtures\elements\UserFixture;

/**
 * Users without admin rights. Craft's test install creates the admin.
 */
class UsersFixture extends UserFixture
{
    public const EDITOR = 'editor';
    public const AUTHOR = 'author';

    public $dataFile = __DIR__ . '/data/users.php';
}
