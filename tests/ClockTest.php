<?php

declare(strict_types=1);

namespace redstone\test;

use Golem\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\LeverFacing;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;
use pocketmine\world\format\Chunk;
use redstone\vanilla\ExtraVanillaBlocks;
use redstone\world\RedstoneWorld;
use redstone\world\RedstoneWorldManager;

final class ClockTest extends TestCase{

	private function createTestWorld() : World{
		$world = $this->freshWorld();
		$world->setChunk(0, 0, new Chunk([], true));
		return $world;
	}

	private function tick(World $world, int $ticks) : void{
		$redstone_world = RedstoneWorldManager::$any->get($world);
		for($i = 0; $i < $ticks; ++$i){
			$redstone_world->tick();
		}
	}

	private function toggleLever(World $world, int $x, int $y, int $z) : void{
		$returned = [];
		$world->getBlockAt($x, $y, $z)->onInteract(VanillaItems::AIR(), Facing::UP, Vector3::zero(), null, $returned);
	}

	public function testRestartedTorchClockBurnsOutAgain() : void{
		$world = $this->createTestWorld();
		$y = 64;
		$world->setBlockAt(4, $y, 4, VanillaBlocks::STONE(), false);
		$world->setBlockAt(3, $y, 4, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::WEST), false);
		$world->setBlockAt(5, $y, 4, ExtraVanillaBlocks::REDSTONE_TORCH()->setFacing(Facing::EAST), false);
		$world->setBlockAt(7, $y - 1, 4, VanillaBlocks::STONE(), false);
		$world->setBlockAt(7, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST)->setDelay(1), false);
		foreach([[6, 4], [8, 4], [9, 4], [9, 5], [9, 6], [9, 7], [8, 7], [7, 7], [6, 7], [5, 7], [4, 7], [4, 6], [4, 5]] as [$x, $z]){
			$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
			$world->setBlockAt($x, $y, $z, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
		}

		$torch = static fn() : bool => $world->getBlockAt(5, $y, 4)->isLit();
		$world->getBlockAt(5, $y, 4)->onPostPlace();
		$this->tick($world, 100);
		$this->assertFalse($torch());

		$this->toggleLever($world, 3, $y, 4);
		$this->tick($world, 24);
		$this->toggleLever($world, 3, $y, 4);
		$relights = 0;
		$previous = $torch();
		for($i = 0; $i < 100; ++$i){
			$this->tick($world, 1);
			$lit = $torch();
			if($lit && !$previous){
				++$relights;
			}
			$previous = $lit;
		}
		$this->assertSame(7, $relights);
		$this->assertFalse($torch());
	}

	public function testRepeaterPreservesSelectedDelayAndShortPulse() : void{
		$world = $this->createTestWorld();
		$y = 64;
		for($delay = 1; $delay <= 4; ++$delay){
			$z = 2 * $delay;
			$world->setBlockAt(3, $y - 1, $z, VanillaBlocks::STONE(), false);
			$world->setBlockAt(4, $y - 1, $z, VanillaBlocks::STONE(), false);
			$world->setBlockAt(3, $y, $z, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
			$world->setBlockAt(4, $y, $z, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST)->setDelay($delay), false);
			$powered = static fn() : bool => $world->getBlockAt(4, $y, $z)->isPowered();
			$ticks = RedstoneWorld::redstoneTicks($delay);
			$this->toggleLever($world, 3, $y, $z);
			$this->tick($world, $ticks - 1);
			$this->assertFalse($powered());
			$this->tick($world, 1);
			$this->assertTrue($powered());
			$this->tick($world, 1);
			$this->toggleLever($world, 3, $y, $z);
			$this->tick($world, $ticks - 1);
			$this->assertTrue($powered());
			$this->tick($world, 1);
			$this->assertFalse($powered());

			$this->toggleLever($world, 3, $y, $z);
			$this->tick($world, 1);
			$this->toggleLever($world, 3, $y, $z);
			$this->tick($world, $ticks - 1);
			$this->assertTrue($powered());
			$this->tick($world, $ticks - 1);
			$this->assertTrue($powered());
			$this->tick($world, 1);
			$this->assertFalse($powered());
		}
	}

	public function testRepeaterIgnoresUnrelatedNeighbourUpdate() : void{
		$world = $this->createTestWorld();
		$y = 64;
		$world->setBlockAt(3, $y - 1, 4, VanillaBlocks::STONE(), false);
		$world->setBlockAt(4, $y - 1, 4, VanillaBlocks::STONE(), false);
		$world->setBlockAt(3, $y, 4, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$world->setBlockAt(4, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST)->setDelay(4), false);
		$world->setBlockAt(4, $y, 5, VanillaBlocks::STONE(), false);
		$world->getBlockAt(4, $y, 4)->onNearbyBlockChange();
		$this->tick($world, 1);
		$this->toggleLever($world, 3, $y, 4);
		$this->tick($world, 7);
		$this->assertFalse($world->getBlockAt(4, $y, 4)->isPowered());
		$this->tick($world, 1);
		$this->assertTrue($world->getBlockAt(4, $y, 4)->isPowered());
	}

	public function testRepeaterUnlockStartsNewDelay() : void{
		$world = $this->createTestWorld();
		$y = 64;
		foreach([[3, 4], [4, 4], [4, 5], [4, 6]] as [$x, $z]){
			$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
		}
		$world->setBlockAt(3, $y, 4, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$world->setBlockAt(4, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST)->setDelay(4), false);
		$world->setBlockAt(4, $y, 5, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::SOUTH)->setDelay(1), false);
		$world->setBlockAt(4, $y, 6, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);

		$this->toggleLever($world, 3, $y, 4);
		$this->tick($world, 1);
		$this->toggleLever($world, 4, $y, 6);
		$this->tick($world, 3);
		$this->assertTrue($world->getBlockAt(4, $y, 4)->isLocked());
		$this->toggleLever($world, 4, $y, 6);
		$this->tick($world, 2);
		$this->assertFalse($world->getBlockAt(4, $y, 4)->isLocked());
		$this->tick($world, 7);
		$this->assertFalse($world->getBlockAt(4, $y, 4)->isPowered());
		$this->tick($world, 1);
		$this->assertTrue($world->getBlockAt(4, $y, 4)->isPowered());
	}

	public function testRepeaterReadsOnlyPowerDirectedTowardsRear() : void{
		$world = $this->createTestWorld();
		$y = 64;
		foreach([[3, 3], [3, 4], [4, 4], [2, 4], [3, 5]] as [$x, $z]){
			$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
		}
		$world->setBlockAt(3, $y, 3, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_Z), false);
		$world->setBlockAt(3, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::NORTH), false);
		$world->setBlockAt(4, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST), false);
		$this->toggleLever($world, 3, $y, 3);
		$this->tick($world, 2);
		$this->assertTrue($world->getBlockAt(3, $y, 4)->isPowered());

		$world->getBlockAt(4, $y, 4)->onNearbyBlockChange();
		$this->tick($world, 2);
		$this->assertFalse($world->getBlockAt(4, $y, 4)->isPowered());

		$world->setBlockAt(3, $y, 3, VanillaBlocks::AIR(), false);
		$world->setBlockAt(3, $y, 4, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST), false);
		$world->setBlockAt(2, $y, 4, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$this->toggleLever($world, 2, $y, 4);
		$this->tick($world, 4);
		$this->assertTrue($world->getBlockAt(4, $y, 4)->isPowered());

		foreach([[7, 8], [8, 7], [8, 8], [8, 9], [9, 8]] as [$x, $z]){
			$world->setBlockAt($x, $y - 1, $z, VanillaBlocks::STONE(), false);
		}
		foreach([7, 8, 9] as $z){
			$world->setBlockAt(8, $y, $z, ExtraVanillaBlocks::REDSTONE_WIRE(), false);
		}
		$world->setBlockAt(7, $y, 8, ExtraVanillaBlocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$world->setBlockAt(9, $y, 8, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST), false);
		$this->toggleLever($world, 7, $y, 8);
		$this->tick($world, 2);
		$this->assertTrue($world->getBlockAt(9, $y, 8)->isPowered());
	}
}
