<?php

declare(strict_types=1);

namespace redstone\test;

use Generator;
use Golem\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Facing;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\world\format\Chunk;
use redstone\block\RedstoneRepeater;
use redstone\vanilla\ExtraVanillaBlocks;

final class RepeaterTest extends TestCase{

	public function testRepeaterUnlocksAfterBothSideInputsTurnOff() : Generator{
		$world = $this->world();
		$world->setChunk(0, 0, new Chunk([], true));
		$x = 8;
		$y = 64;
		$z = 8;

		foreach([[$x, $z], [$x + 1, $z], [$x - 1, $z]] as [$block_x, $block_z]){
			$world->setBlockAt($block_x, $y - 1, $block_z, VanillaBlocks::STONE());
		}
		$world->setBlockAt($x, $y, $z, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::NORTH));
		$world->setBlockAt($x + 1, $y, $z, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::EAST));
		$world->setBlockAt($x - 1, $y, $z, ExtraVanillaBlocks::REDSTONE_REPEATER()->setFacing(Facing::WEST));

		$target = static fn() : RedstoneRepeater => $world->getBlockAt($x, $y, $z);

		$world->setBlockAt($x + 2, $y, $z, ExtraVanillaBlocks::REDSTONE());
		yield $this->waitUntil(fn() => $target()->isLocked(), description: "east repeater locks target");

		$world->setBlockAt($x - 2, $y, $z, ExtraVanillaBlocks::REDSTONE());
		$world->setBlockAt($x, $y, $z - 1, ExtraVanillaBlocks::REDSTONE());
		yield $this->wait(8);
		$this->assertTrue($target()->isLocked());
		$this->assertFalse($target()->isPowered());

		$world->setBlockAt($x + 2, $y, $z, VanillaBlocks::AIR());
		yield $this->wait(8);
		$this->assertTrue($target()->isLocked());
		$this->assertFalse($target()->isPowered());

		$world->setBlockAt($x - 2, $y, $z, VanillaBlocks::AIR());
		yield $this->waitUntil(fn() => $target()->isPowered(), description: "unlocked repeater applies rear input");
		$this->assertFalse($target()->isLocked());

		$translator = TypeConverter::getInstance()->getBlockTranslator();
		$this->assertNotSame(
			$translator->internalIdToNetworkId($target()->getStateId()),
			$translator->internalIdToNetworkId((clone $target())->setLocked(true)->getStateId())
		);
	}
}
