<?php

declare(strict_types=1);

namespace redstone\block;

use pocketmine\block\DetectorRail as VanillaDetectorRail;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use redstone\block\power\PowerSource;

class DetectorRail extends VanillaDetectorRail implements PowerSource{

	// A cart changes the detector state via World::setBlock(). Also notify
	// consumers around the strongly powered support, one block further down.
	public function writeStateToWorld() : void{
		parent::writeStateToWorld();
		$this->position->world->notifyNeighbourBlockUpdate($this->position->down());
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool{
		if(!parent::onBreak($item, $player, $returnedItems)){
			return false;
		}
		if($this->isActivated()){
			$this->position->world->notifyNeighbourBlockUpdate($this->position->down());
		}
		return true;
	}

	public function getPowerLevel() : int{
		return $this->isActivated() ? 15 : 0;
	}

	public function getOutputPowerLevel() : int{
		return $this->getPowerLevel();
	}

	public function canPower(int $side) : bool{
		return true;
	}

	public function canStronglyPower(int $side) : bool{
		return $side === Facing::DOWN;
	}
}
