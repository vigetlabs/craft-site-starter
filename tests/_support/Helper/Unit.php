<?php

declare(strict_types=1);

namespace Helper;

use Codeception\Module;
use Codeception\TestInterface;

/**
 * Actions for unit tests. Every public method here is available on `$this->tester`.
 */
class Unit extends Module
{
    use MocksServices;

    public function _after(TestInterface $test): void
    {
        $this->forgetMockedServices();

        parent::_after($test);
    }
}
