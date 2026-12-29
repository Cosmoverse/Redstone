<?php

declare(strict_types=1);

namespace redstone\block;

use pocketmine\block\PoweredRail as VanillaPoweredRail;
use redstone\block\power\Powerable;

class PoweredRail extends VanillaPoweredRail implements Powerable{
	use RailPowerTrait;
}