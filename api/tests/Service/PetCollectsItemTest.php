<?php
declare(strict_types=1);

/**
 * This file is part of the Poppy Seed Pets API.
 *
 * The Poppy Seed Pets API is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets API is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets API. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Service;

use App\Entity\Enchantment;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\ItemFood;
use App\Entity\ItemGroup;
use App\Entity\ItemTool;
use App\Entity\Merit;
use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\PetActivityLogItem;
use App\Entity\PetActivityLogTag;
use App\Entity\Spice;
use App\Entity\StatusEffect;
use App\Entity\User;
use App\Enum\LocationEnum;
use App\Enum\MeritEnum;
use App\Enum\StatusEffectEnum;
use App\Functions\PetActivityLogFactory;
use App\Model\PetCollectedItems;
use App\Model\ReceivedItem;
use App\Service\Clock;
use App\Service\HouseSimService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetActivity\EatingService;
use App\Service\ResponseService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: Every item a pet brings home goes through petCollectsEnhancedItem, which has a dozen interacting
 * special cases (tools, merits, status effects, hungry pets...). A mistake there silently gives or takes items.
 */
class PetCollectsItemTest extends InMemoryDatabaseTestCase
{
    private User $owner;
    private Pet $pet;
    private PetActivityLog $log;
    private Clock $clock;

    /** @var array<int, int> what to roll, by size of die; dice not listed here roll their maximum */
    private array $rolls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new Clock();
        $this->clock->now = new \DateTimeImmutable('2026-01-15');

        $this->owner = $this->createUser('Alice');
        $this->pet = $this->createPet('Apple', $this->owner);
        $this->pet->setFoodAndSafety(0, 0);

        $this->em->persist(new PetActivityLogTag('Eating', '', '000000'));
        $this->em->flush();
        $this->em->refresh($this->pet); // initializes relationships that Pet's constructor doesn't

