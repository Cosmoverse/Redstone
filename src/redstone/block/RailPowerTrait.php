<?php

declare(strict_types=1);

namespace redstone\block;

use pocketmine\block\BaseRail;
use pocketmine\block\utils\RailConnectionInfo;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use redstone\block\power\PowerableTrait;
use function in_array;

trait RailPowerTrait{
	use OptimizedBlockTrait;
	use PowerableTrait;

	private const int RANGE = 8;

	private(set) int $activation_delay = 0;
	private(set) int $deactivation_delay = 0;
	private(set) bool $requires_strong_power = false;

	public function onPostPlace() : void{
		parent::onPostPlace();
		$this->recalculatePowerState();
	}

	public function onNearbyBlockChange() : void{
		parent::onNearbyBlockChange();
		// The parent breaks unsupported rails.
		if($this->position->world->getBlock($this->position) instanceof self){
			$this->recalculatePowerState();
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool{
		if(!parent::onBreak($item, $player, $returnedItems)){
			return false;
		}
		// Normal neighbour updates miss the diagonal connection at a slope.
		foreach($this->getCurrentShapeConnections() as $connection){
			$next = $this->connectedRail($connection & ~RailConnectionInfo::FLAG_ASCEND);
			if($next !== null && $next->position->y !== $this->position->y){
				$next->recalculatePowerState();
			}
		}
		return true;
	}

	private function connectedRail(int $side) : ?self{
		$next = $this->getSide($side);
		$opposite = Facing::opposite($side);
		if(in_array($side | RailConnectionInfo::FLAG_ASCEND, $this->getCurrentShapeConnections(), true)){
			$next = $next->getSide(Facing::UP);
		}elseif(!$next instanceof BaseRail){
			$next = $next->getSide(Facing::DOWN);
			$opposite |= RailConnectionInfo::FLAG_ASCEND;
		}
		return $next instanceof self && in_array($opposite, $next->getCurrentShapeConnections(), true) ? $next : null;
	}

	protected function onReceivePower(int $power) : void{
		// Only the nearest eight rails on either side can change. A second
		// source up to eight rails beyond them may still keep them powered.
		$rails = [0 => $this];
		$powered = [];
		$limit = $power > 0 ? self::RANGE : self::RANGE * 2;
		foreach($this->getCurrentShapeConnections() as $index => $connection){
			$side = $connection & ~RailConnectionInfo::FLAG_ASCEND;
			$sign = $index === 0 ? -1 : 1;
			$rail = $this;
			for($distance = 1; $distance <= $limit; ++$distance){
				$rail = $rail->connectedRail($side);
				if($rail === null){
					break;
				}
				$offset = $distance * $sign;
				if($distance <= self::RANGE){
					$rails[$offset] = $rail;
				}
				if($power === 0 && $rail->getInputPower() > 0){
					for($i = $offset - self::RANGE; $i <= $offset + self::RANGE; ++$i){
						$powered[$i] = true;
					}
					if($distance >= self::RANGE){
						break;
					}
				}
			}
		}
		foreach($rails as $offset => $rail){
			$active = $power > 0 || isset($powered[$offset]);
			if($rail->isPowered() !== $active){
				$rail->position->world->setBlock($rail->position, $rail->setPowered($active));
			}
		}
	}
}
