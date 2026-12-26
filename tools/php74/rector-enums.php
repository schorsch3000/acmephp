<?php

declare(strict_types=1);

use AcmePhp\Tools\Php74\EnumToStringRector;
use Rector\Config\RectorConfig;

require_once __DIR__ . '/EnumToStringRector.php';

// first pass of the PHP 7.4 build; the build directory is passed as argument
return RectorConfig::configure()
    ->withRules([EnumToStringRector::class]);
