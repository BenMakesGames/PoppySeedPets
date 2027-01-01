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
use App\Entity\ItemTool;
use App\Entity\Pet;
use App\Entity\PetActivityLogTag;
use App\Entity\PetRelationship;
use App\Entity\User;
use App\Enum\CaerbannogCaveStageEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\LocationEnum;
use App\Enum\RelationshipEnum;
use App\Enum\UnlockableFeatureEnum;
use App\Functions\UserUnlockedFeatureHelpers;
use App\Service\Clock;
use App\Service\HattierService;
use App\Service\HouseSimService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetActivity\EatingService;
use App\Service\PetActivity\Expedition\CaerbannogCave;
use App\Service\PetActivity\Expedition\ExpeditionLocationService;
use App\Service\PetActivity\Expedition\ExpeditionPartyService;
use App\Service\PetExperienceService;
use App\Service\ResponseService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: The boss can only be beaten once per player, and its rewards are split between players in different ways, so
 * mistakes here would be hard to notice, and hard to undo.
 */
class CaerbannogCaveTest extends InMemoryDatabaseTestCase
{
    private User $alice;
    private User $bob;
    private Pet $leader;
    private Pet $friend;
    private ExpeditionLocationService $expeditionLocationService;
    private HattierService $hattierService;
    private int $skillRoll = 20;
    private bool $capDrops = false;
    private bool $isHungry = false;

    protected function setUp(): void
    {
        parent::setUp();

        foreach([ 'Location: Caerbannog Cave', 'Adventure!', 'Fighting', 'Hattier', 'Level-up' ] as $tag)
            $this->em->persist(new PetActivityLogTag($tag, '', '000000'));

        foreach([ 'Carrot', 'Blue Plastic Egg' ] as $item)
            $this->em->persist(new Item()->setName($item)->setImage('test'));

        $food = new ItemFood();
        $this->em->persist($food);
        $this->em->persist(new Item()->setName('Carrot Cap')->setImage('test')->setFood($food));

        $this->alice = $this->createUser('Alice');
        $this->bob = $this->createUser('Bob');
        $this->leader = $this->createPet('Apple', $this->alice);
        $this->friend = $this->createPet('Banana', $this->bob);
        $this->em->persist(
            new PetRelationship($this->leader, $this->friend, RelationshipEnum::Friend, RelationshipEnum::Friend)->setMetDescription('Met in a test.')
        );

        $effects = new ItemTool();
        $this->em->persist($effects);
        $this->em->persist(new Enchantment('of Caerbannog', $effects));
        $this->em->persist(new Item()->setName('Carrot Key')->setImage('test'));

        $this->em->flush();
        $this->em->refresh($this->leader); // initializes relationships that Pet's constructor doesn't
        $this->em->refresh($this->friend);

        foreach([ $this->alice, $this->bob ] as $user)
            UserUnlockedFeatureHelpers::create($this->em, $user, UnlockableFeatureEnum::Hattier);

        $this->expeditionLocationService = new ExpeditionLocationService($this->em, new Clock());

        /** @var HattierService $hattierService */
        $hattierService = self::getContainer()->get(HattierService::class);
        $this->hattierService = $hattierService;
    }

    public function testLosingToTheBossLeadsToARematch(): void
    {
        $this->skillRoll = 19;
        $this->adventure();
        $this->adventure();

        self::assertSame(CaerbannogCaveStageEnum::BossBunny, $this->getStage($this->alice));
        self::assertTrue($this->alice->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions));
        self::assertFalse($this->hattierService->userHasUnlocked($this->alice, 'of Caerbannog'));
        self::assertNotContains('Carrot Cap', $this->getItems($this->alice));

        $this->skillRoll = 20;
        $this->adventure();

