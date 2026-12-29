<?php

declare(strict_types=1);

namespace redstone\test;

use Generator;
use Golem\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\LeverFacing;
use pocketmine\data\bedrock\block\BlockLegacyMetadata as Shape;
use pocketmine\data\bedrock\block\BlockTypeNames as Ids;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use redstone\block\DetectorRail;
use redstone\vanilla\ExtraVanillaBlocks as Blocks;

final class RailPowerTest extends TestCase{

	private function track() : World{
		$world = $this->freshWorld();
		$world->setChunk(0, 0, new Chunk([], true));
		for($x = 0; $x < 16; ++$x){
			for($z = 1; $z <= 4; ++$z){
				$world->setBlockAt($x, 63, $z, VanillaBlocks::STONE(), false);
			}
		}
		return $world;
	}

	private function toggle(World $world, int $x, int $z) : void{
		$world->getBlockAt($x, 64, $z)->onInteract(VanillaItems::AIR(), Facing::UP, Vector3::zero());
	}

	public function testRailStatesAndItemsRoundTrip() : void{
		foreach([
			["powered_rail", Ids::GOLDEN_RAIL, Blocks::POWERED_RAIL()],
			["activator_rail", Ids::ACTIVATOR_RAIL, Blocks::ACTIVATOR_RAIL()],
			["detector_rail", Ids::DETECTOR_RAIL, Blocks::DETECTOR_RAIL()]
		] as [$name, $id, $rail]){
			$item = $this->item($name);
			$this->assertSame($rail->getTypeId(), $item->getBlock()->getTypeId());
			$saved = GlobalItemDataHandlers::getSerializer()->serializeType($item);
			$this->assertSame($id, $saved->getName());
			$this->assertSame($item->getTypeId(), GlobalItemDataHandlers::getDeserializer()->deserializeType($saved)->getTypeId());
			foreach([false, true] as $active){
				$rail instanceof DetectorRail ? $rail->setActivated($active) : $rail->setPowered($active);
				for($shape = 0; $shape <= 5; ++$shape){
					$state_id = $rail->setShape($shape)->getStateId();
					$state = GlobalBlockStateHandlers::getSerializer()->serialize($state_id);
					$this->assertSame($id, $state->getName());
					$this->assertSame($state_id, GlobalBlockStateHandlers::getDeserializer()->deserialize($state));
				}
			}
		}
	}

