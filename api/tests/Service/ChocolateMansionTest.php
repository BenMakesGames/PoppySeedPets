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

use App\Entity\FieldGuideEntry;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\ItemTool;
use App\Entity\Pet;
use App\Entity\PetActivityLogTag;
use App\Entity\PetBadge;
use App\Entity\PetRelationship;
use App\Entity\StatusEffect;
use App\Entity\User;
use App\Enum\ChocolateMansionStageEnum;
use App\Enum\FieldGuideEntryTypeEnum;
use App\Enum\LocationEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\PetBadgeEnum;
use App\Enum\RelationshipEnum;
use App\Enum\StatusEffectEnum;
use App\Service\Clock;
use App\Service\FieldGuideService;
use App\Service\HouseSimService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetActivity\EatingService;
use App\Service\PetActivity\Expedition\ChocolateMansion;
use App\Service\PetActivity\Expedition\ExpeditionLocationService;
use App\Service\PetActivity\Expedition\ExpeditionLootService;
use App\Service\PetActivity\Expedition\ExpeditionPartyService;
use App\Service\PetActivity\Expedition\VampirePlanService;
use App\Service\PetExperienceService;
use App\Service\ResponseService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: The mansion's finale can only be reached after a long, random sequence of adventures, so a mistake that
 * blocks progress - or gives it to the wrong player - would be easy to miss when testing by hand.
 */
class ChocolateMansionTest extends InMemoryDatabaseTestCase
{
    private User $alice;
    private User $bob;
    private Pet $leader;
    private Pet $friend;
    private ExpeditionLocationService $expeditionLocationService;
    private int $skillRoll = 30;

    protected function setUp(): void
    {
        parent::setUp();

        foreach([ 'Le Manoir de Chocolat', 'Adventure!', 'Gathering', 'Fighting', 'Stealth', 'Physics', 'The Umbra', 'Badge!', 'Level-up' ] as $tag)
            $this->em->persist(new PetActivityLogTag($tag, '', '000000'));

        foreach([
            'Chocolate Bar', 'Orange Chocolate Bar', 'Spicy Chocolate Bar', 'Cocoa Powder', 'Sugar', 'Chocolate Syrup',
            'Chocolate Cue Ball', 'Chocolate Wine', 'Music Note', 'Quintessence', 'Chocolate-stained Cloth',
            'Chocolate Feather Bonnet', 'Chocolate Top Hat', 'Blood Wine', 'Ill-gotten Grains',
        ] as $item)
            $this->em->persist(new Item()->setName($item)->setImage('test'));

        $this->createFieldGuideEntry();

        $this->alice = $this->createUser('Alice');
        $this->bob = $this->createUser('Bob');
        $this->leader = $this->createPet('Apple', $this->alice);
        $this->friend = $this->createPet('Banana', $this->bob);
        $this->em->persist(
            new PetRelationship($this->leader, $this->friend, RelationshipEnum::Friend, RelationshipEnum::Friend)->setMetDescription('Met in a test.')
        );

        $this->em->flush();
        $this->em->refresh($this->leader); // initializes relationships that Pet's constructor doesn't
        $this->em->refresh($this->friend);

        $this->expeditionLocationService = new ExpeditionLocationService($this->em, new Clock());
    }

