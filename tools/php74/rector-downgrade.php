<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\DowngradeLevelSetList;

// second pass of the PHP 7.4 build; the build directory is passed as argument
return RectorConfig::configure()
    ->withSets([DowngradeLevelSetList::DOWN_TO_PHP_74]);