	public function testRangeAndOverlappingSources() : void{
		foreach([Blocks::POWERED_RAIL(), Blocks::ACTIVATOR_RAIL()] as $rail){
			$world = $this->track();
			for($x = 0; $x < 16; ++$x){
				$world->setBlockAt($x, 64, 2, $rail->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
			}
			foreach([1, 14] as $x){
				$world->setBlockAt($x, 64, 3, Blocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
			}
			foreach([[1, 0, 9], [14, 0, 15], [1, 6, 15], [14, 0, -1]] as [$lever, $first, $last]){
				$this->toggle($world, $lever, 3);
				for($x = 0; $x < 16; ++$x){
					$this->assertSame($first <= $x && $x <= $last, $world->getBlockAt($x, 64, 2)->isPowered(), "rail at {$x}");
				}
			}
		}
	}

	public function testDustPowersOnlyConnectedRailsOfSameType() : void{
		$world = $this->track();
		$world->setBlockAt(4, 64, 4, Blocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$world->setBlockAt(4, 64, 3, Blocks::REDSTONE_WIRE(), false);
		$world->setBlockAt(4, 64, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
		$world->setBlockAt(3, 64, 2, Blocks::ACTIVATOR_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
		$world->setBlockAt(5, 64, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_STRAIGHT_NORTH_SOUTH), false);
		foreach([true, false] as $on){
			$this->toggle($world, 4, 4);
			$this->assertSame($on, $world->getBlockAt(4, 64, 2)->isPowered());
			$this->assertFalse($world->getBlockAt(3, 64, 2)->isPowered());
			$this->assertFalse($world->getBlockAt(5, 64, 2)->isPowered());
		}
	}

	public function testPowerTravelsUpAndDownSlopes() : void{
		$world = $this->track();
		$world->setBlockAt(2, 64, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_ASCENDING_EAST), false);
		$world->setBlockAt(3, 64, 2, VanillaBlocks::STONE(), false);
		$world->setBlockAt(3, 65, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
		foreach([[2, 64], [3, 65]] as [$x, $y]){
			$world->setBlockAt($x, $y - 1, 3, VanillaBlocks::STONE(), false);
			$world->setBlockAt($x, $y, 3, Blocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
			foreach([true, false] as $on){
				$world->getBlockAt($x, $y, 3)->onInteract(VanillaItems::AIR(), Facing::UP, Vector3::zero());
				$this->assertSame($on, $world->getBlockAt(2, 64, 2)->isPowered());
				$this->assertSame($on, $world->getBlockAt(3, 65, 2)->isPowered());
			}
		}
	}

	public function testBreakingSlopeDisconnectsUpperTrack() : void{
		$world = $this->track();
		$world->setBlockAt(2, 64, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_ASCENDING_EAST), false);
		$world->setBlockAt(3, 64, 2, VanillaBlocks::STONE(), false);
		$world->setBlockAt(3, 65, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
		$world->setBlockAt(2, 64, 3, Blocks::LEVER()->setFacing(LeverFacing::UP_AXIS_X), false);
		$this->toggle($world, 2, 3);
		$this->assertTrue($world->getBlockAt(3, 65, 2)->isPowered());
		$world->getBlockAt(2, 64, 2)->onBreak(VanillaItems::AIR());
		$this->assertFalse($world->getBlockAt(3, 65, 2)->isPowered());
	}

	public function testPlacementConnectsRailsAndPreservesSupportChecks() : Generator{
		$world = $this->track();
		$world->setBlockAt(2, 64, 2, Blocks::REDSTONE(), false);
		$world->setBlockAt(4, 64, 2, Blocks::POWERED_RAIL(), false);
		$world->setBlockAt(3, 64, 2, Blocks::POWERED_RAIL());
		$world->getBlockAt(3, 64, 2)->onPostPlace();
		$this->assertSame(Shape::RAIL_STRAIGHT_EAST_WEST, $world->getBlockAt(3, 64, 2)->getShape());
		$this->assertTrue($world->getBlockAt(4, 64, 2)->isPowered());
		$world->setBlockAt(3, 63, 2, VanillaBlocks::AIR());
		yield $this->wait(2);
		$this->assertSame(VanillaBlocks::AIR()->getTypeId(), $world->getBlockAt(3, 64, 2)->getTypeId());
		$this->assertFalse($world->getBlockAt(4, 64, 2)->isPowered());
	}

	public function testDetectorDrivesWireAndRail() : Generator{
		$world = $this->track();
		$world->setBlockAt(4, 64, 3, Blocks::REDSTONE_WIRE(), false);
		$world->setBlockAt(4, 62, 2, Blocks::REDSTONE_LAMP(), false);
		$world->setBlockAt(5, 64, 2, Blocks::POWERED_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST), false);
		foreach([true, false] as $on){
			$world->setBlockAt(4, 64, 2, Blocks::DETECTOR_RAIL()->setShape(Shape::RAIL_STRAIGHT_EAST_WEST)->setActivated($on));
			yield $this->wait(2);
			$this->assertSame($on, $world->getBlockAt(4, 62, 2)->isPowered(), "lamp beneath the support");
			$this->assertSame($on ? 15 : 0, $world->getBlockAt(4, 64, 3)->getPowerLevel());
			$this->assertSame($on, $world->getBlockAt(5, 64, 2)->isPowered());
		}
	}
}
