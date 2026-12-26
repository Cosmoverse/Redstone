<?php

declare(strict_types=1);

namespace redstone\test;

use Generator;
use Golem\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\LeverFacing;
use pocketmine\entity\object\ItemEntity;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;
use pocketmine\world\format\Chunk;
use redstone\vanilla\ExtraVanillaBlocks;
use redstone\world\RedstoneWorldManager;

final class PowerPropagationTest extends TestCase{

	private function loadChunks(World $world, int $radius) : void{
		for($x = -$radius >> Chunk::COORD_BIT_SIZE; $x <= $radius >> Chunk::COORD_BIT_SIZE; ++$x){
			for($z = -$radius >> Chunk::COORD_BIT_SIZE; $z <= $radius >> Chunk::COORD_BIT_SIZE; ++$z){
				$world->setChunk($x, $z, new Chunk([], true));
			}
		}
	}

	private function toggleLever(World $world, int $x, int $y, int $z) : void{
		$returned = [];
		$world->getBlockAt($x, $y, $z)->onInteract(VanillaItems::AIR(), Facing::UP, Vector3::zero(), null, $returned);
	}

	/** @param list<ItemEntity> $entities */
	private function setPlateEntities(World $world, int $x, int $y, int $z, array &$entities, int $count) : void{
		while(count($entities) < $count){
			$entity = $world->dropItem(new Vector3($x + 0.5, $y + 0.05, $z + 0.5), VanillaItems::COAL(), Vector3::zero(), 200);
			$this->assertNotNull($entity);
			$entities[] = $entity;
		}
		while(count($entities) > $count){
			array_pop($entities)->close();
		}
		$world->getBlockAt($x, $y, $z)->onScheduledUpdate();
	}

	public function testLeverPowersDustAroundItsSupport() : void{
		$world = $this->freshWorld();
		$this->loadChunks($world, 17);
		$y = 64;
		for($x = -15; $x <= 15; ++$x){
			for($z = -15; $z <= 15; ++$z){
				$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
				$world->setBlockAt($x, $y, $z, $x === 0 && $z === 0 ? VanillaBlocks::STONE() : ExtraVanillaBlocks::REDSTONE_WIRE(), false);
			}
		}
		$world->setBlockAt(0, $y + 1, 0, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);

		foreach([true, false] as $on){
			$this->toggleLever($world, 0, $y + 1, 0);
			for($x = -15; $x <= 15; ++$x){
				for($z = -15; $z <= 15; ++$z){
					if($x !== 0 || $z !== 0){
						$this->assertSame($on ? max(16 - abs($x) - abs($z), 0) : 0, $world->getBlockAt($x, $y, $z)->getPowerLevel(), "dust at {$x}, {$z}");
					}
				}
			}
		}
	}

