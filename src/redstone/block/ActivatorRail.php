<?php

declare(strict_types=1);

namespace redstone\block;

use pocketmine\block\ActivatorRail as VanillaActivatorRail;
use redstone\block\power\Powerable;

class ActivatorRail extends VanillaActivatorRail implements Powerable{
	use RailPowerTrait;
}