        self::assertSame(CaerbannogCaveStageEnum::Complete, $this->getStage($this->alice));
    }

    public function testBossRewardsGoToTheLeadersOwner(): void
    {
        $this->adventure();

        $progress = $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::CaerbannogCave);
        self::assertSame($this->leader, $progress->getCompletedBy());

        self::assertSame([ 'Carrot', 'Carrot', 'Carrot', 'Carrot Cap' ], $this->getItems($this->alice));
        self::assertSame([ 'Carrot' ], $this->getItems($this->bob));

        self::assertTrue($this->hattierService->userHasUnlocked($this->alice, 'of Caerbannog'));
        self::assertFalse($this->hattierService->userHasUnlocked($this->bob, 'of Caerbannog'));

        self::assertSame(CaerbannogCaveStageEnum::Unexplored, $this->getStage($this->bob), 'Helping someone else must not make progress for you.');
    }

    public function testHungryPetsDoNotEatTheFirstCap(): void
    {
        $this->isHungry = true;
        $this->adventure();

        self::assertContains('Carrot Cap', $this->getItems($this->alice));
    }

    public function testBunniesAreEasierAfterTheBossIsDefeated(): void
    {
        $this->skipBoss();
        $this->skillRoll = 1; // too low to beat the boss, but ordinary bunnies don't use this kind of roll

        $this->adventure();

        $items = $this->getItems($this->alice);
        self::assertGreaterThanOrEqual(3, count($items));
        self::assertLessThanOrEqual(4, count($items));
        self::assertNotContains('Carrot Cap', $items);
        self::assertCount(1, $this->getItems($this->bob));
    }

    public function testOnlyTheLeaderCanFindAnotherCap(): void
    {
        $this->skipBoss();
        $this->capDrops = true;

        $this->adventure();

        self::assertContains('Carrot Cap', $this->getItems($this->alice));
        self::assertNotContains('Carrot Cap', $this->getItems($this->bob));
    }

    private function skipBoss(): void
    {
        $this->expeditionLocationService->advance(
            $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::CaerbannogCave),
            CaerbannogCaveStageEnum::Complete
        );
    }

    private function getStage(User $user): CaerbannogCaveStageEnum
    {
        $stage = $this->expeditionLocationService->findOrCreateProgress($user, ExpeditionLocationEnum::CaerbannogCave)->getStage();
        self::assertInstanceOf(CaerbannogCaveStageEnum::class, $stage);

        return $stage;
    }

    /**
     * @return string[] sorted by name
     */
    private function getItems(User $user): array
    {
        $items = array_map(
            fn(Inventory $i) => $i->getItem()->getName(),
            $this->em->getRepository(Inventory::class)->findBy([ 'owner' => $user, 'location' => LocationEnum::Home ])
        );

        sort($items);

        return $items;
    }

    /**
     * Dice roll their maximum (except for skill rolls), and the first choice is always picked.
     */
    private function adventure(): void
    {
        $carrotKey = $this->em->getRepository(Item::class)->findOneBy([ 'name' => 'Carrot Key' ]) ?? self::fail('Carrot Key is missing.');
        $tool = new Inventory(owner: $this->alice, item: $carrotKey)->setLocation(LocationEnum::Wardrobe);
        $this->em->persist($tool);
        $this->leader->setTool($tool);
        $this->em->flush();

        foreach([ $this->leader, $this->friend ] as $pet)
        {
            $pet->setFoodAndSafety(5, 5);
            $pet->getHouseTime()->setActivityTime(600);
        }

        // the d20 for fighting an ordinary bunny is rolled right before the d20 that decides whether or not a cap drops
        $d20s = 0;

        $rng = $this->createStub(IRandom::class);
        $rng->method('rngNextInt')->willReturnCallback(function(int $min, int $max) use(&$d20s) {
            if($max !== 20)
                return $max;

            // low d20s make pets eat food that they collect
            if($this->isHungry)
                return 1;

            return ++$d20s === 2 && $this->capDrops ? 1 : 20;
        });
        $rng->method('rngNextBool')->willReturn(true);
        $rng->method('rngNextFromArray')->willReturnCallback(fn(array $array) => reset($array));
        $rng->method('rngSkillRoll')->willReturnCallback(fn() => $this->skillRoll);

        $clock = new Clock();
        $clock->now = new \DateTimeImmutable('2026-01-15');

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);
        /** @var EatingService $eatingService */
        $eatingService = self::getContainer()->get(EatingService::class);
        /** @var HouseSimService $houseSimService */
        $houseSimService = self::getContainer()->get(HouseSimService::class);
        /** @var PetExperienceService $petExperienceService */
        $petExperienceService = self::getContainer()->get(PetExperienceService::class);

        new CaerbannogCave(
            $this->em,
            $rng,
            new InventoryService($this->em, $responseService, $rng, $eatingService, $houseSimService, $clock),
            $clock,
            $this->hattierService,
            $this->expeditionLocationService,
            new ExpeditionPartyService($this->em, $rng, $petExperienceService)
        )->adventure($this->leader->getComputedSkills());

        $this->em->flush();

        self::assertNull($this->leader->getTool(), 'The key should be used up.');
    }
}