	public function testWeightedPlatesPreserveSignalStrength() : void{
		$world = $this->freshWorld();
		$this->loadChunks($world, 18);
		$y = 64;
		foreach([
			[ExtraVanillaBlocks::WEIGHTED_PRESSURE_PLATE_LIGHT(), [[1, 1], [4, 4], [16, 15], [3, 3], [0, 0]], -3],
			[ExtraVanillaBlocks::WEIGHTED_PRESSURE_PLATE_HEAVY(), [[1, 1], [11, 2], [141, 15], [21, 3], [0, 0]], 3]
		] as [$plate, $steps, $z]){
			$world->setBlockAt(0, $y - 1, $z, VanillaBlocks::STONE(), false);
			$world->setBlockAt(0, $y, $z, $plate, false);
			for($x = 1; $x <= 15; ++$x){
				$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
				$world->setBlockAt($x, $y, $z, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
				$world->setBlockAt(-$x, $y - 2, $z, VanillaBlocks::STONE(), false);
				$world->setBlockAt(-$x, $y - 1, $z, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
			}

			$entities = [];
			foreach($steps as [$count, $strength]){
				$this->setPlateEntities($world, 0, $y, $z, $entities, $count);
				$actual = $world->getBlockAt(0, $y, $z);
				$this->assertSame($strength, $actual->getOutputSignalStrength());
				$this->assertSame($strength, $actual->getPowerLevel());
				for($x = 1; $x <= 15; ++$x){
					$expected = max($strength - $x + 1, 0);
					$this->assertSame($expected, $world->getBlockAt($x, $y, $z)->getPowerLevel());
					$this->assertSame($expected, $world->getBlockAt(-$x, $y - 1, $z)->getPowerLevel());
				}
			}
		}
	}

	public function testComparatorReadsStrongestSourceThroughBlock() : Generator{
		$world = $this->freshWorld();
		$this->loadChunks($world, 4);
		$y = 64;
		foreach([-2, -1, 0, 1] as $x){
			$world->setBlockAt($x, $y - 1, 0, VanillaBlocks::STONE(), false);
		}
		$world->setBlockAt(0, $y, 0, VanillaBlocks::STONE(), false);
		$world->setBlockAt(0, $y + 1, 0, ExtraVanillaBlocks::WEIGHTED_PRESSURE_PLATE_LIGHT(), false);
		$world->setBlockAt(-2, $y, 0, ExtraVanillaBlocks::REDSTONE(), false);
		$world->setBlockAt(-1, $y, 0, ExtraVanillaBlocks::REDSTONE_COMPARATOR()->setFacing(Facing::WEST), false);
		$world->setBlockAt(1, $y, 0, ExtraVanillaBlocks::REDSTONE_COMPARATOR()->setFacing(Facing::WEST), false);
		$world->getBlockAt(-1, $y, 0)->onNearbyBlockChange();
		yield $this->wait(4);
		$this->assertSame(15, $world->getBlockAt(-1, $y, 0)->getPowerLevel());

		$entities = [];
		$this->setPlateEntities($world, 0, $y + 1, 0, $entities, 1);
		yield $this->wait(4);
		$this->assertSame(1, $world->getBlockAt(0, $y + 1, 0)->getPowerLevel());
		$this->assertSame(15, $world->getBlockAt(1, $y, 0)->getPowerLevel());
		$this->setPlateEntities($world, 0, $y + 1, 0, $entities, 0);
	}

	public function testOverlappingWeightedSourcesChangeStrength() : void{
		$world = $this->freshWorld();
		$this->loadChunks($world, 22);
		$y = 64;
		for($x = -20; $x <= 20; ++$x){
			for($z = -15; $z <= 15; ++$z){
				$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
				if(($x === -5 || $x === 5) && $z === 0){
					$world->setBlockAt($x, $y, $z, VanillaBlocks::STONE(), false);
					$world->setBlockAt($x, $y + 1, $z, ExtraVanillaBlocks::WEIGHTED_PRESSURE_PLATE_LIGHT(), false);
				}else{
					$world->setBlockAt($x, $y, $z, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
				}
			}
		}

		$entities = [-5 => [], 5 => []];
		foreach([[-5, 1], [-5, 15], [5, 4], [-5, 2], [5, 15], [-5, 0], [5, 1], [5, 0]] as [$source, $count]){
			$this->setPlateEntities($world, $source, $y + 1, 0, $entities[$source], $count);
			for($x = -20; $x <= 20; ++$x){
				for($z = -15; $z <= 15; ++$z){
					if(($x === -5 || $x === 5) && $z === 0){
						continue;
					}
					// Dust must detour around the other plate's supporting block.
					$distance_a = abs($x + 5) + abs($z) + ($z === 0 && $x > 5 ? 2 : 0);
					$distance_b = abs($x - 5) + abs($z) + ($z === 0 && $x < -5 ? 2 : 0);
					$expected = max(count($entities[-5]) + 1 - $distance_a, count($entities[5]) + 1 - $distance_b, 0);
					$this->assertSame($expected, $world->getBlockAt($x, $y, $z)->getPowerLevel(), "dust at {$x}, {$z}");
				}
			}
		}
	}

	public function testDistantWeakSourceDoesNotDelayLampDeactivation() : void{
		$world = $this->freshWorld();
		$this->loadChunks($world, 16);
		$y = 64;
		for($x = 0; $x <= 13; ++$x){
			$world->setBlockAt($x, $y - 1, 0, VanillaBlocks::STONE(), false);
		}
		$world->setBlockAt(0, $y, 0, ExtraVanillaBlocks::WEIGHTED_PRESSURE_PLATE_LIGHT(), false);
		for($x = 1; $x <= 11; ++$x){
			$world->setBlockAt($x, $y, 0, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
		}
		$world->setBlockAt(12, $y, 0, ExtraVanillaBlocks::REDSTONE_LAMP(), false);
		$world->setBlockAt(13, $y, 0, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::EAST), false);
		$redstone_world = RedstoneWorldManager::$any->get($world);
		$this->toggleLever($world, 13, $y, 0);
		$this->assertTrue($world->getBlockAt(12, $y, 0)->isPowered());

		$this->toggleLever($world, 13, $y, 0);
		$redstone_world->tick();
		$entities = [];
		$this->setPlateEntities($world, 0, $y, 0, $entities, 1);
		$redstone_world->tick();
		$redstone_world->tick();
		$this->assertTrue($world->getBlockAt(12, $y, 0)->isPowered());
		$redstone_world->tick();
		$this->assertFalse($world->getBlockAt(12, $y, 0)->isPowered());
		$this->setPlateEntities($world, 0, $y, 0, $entities, 0);
	}
}
