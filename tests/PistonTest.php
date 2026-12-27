<?php

declare(strict_types=1);

namespace redstone\test;

use Golem\TestCase;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\math\Facing;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use redstone\block\HoneyBlock;
use redstone\block\Piston;
use redstone\event\PistonPullBlockEvent;
use redstone\vanilla\ExtraVanillaBlocks;
use ReflectionMethod;

final class PistonTest extends TestCase{

	private function fixture(bool $extended = false) : World{
		$world = $this->freshWorld();
		$world->setChunk(0, 0, new Chunk([], true));
		$piston = ExtraVanillaBlocks::STICKY_PISTON()->setFacing(Facing::WEST);
		if($extended){
			$piston->setState(Piston::STATE_CONTRACT_IDLE);
		}
		$world->setBlockAt(8, 64, 8, $piston, false);
		return $world;
	}

	private function move(World $world, string $method) : bool{
		return (new ReflectionMethod(Piston::class, $method))->invoke($world->getBlockAt(8, 64, 8));
	}

	private function assertType(World $world, Block $block, int $x, int $y, int $z) : void{
		$this->assertSame($block->getTypeId(), $world->getBlockAt($x, $y, $z)->getTypeId(), "block at {$x}, {$y}, {$z}");
	}

	private function assertAdhesionRules(Block $sticky) : void{
		$world = $this->fixture();
		$world->setBlockAt(9, 64, 8, $sticky, false);
		$world->setBlockAt(9, 64, 7, VanillaBlocks::GLAZED_TERRACOTTA(), false);
		$world->setBlockAt(9, 64, 9, VanillaBlocks::OBSIDIAN(), false);
		$world->setBlockAt(9, 65, 8, VanillaBlocks::STONE(), false);
		$this->assertTrue($this->move($world, "pushBlocks"));
		$this->assertType($world, $sticky, 10, 64, 8);
		$this->assertType($world, VanillaBlocks::STONE(), 10, 65, 8);
		$this->assertType($world, VanillaBlocks::GLAZED_TERRACOTTA(), 9, 64, 7);
		$this->assertType($world, VanillaBlocks::OBSIDIAN(), 9, 64, 9);
		$this->assertType($world, VanillaBlocks::AIR(), 10, 64, 7);
		$this->assertType($world, VanillaBlocks::AIR(), 10, 64, 9);
	}

	public function testSlimeDoesNotDragGlazedTerracottaOrObsidian() : void{
		$this->assertAdhesionRules(VanillaBlocks::SLIME());
	}

	public function testHoneyDoesNotDragGlazedTerracottaOrObsidian() : void{
		if(!class_exists(HoneyBlock::class)){
			$this->skip("Requires honey block registration");
		}
		$this->assertAdhesionRules(ExtraVanillaBlocks::HONEY_BLOCK());
	}

	public function testObsidianBlocksDirectPush() : void{
		$world = $this->fixture();
		$world->setBlockAt(9, 64, 8, VanillaBlocks::OBSIDIAN(), false);
		$this->assertFalse($this->move($world, "pushBlocks"));
		$this->assertType($world, VanillaBlocks::OBSIDIAN(), 9, 64, 8);
		$this->assertType($world, VanillaBlocks::AIR(), 10, 64, 8);
	}

	public function testGlazedTerracottaCanBePushedDirectly() : void{
		$world = $this->fixture();
		$world->setBlockAt(9, 64, 8, VanillaBlocks::GLAZED_TERRACOTTA(), false);
		$this->assertTrue($this->move($world, "pushBlocks"));
		$this->assertType($world, VanillaBlocks::GLAZED_TERRACOTTA(), 10, 64, 8);
	}

	public function testGlazedTerracottaCannotBePulledDirectly() : void{
		$world = $this->fixture(true);
		$world->setBlockAt(10, 64, 8, VanillaBlocks::GLAZED_TERRACOTTA(), false);
		$this->assertFalse($this->move($world, "pullBlocks"));
		$this->assertType($world, VanillaBlocks::GLAZED_TERRACOTTA(), 10, 64, 8);
		$this->assertType($world, ExtraVanillaBlocks::PISTON_ARM_BLOCK(), 9, 64, 8);
	}

	public function testUncancelledRejectedPullDoesNotReportSuccess() : void{
		$world = $this->fixture(true);
		$called = 0;
		$listener = $this->server()->getPluginManager()->registerEvent(
			PistonPullBlockEvent::class,
			static function(PistonPullBlockEvent $event) use (&$called) : void{
				if($event->isCancelled()){
					++$called;
					$event->uncancel();
				}
			},
			EventPriority::NORMAL,
			$this->plugin(),
			true
		);
		try{
			foreach([VanillaBlocks::OBSIDIAN(), VanillaBlocks::AIR()] as $block){
				$world->setBlockAt(10, 64, 8, $block, false);
				$this->assertFalse($this->move($world, "pullBlocks"));
				$this->assertType($world, $block, 10, 64, 8);
				$this->assertType($world, ExtraVanillaBlocks::PISTON_ARM_BLOCK(), 9, 64, 8);
			}
			$this->assertSame(2, $called);
		}finally{
			HandlerListManager::global()->unregisterAll($listener);
		}
	}

	public function testValidStickyPullStillMovesBlocks() : void{
		$world = $this->fixture(true);
		$world->setBlockAt(10, 64, 8, VanillaBlocks::SLIME(), false);
		$world->setBlockAt(10, 64, 9, VanillaBlocks::STONE(), false);
		$this->assertTrue($this->move($world, "pullBlocks"));
		$this->assertType($world, VanillaBlocks::SLIME(), 9, 64, 8);
		$this->assertType($world, VanillaBlocks::STONE(), 9, 64, 9);
		$this->assertType($world, VanillaBlocks::AIR(), 10, 64, 8);
		$this->assertType($world, VanillaBlocks::AIR(), 10, 64, 9);
	}
}
