<?php

declare(strict_types=1);

$root = __DIR__;
$phar = new Phar("$root/Redstone.phar");
$phar->buildFromDirectory($root, '~^' . preg_quote($root, '~') . '/(?:LICENSE$|plugin\.yml$|src/|resources/)~');
$phar->setStub('<?php __HALT_COMPILER();');