    public function testSuccessfulPartiesReachTheEnd(): void
    {
        $stages = [];

        for($i = 0; $i < 5; $i++)
        {
            $this->adventure();
            $stages[] = $this->getStage($this->alice);
        }

        self::assertSame([
            ChocolateMansionStageEnum::Gardens,
            ChocolateMansionStageEnum::Interior,
            ChocolateMansionStageEnum::Attic,
            ChocolateMansionStageEnum::Vampire,
            ChocolateMansionStageEnum::Complete,
        ], $stages);

        self::assertSame(ChocolateMansionStageEnum::Patio, $this->getStage($this->bob), 'Helping someone else must not make progress for you.');

        // there's more to do after the finale
        $this->adventure();

        $progress = $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion);
        self::assertSame($this->leader, $progress->getCompletedBy());
        self::assertSame(6, $progress->getExpeditions());
        self::assertSame(ChocolateMansionStageEnum::Complete, $this->getStage($this->alice));
    }

    public function testOnlyTheLeaderGetsAHat(): void
    {
        $this->skipTo(ChocolateMansionStageEnum::Attic);
        $this->adventure();

        self::assertSame([ 'Chocolate Feather Bonnet' ], $this->getItems($this->alice));
        self::assertSame([ 'Quintessence' ], $this->getItems($this->bob));
    }

    public function testVampireCanWin(): void
    {
        $this->skillRoll = 19;
        $this->skipTo(ChocolateMansionStageEnum::Vampire);
        $this->adventure();

        self::assertSame(ChocolateMansionStageEnum::Vampire, $this->getStage($this->alice));
        self::assertSame([], $this->getItems($this->alice));
    }

    public function testCordialPetsHaveAnAdvantageOverTheVampire(): void
    {
        $this->skillRoll = 10;
        $this->giveStatusEffect($this->friend, StatusEffectEnum::Cordial);

        $this->skipTo(ChocolateMansionStageEnum::Vampire);
        $this->adventure();

        self::assertSame(ChocolateMansionStageEnum::Complete, $this->getStage($this->alice));
    }

    public function testLeadersMadePaleByTheirKeyCanPoseAsVampires(): void
    {
        $tool = new ItemTool()->setIsGrayscaling(true);
        $key = new Item()->setName('Chocolate Key')->setImage('test')->setTool($tool);
        $inventory = new Inventory(owner: $this->alice, item: $key)->setLocation(LocationEnum::Wardrobe);

        foreach([ $tool, $key, $inventory ] as $entity)
            $this->em->persist($entity);

        $this->leader->setTool($inventory);

        $this->skipTo(ChocolateMansionStageEnum::Vampire);
        $this->adventure();

        self::assertNull($this->leader->getTool(), 'The key should be used up.');
        self::assertTrue($this->leader->getBadges()->exists(fn(int $i, PetBadge $b) => $b->getBadge() === PetBadgeEnum::DeceivedAVampire));
    }

    public function testWerecreaturesCannotSolveThePiano(): void
    {
        $this->giveStatusEffect($this->leader, StatusEffectEnum::Wereform);
        $this->giveStatusEffect($this->friend, StatusEffectEnum::Wereform);

        $this->skipTo(ChocolateMansionStageEnum::Interior);
        $this->adventure();

        self::assertSame(ChocolateMansionStageEnum::Interior, $this->getStage($this->alice));
        self::assertSame([ 'Chocolate Cue Ball' ], $this->getItems($this->alice));
    }

    private function giveStatusEffect(Pet $pet, StatusEffectEnum $status): void
    {
        $statusEffect = new StatusEffect()->setStatus($status)->setTotalDuration(600)->setTimeRemaining(600);

        $pet->addStatusEffect($statusEffect);
        $this->em->persist($statusEffect);
    }

    private function skipTo(ChocolateMansionStageEnum $stage): void
    {
        $this->skipToStage(
            $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion),
            $stage
        );
    }

    private function getStage(User $user): ChocolateMansionStageEnum
    {
        $stage = $this->expeditionLocationService->findOrCreateProgress($user, ExpeditionLocationEnum::ChocolateMansion)->getStage();
        self::assertInstanceOf(ChocolateMansionStageEnum::class, $stage);

        return $stage;
    }

    /**
     * @return string[]
     */
    private function getItems(User $user): array
    {
        $this->em->flush();

        return array_map(
            fn(Inventory $i) => $i->getItem()->getName(),
            $this->em->getRepository(Inventory::class)->findBy([ 'owner' => $user, 'location' => LocationEnum::Home ])
        );
    }

    /**
     * Dice roll their maximum (except for skill rolls), and the first choice is always picked.
     */
    private function adventure(): void
    {
        foreach([ $this->leader, $this->friend ] as $pet)
        {
            $pet->setFoodAndSafety(5, 5);
            $pet->getHouseTime()->setActivityTime(600);
        }

        $rng = $this->createStub(IRandom::class);
        $rng->method('rngNextInt')->willReturnCallback(fn(int $min, int $max) => $max);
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

        $inventoryService = new InventoryService($this->em, $responseService, $rng, $eatingService, $houseSimService, $clock);
        $expeditionPartyService = new ExpeditionPartyService($this->em, $rng, $petExperienceService);

        $mansion = new ChocolateMansion(
            $rng,
            $inventoryService,
            $this->em,
            new FieldGuideService($responseService, $this->em),
            $clock,
            $this->expeditionLocationService,
            $expeditionPartyService,
            new ExpeditionLootService($this->em, $rng, $inventoryService),
            new VampirePlanService($expeditionPartyService)
        );

        $mansion->adventure($this->leader->getComputedSkills());

        $this->em->flush();
    }

    private function createFieldGuideEntry(): void
    {
        $this->em->persist(
            new FieldGuideEntry()->setName('Le Manoir de Chocolat')->setType(FieldGuideEntryTypeEnum::Location)->setDescription('')
        );
    }
}
