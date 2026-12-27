<?php

declare(strict_types=1);

namespace redstone\block;

use Generator;
use pocketmine\block\Block;
use pocketmine\block\Flowable;
use pocketmine\block\Glowstone;
use pocketmine\block\RedstoneRepeater as VanillaRedstoneRepeater;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\item\Item;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;
use redstone\block\power\PowerSource;
use redstone\block\power\ToggleablePowerSource;
use redstone\block\power\Transmittable;
use redstone\block\power\Waitable;
use redstone\block\utils\HelperUtils;
use redstone\block\utils\RedstoneRepeaterBlockData;
use redstone\world\RedstoneWorld;
use redstone\world\RedstoneWorldManager;
use function assert;

class RedstoneRepeater extends VanillaRedstoneRepeater implements ToggleablePowerSource, Transmittable, Waitable{
	use OptimizedBlockTrait;

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool{
		if($this->canBePlacedUpon(HelperUtils::getBlockAtSide($blockReplace->position, Facing::DOWN))){
			if($player !== null){
				$this->facing = Facing::opposite($player->getHorizontalFacing());
			}

			return Flowable::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
		}

		return false;
	}

	private function canBePlacedUpon(Block $block) : bool{
		return !$block->isTransparent() || ($block instanceof Slab && $block->getSlabType() === SlabType::TOP) || $block instanceof Glowstone;
	}

	public function getPowerLevel() : int{
		return $this->powered ? 15 : 0;
	}

	public function getOutputPowerLevel() : int{
		return $this->getPowerLevel();
	}

	public function canPower(int $side) : bool{
		return $side === Facing::opposite($this->facing);
	}

	public function canStronglyPower(int $side) : bool{
		return $this->canPower($side);
	}

	public function switch(bool $state) : void{
		if($state !== $this->powered){
			$this->position->world->setBlockAt($this->position->x, $this->position->y, $this->position->z, $this->setPowered($state), false);
		}
	}

	public function onNearbyBlockChange() : void{
		if(!$this->canBePlacedUpon(HelperUtils::getBlockAtSide($this->position, Facing::DOWN))){
			$this->position->world->useBreakOn($this->position);
			return;
		}

		$world = RedstoneWorldManager::$any->get($this->position->world);
		$side = Facing::axis($this->facing) === Axis::Z ? Facing::EAST : Facing::NORTH;
		$this->updateLock($world, $this->isLockedFromSide($side) || $this->isLockedFromSide(Facing::opposite($side)));
		if($this->locked || $world->getExtraDataAt($this->position->x, $this->position->y, $this->position->z) instanceof RedstoneRepeaterBlockData){
			return;
		}
		$this->schedulePowerRecalculation($world);
	}

	private function isLockedFromSide(int $side) : bool{
		$block = HelperUtils::getBlockAtSide($this->position, $side);
		return $block instanceof self && $block->powered && $block->facing === $side;
	}

	private function updateLock(RedstoneWorld $world, bool $locked) : void{
		if($locked === $this->locked){
			return;
		}
		$world->world->setBlockAt($this->position->x, $this->position->y, $this->position->z, $this->setLocked($locked), false);
		if(!$locked){ // input may have changed while repeater was locked
			$this->schedulePowerRecalculation($world);
		}
	}

	private function schedulePowerRecalculation(RedstoneWorld $world) : void{
		if(($this->recalculatePower($world) > 0) === $this->powered){
			$world->removeExtraDataAt($this->position->x, $this->position->y, $this->position->z);
			return;
		}
		$world->setExtraDataAt($this->position->x, $this->position->y, $this->position->z, new RedstoneRepeaterBlockData(RedstoneRepeaterBlockData::OPERATION_SWITCH_RECALCULATE));
		$world->scheduleWaitableUpdate($this, RedstoneWorld::redstoneTicks($this->delay), override: true);
	}

	public function power(PowerSource $source) : void{
		assert($source instanceof Block);
		$world = RedstoneWorldManager::$any->get($this->position->world);
		if($source instanceof self && Facing::axis($source->facing) !== Facing::axis($this->facing)){
			[$dx, , $dz] = Facing::OFFSET[$source->facing];
			if($source->position->x === $this->position->x + $dx && $source->position->y === $this->position->y && $source->position->z === $this->position->z + $dz){
				if($source->powered){
					$this->updateLock($world, true);
				}elseif($this->locked){
					$this->updateLock($world, $this->isLockedFromSide(Facing::opposite($source->facing)));
				}
				return;
			}
		}
		if($this->locked){
			return;
		}
		if($world->getExtraDataAt($this->position->x, $this->position->y, $this->position->z) instanceof RedstoneRepeaterBlockData){
			$world->scheduleWaitableUpdate($this, RedstoneWorld::redstoneTicks($this->delay)); // corner case. override=false is important
			return;
		}
		$powered = $this->recalculatePower($world) > 0;
		if($powered === $this->powered){
			return;
		}
		$world->setExtraDataAt($this->position->x, $this->position->y, $this->position->z, new RedstoneRepeaterBlockData($powered ? RedstoneRepeaterBlockData::OPERATION_SWITCH_ON : RedstoneRepeaterBlockData::OPERATION_SWITCH_RECALCULATE));
		$world->scheduleWaitableUpdate($this, RedstoneWorld::redstoneTicks($this->delay), override: true);
	}

