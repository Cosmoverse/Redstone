<?php

declare(strict_types=1);

namespace redstone\block;

use Generator;
use pocketmine\block\Block;
use pocketmine\block\Opaque;
use pocketmine\block\RedstoneWire as VanillaRedstoneWire;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use redstone\block\power\PowerSource;
use redstone\block\power\Transmittable;
use redstone\block\utils\HelperUtils;
use redstone\vanilla\ExtraVanillaItems;
use redstone\world\RedstoneWorldManager;
use function array_fill;
use function assert;
use function max;

class RedstoneWire extends VanillaRedstoneWire implements PowerSource, Transmittable{
	use OptimizedBlockTrait;

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null) : bool{
		return HelperUtils::getBlockAtSide($this->position, Facing::DOWN)->isSolid() && parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
	}

	public function onNearbyBlockChange() : void{
		if(!HelperUtils::getBlockAtSide($this->position, Facing::DOWN)->isSolid()){
			$this->position->world->useBreakOn($this->position);
			return;
		}
		$diff = $this->recalculateBestPower() - $this->signalStrength;
		if($diff !== 0){
			$this->updatePowerLevels([$this], $diff);
		}else{
			foreach($this->getRelyingHorizontalBlocks() as $block){
				if(!($block instanceof self)){
					$block->power($this);
				}
			}
		}
		parent::onNearbyBlockChange();
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool{
		$this->signalStrength = 0;
		if(parent::onBreak($item, $player, $returnedItems)){
			foreach($this->getRelyingBlocks() as $block){
				$block->power($this);
			}
			return true;
		}

		return false;
	}

	public function getPowerLevel() : int{
		return $this->signalStrength;
	}

	public function getOutputPowerLevel() : int{
		return max($this->signalStrength - 1, 0);
	}

	public function canStronglyPower(int $side) : bool{
		if($side === Facing::DOWN){
			return true;
		}

		if($side === Facing::UP){
			return false;
		}

		$above_transparent = HelperUtils::getBlockAtSide($this->position, Facing::UP)->isTransparent();
		foreach($side === Facing::NORTH || $side === Facing::SOUTH ? [Facing::WEST, Facing::EAST] : [Facing::NORTH, Facing::SOUTH] as $side2){
			$block = HelperUtils::getBlockAtSide($this->position, $side2);
			if($block instanceof PowerSource){
				return false;
			}

			if($above_transparent){
				$up = HelperUtils::getBlockAtSide($block->position, Facing::UP);
				if($up instanceof self){
					return false;
				}
			}

			if($block->isTransparent()){
				$down = HelperUtils::getBlockAtSide($block->position, Facing::DOWN);
				if($down instanceof self){
					return false;
				}
			}
		}

		return true;
	}

	private function collectBreadthFirst(array $blocks, int $max_distance) : array{
		$queue = [];
		foreach($blocks as $block){
			if($block instanceof self){
				if($block->signalStrength > $max_distance){
					$max_distance = $block->signalStrength;
				}
				$queue[] = [$block, 0];
			}
		}
		$queue_index = 0;
		$wires = [];
		$others = [];
		while(isset($queue[$queue_index])){
			[$wire, $distance] = $queue[$queue_index++];
			assert($wire instanceof self);
			if(isset($wires[$hash = World::blockHash($wire->position->x, $wire->position->y, $wire->position->z)])){
				continue;
			}
			$wires[$hash] = [$wire, $distance, count($wires)];
			$nearby = [];
			foreach($wire->getRelyingBlocks($nearby) as $neighbour){
				$hash2 = World::blockHash($neighbour->position->x, $neighbour->position->y, $neighbour->position->z);
				if($neighbour instanceof self){
					if($distance <= $max_distance && !isset($wires[$hash2])){
						$queue[] = [$neighbour, $distance + 1];
					}
				}elseif(isset($others[$hash2])){
					$others[$hash2][1][$hash] = $wire;
				}else{
					$others[$hash2] = [$neighbour, [$hash => $wire]];
				}
			}
			$wires[$hash][] = $nearby;
		}
		return [$wires, $others];
	}

	private function updatePowerLevels(array $blocks, int $diff, int $source_power = 0) : void{
		$power = $this->signalStrength + $diff;
		[$wires, $others] = $this->collectBreadthFirst($blocks, $power > $source_power ? $power : $source_power);
		$signals = [];
		$edges = array_fill(0, count($wires), []);
		$buckets = array_fill(0, 16, []);
		foreach($wires as [$wire, $distance, $index, $nearby]){
			$best = 0;
			foreach($wire->getPowerInputs($nearby) as $input){
				if($input instanceof self && isset($wires[$source_hash = World::blockHash($input->position->x, $input->position->y, $input->position->z)])){
					$edges[$wires[$source_hash][2]][] = $index;
				}else{
					$level = $input->getOutputPowerLevel();
					if($level > $best){
						$best = $level;
						if($best === 15){
							break;
						}
					}
				}
			}
			$signals[] = $best;
			if($best > 0){
				$buckets[$best][] = $index;
			}
		}
		for($level = 15; $level > 1; --$level){
			foreach($buckets[$level] as $index){
				if($signals[$index] !== $level){
					continue;
				}
				foreach($edges[$index] as $neighbour){
					if($signals[$neighbour] < $level - 1){
						$signals[$neighbour] = $level - 1;
						$buckets[$level - 1][] = $neighbour;
					}
				}
			}
		}
		foreach($wires as [$wire, $distance, $index]){
			if($wire->signalStrength !== $signals[$index]){
				$wire->signalStrength = $signals[$index];
				$wire->position->world->setBlockAt($wire->position->x, $wire->position->y, $wire->position->z, $wire, false);
			}
		}
		foreach($others as [$block, $power_list]){
			foreach($power_list as $entry){
				$block->power($entry);
			}
		}
	}

	public function power(PowerSource $source) : void{
		if($source->getOutputPowerLevel() !== $this->signalStrength){
			$blocks = [$this];
			foreach(Facing::ALL as $side){
				$block = $source->getSide($side);
				if($block->position->equals($this->position)){
					continue;
				}
				$blocks[] = $block;
				if(!($source instanceof self) && $block instanceof Opaque && $source->canStronglyPower($side)){
					foreach(Facing::ALL as $side2){
						$blocks[] = HelperUtils::getBlockAtSide($block->position, $side2);
					}
				}
			}
			$this->updatePowerLevels($blocks, $this->recalculateBestPower() - $this->signalStrength, $source->getOutputPowerLevel());
		}
	}

	public function canPower(int $side) : bool{
		return $side !== Facing::UP && ($side === Facing::DOWN || $this->canPowerHorizontalSide($side));
	}

	protected function canPowerHorizontalSide(int $horizontal_side) : bool{
		$above_transparent = HelperUtils::getBlockAtSide($this->position, Facing::UP)->isTransparent();
		$side_opposite = Facing::opposite($horizontal_side);
		foreach(Facing::HORIZONTAL as $side){
			if($side === $side_opposite){
				continue;
			}

			$block = HelperUtils::getBlockAtSide($this->position, $side);
			if($block instanceof self){
				return false;
			}

			if($above_transparent){
				$up = HelperUtils::getBlockAtSide($block->position, Facing::UP);
				if($up instanceof self){
					return false;
				}
			}

			if($block->isTransparent()){
				$down = HelperUtils::getBlockAtSide($block->position, Facing::DOWN);
				if($down instanceof self){
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * @return Generator<Transmittable>
	 */
	protected function getRelyingBlocks(?array &$nearby = null) : Generator{
		$down = HelperUtils::getBlockAtSide($this->position, Facing::DOWN);
		if($nearby !== null){
			$nearby["direct"][Facing::DOWN] = $down;
		}
		if($down instanceof Transmittable){
			yield $down;
		}

		foreach(Facing::ALL as $side){
			if($side !== Facing::UP){
				$block = HelperUtils::getBlockAtSide($down->position, $side);
				if($nearby !== null){
					$nearby["lower"][$side] = $block;
				}
				if($block instanceof Transmittable){
					yield $block;
				}
			}
		}

		yield from $this->getRelyingHorizontalBlocks($nearby);
	}

	/**
	 * @return Generator<Transmittable>
	 */
	protected function getRelyingHorizontalBlocks(?array &$nearby = null) : Generator{
		$blocks = [];
		foreach(Facing::HORIZONTAL as $side){
			$block = HelperUtils::getBlockAtSide($this->position, $side);
			if($block instanceof Transmittable){
				yield $block;
			}
			$blocks[$side] = $block;
		}
		$above = HelperUtils::getBlockAtSide($this->position, Facing::UP);
		$above_transparent = $above->isTransparent();
		if($nearby !== null){
			$nearby["direct"] += $blocks;
			$nearby["direct"][Facing::UP] = $above;
		}
		foreach($blocks as $side => $block){
			if($block instanceof Opaque && $this->canStronglyPower($side)){
				$side_opposite = Facing::opposite($side);
				foreach(Facing::ALL as $side2){
					if($side2 === $side_opposite){
						continue;
					}

					$block2 = $side2 === Facing::DOWN ? ($nearby["lower"][$side] ?? HelperUtils::getBlockAtSide($block->position, $side2)) : HelperUtils::getBlockAtSide($block->position, $side2);
					if($nearby !== null){
						$nearby["strong"][$side][$side2] = $block2;
						if($side2 === Facing::UP){
							$nearby["upper"][$side] = $block2;
						}
					}
					if($block2 instanceof Transmittable){
						yield $block2;
					}
				}
			}

			if($above_transparent){
				$up = $nearby["upper"][$side] ?? HelperUtils::getBlockAtSide($block->position, Facing::UP);
				if($nearby !== null){
					$nearby["upper"][$side] = $up;
				}
				if($up instanceof self){
					yield $up;
				}
			}

			if($block->isTransparent()){
				$down = $nearby["lower"][$side] ?? HelperUtils::getBlockAtSide($block->position, Facing::DOWN);
				if($down instanceof self){
					yield $down;
				}
			}
		}
	}

	/** @return Generator<PowerSource> */
	private function getPowerInputs(?array $nearby = null) : Generator{
		$world = RedstoneWorldManager::$any->get($this->position->world);
		$above = $nearby["direct"][Facing::UP] ?? HelperUtils::getBlockAtSide($this->position, Facing::UP);
		$below = $nearby["direct"][Facing::DOWN] ?? HelperUtils::getBlockAtSide($this->position, Facing::DOWN);
		foreach([Facing::DOWN => $above, Facing::UP => $below] as $opposite_side => $block){
			if(!($block instanceof PowerSource) && !($block instanceof Opaque)){
				continue;
			}
			foreach($world->getStronglyPoweringSources($block, $opposite_side, $opposite_side, $opposite_side === Facing::UP ? ($nearby["lower"] ?? null) : null) as $power_source){
				if(!($power_source instanceof self)){
					yield $power_source;
				}
			}
		}
		$above_transparent = $above->isTransparent();
		foreach(Facing::HORIZONTAL as $side){
			$block = $nearby["direct"][$side] ?? HelperUtils::getBlockAtSide($this->position, $side);
			if($block instanceof PowerSource){
				if($block instanceof self || $block->canPower(Facing::opposite($side))){
					yield $block;
				}
			}else{
				if($block instanceof Opaque){
					foreach($world->getStronglyPoweringSources($block, $opposite_side = Facing::opposite($side), $opposite_side, $nearby["strong"][$side] ?? null) as $power_source){
						if(!($power_source instanceof self)){
							yield $power_source;
						}
					}
				}
				if($above_transparent){
					$up = $nearby["upper"][$side] ?? HelperUtils::getBlockAtSide($block->position, Facing::UP);
					if($up instanceof self){
						yield $up;
					}
				}
				if($block->isTransparent()){
					$down = $nearby["lower"][$side] ?? HelperUtils::getBlockAtSide($block->position, Facing::DOWN);
					if($down instanceof self){
						yield $down;
					}
				}
			}
		}
	}

	protected function recalculateBestPower() : int{
		$best_power = 0;
		foreach($this->getPowerInputs() as $input){
			$power = $input->getOutputPowerLevel();
			if($power > $best_power){
				$best_power = $power;
				if($best_power === 15){
					break;
				}
			}
		}
		return $best_power;
	}

	public function asItem() : Item{
		return ExtraVanillaItems::REDSTONE_DUST();
	}
}