        $this->log = PetActivityLogFactory::createReadLog($this->em, $this->pet, 'Apple did a thing.');
    }

    public function testOrdinaryItem(): void
    {
        $rock = $this->createItem('Rock');

        $received = $this->collect($rock);

        self::assertSame($rock, $received?->getItem());
        self::assertSame([ 'Rock' ], $this->getItemsAtHome());
        self::assertSame([ 'Rock' ], $this->getLoggedItems());
        self::assertSame('Apple did a thing.', $this->log->getEntry());
        self::assertSame([ 'A comment.' ], $received->getComments());
    }

    public function testSpiceAndBonusAreApplied(): void
    {
        $this->collect($this->createItem('Rock'), $this->createEnchantment('Burnt', new ItemTool()), $this->createSpice('Spicy'));

        self::assertSame([ 'Burnt Spicy Rock' ], $this->getItemsAtHome());
    }

    public function testLuckyTransformation(): void
    {
        $this->rolls[200] = 1;
        $this->createItem('Ruby Feather');

        $this->collect($this->createItem('Feathers'));

        self::assertSame([ 'Ruby Feather' ], $this->getItemsAtHome());
        self::assertSame([ 'Ruby Feather' ], $this->getLoggedItems());
        self::assertStringEndsWith(' But what\'s this: the Feathers turned out to be Ruby Feather!', $this->log->getEntry());
    }

    public function testRumpelstiltskinsCurse(): void
    {
        $this->giveMerit(MeritEnum::RUMPELSTILTSKINS_CURSE);
        $goldBar = $this->createItem('Gold Bar');
        $wheat = $this->createItem('Wheat');

        $this->collect($goldBar);
        $this->collect($wheat);

        self::assertSame([ 'Gold Bar', 'Wheat' ], $this->getItemsAtHome());
        self::assertStringContainsString('Gold Bar was transformed into Wheat by their curse!', $this->log->getEntry());
        self::assertStringContainsString('Wheat was transformed into a Gold Bar by their curse!', $this->log->getEntry());
    }

    /**
     * @dataProvider provideToolOrEnchantment
     */
    public function testAlsoGathers(bool $viaEnchantment): void
    {
        $rock = $this->createItem('Rock');
        $pebble = $this->createItem('Pebble');

        $this->equip($viaEnchantment, new ItemTool()
            ->setWhenGather($rock)
            ->setWhenGatherAlsoGather($pebble)
            ->setWhenGatherApplyStatusEffect(StatusEffectEnum::Inspired)
            ->setWhenGatherApplyStatusEffectDuration(60)
        );

        self::assertSame($rock, $this->collect($rock)?->getItem());
        self::assertSame([ 'Pebble', 'Rock' ], $this->getItemsAtHome());
        self::assertTrue($this->pet->hasStatusEffect(StatusEffectEnum::Inspired));

        // other items don't trigger it
        $this->collect($this->createItem('Paper'));
        self::assertSame([ 'Paper', 'Pebble', 'Rock' ], $this->getItemsAtHome());
    }

    /**
     * @dataProvider provideToolOrEnchantment
     */
    public function testGathersInstead(bool $viaEnchantment): void
    {
        $rock = $this->createItem('Rock');
        $pebble = $this->createItem('Pebble');

        $this->equip($viaEnchantment, new ItemTool()
            ->setWhenGather($rock)
            ->setWhenGatherAlsoGather($pebble)
            ->setWhenGatherPreventGather(true)
        );

        self::assertNull($this->collect($rock));
        self::assertSame([ 'Pebble' ], $this->getItemsAtHome());
        self::assertStringEndsWith('\'s Rock transformed into Pebble!', $this->log->getEntry());
    }

    /**
     * @dataProvider provideToolOrEnchantment
     */
    public function testMeltsAway(bool $viaEnchantment): void
    {
        $rock = $this->createItem('Rock');

        $this->equip($viaEnchantment, new ItemTool()
            ->setWhenGather($rock)
            ->setWhenGatherPreventGather(true)
        );

        self::assertNull($this->collect($rock));
        self::assertSame([], $this->getItemsAtHome());
        self::assertSame([], $this->getLoggedItems());
        self::assertStringEndsWith('\'s Rock melted away instantly!', $this->log->getEntry());
    }

    /**
     * @dataProvider provideToolOrEnchantment
     */
    public function testAttractsBugs(bool $viaEnchantment): void
    {
        $this->equip($viaEnchantment, new ItemTool()->setAttractsBugs(true));

        $this->collect($this->createItem('Moth')->setIsBug(true));
        $this->collect($this->createItem('Rock'));

        self::assertSame([ 'Moth', 'Moth', 'Rock' ], $this->getItemsAtHome());
        self::assertSame([ 'Moth', 'Rock' ], $this->getLoggedItems());
    }

    /**
     * @return array<string, array{bool}>
     */
    public function provideToolOrEnchantment(): array
    {
        return [ 'tool' => [ false ], 'enchantment' => [ true ] ];
    }

    public function testCelestialChoruser(): void
    {
        $this->giveMerit(MeritEnum::CELESTIAL_CHORUSER);
        $this->createItem('Music Note');

        $this->collect($this->createItem('Space Junk', 'Outer Space'));

        self::assertSame([ 'Music Note', 'Space Junk' ], $this->getItemsAtHome());
    }

    public function testFruitClobbering(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::FruitClobbering);
        $this->createItem('Pectin');

        $this->collect($this->createItem('Orange', 'Fresh Fruit'));

        self::assertSame([ 'Orange', 'Pectin' ], $this->getItemsAtHome());
    }

    public function testLightningReins(): void
    {
        $this->giveMerit(MeritEnum::LIGHTNING_REINS);
        $this->createItem('Quintessence');

        $this->collect($this->createItem('Lightning in a Bottle'));

        self::assertSame([ 'Lightning in a Bottle', 'Quintessence' ], $this->getItemsAtHome());
    }

    public function testSpicedPetGetsAnotherOfItemsThatAreSpices(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::Spiced);

        $this->collect($this->createItem('Rosemary')->setSpice($this->createSpice('with Rosemary')));
        $this->collect($this->createItem('Rock'));

        self::assertSame([ 'Rock', 'Rosemary', 'Rosemary' ], $this->getItemsAtHome());
    }

    public function testHoppin(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::Hoppin);

        $this->collect($this->createItem('Toad Legs'));

        self::assertSame([ 'Toad Legs', 'Toad Legs' ], $this->getItemsAtHome());
    }

    public function testToolSpiceIsAppliedOnlyToSomeExtraItems(): void
    {
        $this->giveMerit(MeritEnum::CELESTIAL_CHORUSER);
        $this->giveMerit(MeritEnum::LIGHTNING_REINS);
        $this->createItem('Music Note');
        $this->createItem('Quintessence');

        $this->equip(false, new ItemTool())->setSpice($this->createSpice('Spicy'));

        $this->collect($this->createItem('Lightning in a Bottle', 'Outer Space'), $this->createEnchantment('Burnt', new ItemTool()));

        // the bonus applies to everything; the tool's spice does NOT apply to the original item, or Lightning Reins'
        self::assertSame(
            [ 'Burnt Lightning in a Bottle', 'Burnt Quintessence', 'Burnt Spicy Music Note' ],
            $this->getItemsAtHome()
        );
    }

    public function testHungryPetEatsFoodButKeepsExtraItems(): void
    {
        $this->rolls[20] = 1;
        $this->giveStatusEffect(StatusEffectEnum::FruitClobbering);
        $this->createItem('Pectin');

        self::assertNull($this->collect($this->createItem('Orange', 'Fresh Fruit')->setFood(new ItemFood()->setFood(3))));

        self::assertSame([ 'Pectin' ], $this->getItemsAtHome());
        self::assertSame(3, $this->pet->getFood());
        self::assertStringEndsWith(' immediately ate the Orange.', $this->log->getEntry());
    }

    public function testFullPetDoesNotEatFood(): void
    {
        $this->rolls[20] = 1;
        $this->pet->setFoodAndSafety(9, 0);

        $this->collect($this->createItem('Orange')->setFood(new ItemFood()->setFood(3)));

        self::assertSame([ 'Orange' ], $this->getItemsAtHome());
    }

    public function testDetailsIncludeExtraItems(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::FruitClobbering);
        $this->createItem('Pectin');

        $collected = $this->collectWithDetails($this->createItem('Orange', 'Fresh Fruit'));

        self::assertSame('Orange', $collected->inventory?->getItem()->getName());
        self::assertSame([ [ 'Orange', false ], [ 'Pectin', false ] ], $this->summarize($collected));
        self::assertSame([ 'Orange', 'Pectin' ], $this->getLoggedItems());
    }

    public function testDetailsIncludeEatenItem(): void
    {
        $this->rolls[20] = 1;
        $this->giveStatusEffect(StatusEffectEnum::FruitClobbering);
        $this->createItem('Pectin');

        $collected = $this->collectWithDetails($this->createItem('Orange', 'Fresh Fruit')->setFood(new ItemFood()->setFood(3)));

        self::assertNull($collected->inventory);
        self::assertSame([ [ 'Orange', true ], [ 'Pectin', false ] ], $this->summarize($collected));
        self::assertSame([ 'Pectin' ], $this->getLoggedItems());
    }

    public function testDetailsIncludeTransformedItem(): void
    {
        $rock = $this->createItem('Rock');

        $this->equip(false, new ItemTool()
            ->setWhenGather($rock)
            ->setWhenGatherAlsoGather($this->createItem('Pebble'))
            ->setWhenGatherPreventGather(true)
        );

        self::assertSame([ [ 'Rock', true ], [ 'Pebble', false ] ], $this->summarize($this->collectWithDetails($rock)));
        self::assertSame([ 'Pebble' ], $this->getLoggedItems());
    }

    public function testItemsAreAddedToTheHouseSimWhileItIsRunning(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::Hoppin);
        $toadLegs = $this->createItem('Toad Legs');

        /** @var HouseSimService $houseSimService */
        $houseSimService = self::getContainer()->get(HouseSimService::class);
        $houseSimService->begin($this->em, $this->owner);

        $this->collect($toadLegs);

        self::assertSame(2, $houseSimService->getState()->getInventoryCount());
        self::assertCount(2, $houseSimService->getState()->getInventoryToPersist());

        $houseSimService->end($this->em);

        self::assertSame([ 'Toad Legs', 'Toad Legs' ], $this->getItemsAtHome());
    }

    public function testItemsAreNotAddedToAnotherPlayersHouseSim(): void
    {
        $this->giveStatusEffect(StatusEffectEnum::Hoppin);
        $toadLegs = $this->createItem('Toad Legs');
        $otherPlayer = $this->createUser('Bob');
        $this->em->flush();

        /** @var HouseSimService $houseSimService */
        $houseSimService = self::getContainer()->get(HouseSimService::class);
        $houseSimService->begin($this->em, $otherPlayer);

        $this->collect($toadLegs);

        self::assertSame(0, $houseSimService->getState()->getInventoryCount());

        $houseSimService->end($this->em);

        self::assertSame([ 'Toad Legs', 'Toad Legs' ], $this->getItemsAtHome());
    }

    private function getInventoryService(): InventoryService
    {
        $rng = $this->createStub(IRandom::class);
        $rng->method('rngNextInt')->willReturnCallback(fn(int $min, int $max) => $this->rolls[$max] ?? $max);
        $rng->method('rngNextBool')->willReturn(false);
        $rng->method('rngNextFromArray')->willReturnCallback(fn(array $array) => reset($array));

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);
        /** @var EatingService $eatingService */
        $eatingService = self::getContainer()->get(EatingService::class);
        /** @var HouseSimService $houseSimService */
        $houseSimService = self::getContainer()->get(HouseSimService::class);

        return new InventoryService($this->em, $responseService, $rng, $eatingService, $houseSimService, $this->clock);
    }

    private function collect(Item $item, ?Enchantment $bonus = null, ?Spice $spice = null): ?Inventory
    {
        $this->em->flush();

        return $this->getInventoryService()->petCollectsEnhancedItem($item, $bonus, $spice, $this->pet, 'A comment.', $this->log);
    }

    private function collectWithDetails(Item $item): PetCollectedItems
    {
        $this->em->flush();

        return $this->getInventoryService()->petCollectsItemWithDetails($item, $this->pet, 'A comment.', $this->log);
    }

    /**
     * @return array{string, bool}[] the name of each received item, and whether it was lost
     */
    private function summarize(PetCollectedItems $collected): array
    {
        return array_map(fn(ReceivedItem $r) => [ $r->item->getName(), $r->lost ], $collected->receivedItems);
    }

    private function createItem(string $name, ?string $itemGroup = null): Item
    {
        $item = new Item()->setName($name)->setImage('test');

        if($itemGroup !== null)
        {
            $group = new ItemGroup($itemGroup);
            $item->addItemGroup($group);
            $this->em->persist($group);
        }

        $this->em->persist($item);

        return $item;
    }

    private function createSpice(string $name): Spice
    {
        $spice = new Spice($name, new ItemFood());

        $this->em->persist($spice);

        return $spice;
    }

    private function createEnchantment(string $name, ItemTool $effects): Enchantment
    {
        $enchantment = new Enchantment($name, $effects);

        $this->em->persist($enchantment);

        return $enchantment;
    }

    /**
     * Gives the pet a tool with the given effects, or a plain tool with an enchantment that has them.
     */
    private function equip(bool $viaEnchantment, ItemTool $effects): Inventory
    {
        $toolEffects = $viaEnchantment ? new ItemTool() : $effects;

        $this->em->persist($toolEffects);

        $tool = new Inventory(owner: $this->owner, item: $this->createItem('Tool')->setTool($toolEffects))
            ->setLocation(LocationEnum::Wardrobe)
        ;

        if($viaEnchantment)
            $tool->setEnchantment($this->createEnchantment('Enchanted', $effects));

        $this->em->persist($tool);
        $this->pet->setTool($tool);

        return $tool;
    }

    private function giveMerit(string $name): void
    {
        $merit = new Merit()->setName($name)->setDescription('');

        $this->em->persist($merit);
        $this->pet->addMerit($merit);
    }

    private function giveStatusEffect(StatusEffectEnum $status): void
    {
        $statusEffect = new StatusEffect()->setStatus($status)->setTotalDuration(60)->setTimeRemaining(60);

        $this->pet->addStatusEffect($statusEffect);
        $this->em->persist($statusEffect);
    }

    /**
     * @return string[] full names, alphabetically
     */
    private function getItemsAtHome(): array
    {
        $this->em->flush();

        $names = array_map(
            fn(Inventory $i) => $i->getFullItemName(),
            $this->em->getRepository(Inventory::class)->findBy([ 'owner' => $this->owner, 'location' => LocationEnum::Home ])
        );

        sort($names);

        return $names;
    }

    /**
     * @return string[]
     */
    private function getLoggedItems(): array
    {
        return array_values(
            $this->log->getCreatedItems()->map(fn(PetActivityLogItem $i) => $i->getItem()->getName())->toArray()
        );
    }
}