	private function recalculatePower(RedstoneWorld $world) : int{
		$behind = HelperUtils::getBlockAtSide($this->position, $this->facing); // uh facing = the block behind repeater apparently?
		return (($behind instanceof RedstoneWire && $behind->getPowerLevel() > 0) || $world->isStronglyPowered($behind, $opposite_side = Facing::opposite($this->facing), $opposite_side)) ? 15 : 0;
	}

	public function onRedstoneTickReceive() : void{
		$world = RedstoneWorldManager::$any->get($this->position->world);
		$extra_data = $world->getExtraDataAt($this->position->x, $this->position->y, $this->position->z);
		if(!($extra_data instanceof RedstoneRepeaterBlockData)){
			return;
		}
		$this->runRepeaterState($world, $extra_data->operation);
	}

	/**
	 * @param RedstoneWorld $world
	 * @param RedstoneRepeaterBlockData::OPERATION_*|null $state
	 */
	public function runRepeaterState(RedstoneWorld $world, ?int $state) : void{
		if($this->locked){
			return;
		}
		$extra_data = $world->getExtraDataAt($this->position->x, $this->position->y, $this->position->z);
		if(!($extra_data instanceof RedstoneRepeaterBlockData)){
			return;
		}
		while(true){
			if($state === RedstoneRepeaterBlockData::OPERATION_SWITCH_ON){
				if(!$this->powered){
					$this->switch(true);
					$state = RedstoneRepeaterBlockData::OPERATION_DISTRIBUTE;
				}else{
					$state = null;
				}
			}elseif($state === RedstoneRepeaterBlockData::OPERATION_DISTRIBUTE){
				if(($this->recalculatePower($world) > 0) !== $this->powered){
					$extra_data->operation = RedstoneRepeaterBlockData::OPERATION_SWITCH_RECALCULATE;
					$world->scheduleWaitableUpdate($this, RedstoneWorld::redstoneTicks($this->delay));
				}else{
					$world->removeExtraDataAt($this->position->x, $this->position->y, $this->position->z);
				}
				$facing = HelperUtils::getBlockAtSide($this->position, Facing::opposite($this->facing));
				if($facing instanceof Transmittable){
					$facing->power($this);
				}
				foreach($this->getSupportingBlocks() as $block){
					$block->power($this);
				}
				break;
			}elseif($state === RedstoneRepeaterBlockData::OPERATION_SWITCH_RECALCULATE){
				$powered = $this->recalculatePower($world) > 0;
				if($powered === $this->powered){
					$state = null;
				}else{
					$this->switch($powered);
					$state = RedstoneRepeaterBlockData::OPERATION_DISTRIBUTE;
				}
			}elseif($state === null){
				$world->removeExtraDataAt($this->position->x, $this->position->y, $this->position->z);
				break;
			}
		}
	}

	/**
	 * @return Generator<Transmittable>
	 */
	public function getSupportingBlocks() : Generator{
		$facing = HelperUtils::getBlockAtSide($this->position, Facing::opposite($this->facing));
		if($facing instanceof self){
			return; // TODO: Generify this - blocks such as torches stop further flow of current as well ([repeater][torch][lamp] won't make [lamp] block light)
		}
		foreach(Facing::ALL as $face){
			if($face !== $this->facing){
				$block = HelperUtils::getBlockAtSide($facing->position, $face);
				if($block instanceof Transmittable){
					yield $block;
				}
			}
		}
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool{
		if($this->powered){
			$this->switch(false);
			RedstoneWorldManager::$any->get($this->position->world)->removeExtraDataAt($this->position->x, $this->position->y, $this->position->z);
			$facing = HelperUtils::getBlockAtSide($this->position, Facing::opposite($this->facing));
			if($facing instanceof Transmittable){
				$facing->power($this);
			}
			foreach($this->getSupportingBlocks() as $block){
				$block->power($this);
			}
		}
		return parent::onBreak($item, $player, $returnedItems);
	}
}