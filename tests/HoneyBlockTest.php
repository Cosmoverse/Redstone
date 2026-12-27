<?php

declare(strict_types=1);

namespace redstone\test;

use Golem\TestCase;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use redstone\vanilla\ExtraVanillaBlocks;

final class HoneyBlockTest extends TestCase{

	public function testHoneyBlockAndItemRoundTrip() : void{
		$block = ExtraVanillaBlocks::HONEY_BLOCK();
		$state = GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId());
		$this->assertSame(BlockTypeNames::HONEY_BLOCK, $state->getName());
		$this->assertSame($block->getStateId(), GlobalBlockStateHandlers::getDeserializer()->deserialize($state));

		$item = $this->item("honey_block");
		$this->assertSame($block->getTypeId(), $item->getBlock()->getTypeId());
		$saved = GlobalItemDataHandlers::getSerializer()->serializeType($item);
		$this->assertSame(BlockTypeNames::HONEY_BLOCK, $saved->getName());
		$this->assertSame($item->getTypeId(), GlobalItemDataHandlers::getDeserializer()->deserializeType($saved)->getTypeId());
	}
}
