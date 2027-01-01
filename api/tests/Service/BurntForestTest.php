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
use App\Entity\FieldGuideEntry;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\ItemTool;
use App\Entity\Pet;
use App\Entity\PetActivityLogTag;
use App\Entity\PetBadge;
use App\Entity\PetRelationship;
use App\Entity\User;
use App\Entity\UserFieldGuideEntry;
use App\Enum\BurntForestStageEnum;
use App\Enum\FieldGuideEntryTypeEnum;
use App\Enum\LocationEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\PetBadgeEnum;
use App\Enum\RelationshipEnum;
use App\Enum\UnlockableFeatureEnum;
use App\Functions\UserQuestRepository;
use App\Functions\UserUnlockedFeatureHelpers;
use App\Service\Clock;
use App\Service\FieldGuideService;
use App\Service\HattierService;
use App\Service\HouseSimService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetActivity\EatingService;
use App\Service\PetActivity\Expedition\BurntForest;
use App\Service\PetActivity\Expedition\ExpeditionLocationService;
use App\Service\PetActivity\Expedition\ExpeditionLootService;
use App\Service\PetActivity\Expedition\ExpeditionPartyService;
use App\Service\PetExperienceService;
use App\Service\ResponseService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: Clearing this location takes a long, random sequence of adventures, and other parts of the game (letters
 * from fairies, for example) depend on things that happen along the way.
 */
class BurntForestTest extends InMemoryDatabaseTestCase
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

        foreach([ 'Location: The Burnt Forest', 'Adventure!', 'The Umbra', 'Fae-kind', 'Fighting', 'Heatstroke', 'Gathering', 'Badge!', 'Level-up' ] as $tag)
            $this->em->persist(new PetActivityLogTag($tag, '', '000000'));

        foreach([ 'Charcoal', 'Crooked Stick', 'Tentacle', 'Quintessence', 'Dark Scales', 'Blackberries', 'Fairy\'s Scroll' ] as $item)
            $this->em->persist(new Item()->setName($item)->setImage('test'));

        $this->em->persist(
            new FieldGuideEntry()->setName('Burnt Forest')->setType(FieldGuideEntryTypeEnum::Location)->setDescription('')
        );

        $this->alice = $this->createUser('Alice');
        $this->bob = $this->createUser('Bob');
        $this->leader = $this->createPet('Apple', $this->alice);
        $this->friend = $this->createPet('Banana', $this->bob);
        $this->em->persist(
            new PetRelationship($this->leader, $this->friend, RelationshipEnum::Friend, RelationshipEnum::Friend)->setMetDescription('Met in a test.')
        );

        $itemTool = new ItemTool();
        $bonus = new ItemTool();
        $sword = new Item()->setName('Test Sword')->setImage('test')->setTool($itemTool);
        $burnt = new Enchantment('Burnt', $bonus);
        $tool = new Inventory(owner: $this->alice, item: $sword)->setLocation(LocationEnum::Wardrobe)->setEnchantment($burnt);

        foreach([ $itemTool, $bonus, $sword, $burnt, $tool ] as $entity)
            $this->em->persist($entity);

        $this->leader->setTool($tool);

        $this->em->flush();
        $this->em->refresh($this->leader); // initializes relationships that Pet's constructor doesn't
        $this->em->refresh($this->friend);

        // pets start with random skills, which affect the chance of losing the Burnt bonus. with this much Arcana, that roll is
        // always out of 15, so that adventure() decides whether or not the bonus is lost.
        $this->leader->getSkills()->setArcana(10);

        $this->expeditionLocationService = new ExpeditionLocationService($this->em, new Clock());
    }

    public function testSuccessfulPartiesReachTheEnd(): void
    {
        $stages = [];

        for($i = 0; $i < 6; $i++)
        {
            $this->adventure();
            $stages[] = $this->getStage($this->alice);
        }

        self::assertSame([
            BurntForestStageEnum::WoundedFairy,
            BurntForestStageEnum::BurningTree,
            BurntForestStageEnum::Tentacles,
            BurntForestStageEnum::Crater,
            BurntForestStageEnum::Tear,
            BurntForestStageEnum::Complete,
        ], $stages);

        // there's more to do after the finale
        $this->adventure();

        $progress = $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::BurntForest);
        self::assertSame($this->leader, $progress->getCompletedBy());
        self::assertSame(7, $progress->getExpeditions());

        self::assertSame(BurntForestStageEnum::Ashes, $this->getStage($this->bob), 'Helping someone else must not make progress for you.');
    }

    public function testRewardsForHelpingFaeKindGoToTheLeadersOwner(): void
    {
        foreach([ $this->alice, $this->bob ] as $user)
            UserUnlockedFeatureHelpers::create($this->em, $user, UnlockableFeatureEnum::Basement);

        $basementSizes = [ $this->alice->getBasementSize(), $this->bob->getBasementSize() ];

        $this->adventure();
        self::assertSame(0, $this->getFairyLettersAllowed($this->alice));

        $this->adventure();
        self::assertSame(1, $this->getFairyLettersAllowed($this->alice));
        self::assertSame([ $basementSizes[0] + 10, $basementSizes[1] ], [ $this->alice->getBasementSize(), $this->bob->getBasementSize() ]);

        $this->adventure();
        self::assertSame(2, $this->getFairyLettersAllowed($this->alice));
        self::assertSame(0, $this->getFairyLettersAllowed($this->bob));
    }

    public function testFinaleCanBeLost(): void
    {
        $this->skipToStage(
            $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::BurntForest),
            BurntForestStageEnum::Tear
        );

        $this->skillRoll = 15;
        $this->adventure();

        self::assertSame(BurntForestStageEnum::Tear, $this->getStage($this->alice));
    }

    public function testLosingTheBurntBonusIsNotAnExpedition(): void
    {
        $this->adventure(bonusBreaks: true);

        self::assertNull($this->leader->getTool()?->getEnchantment());
        self::assertSame(0, $this->expeditionLocationService->findOrCreateProgress($this->alice, ExpeditionLocationEnum::BurntForest)->getExpeditions());
    }

    public function testLosingTheBurntBonusStillGivesTheBadgeAndFieldGuideEntry(): void
    {
        $this->adventure(bonusBreaks: true);

        self::assertTrue($this->leader->getBadges()->exists(fn(int $i, PetBadge $b) => $b->getBadge() === PetBadgeEnum::VisitedTheBurntForest));

        $entries = $this->em->getRepository(UserFieldGuideEntry::class)->findBy([ 'user' => $this->alice ]);
        self::assertCount(1, $entries);
        self::assertStringContainsString('Burnt', $entries[0]->getComment(), 'The tool should be described as it was before losing its bonus.');
    }

    private function getStage(User $user): BurntForestStageEnum
    {
        $stage = $this->expeditionLocationService->findOrCreateProgress($user, ExpeditionLocationEnum::BurntForest)->getStage();
        self::assertInstanceOf(BurntForestStageEnum::class, $stage);

        return $stage;
    }

    private function getFairyLettersAllowed(User $user): int
    {
        return UserQuestRepository::findOrCreate($this->em, $user, 'Can Receive Letters from Fairies', 0)->getIntValue();
    }

    /**
     * Dice roll their maximum (except for skill rolls), and the first choice is always picked.
     */
    private function adventure(bool $bonusBreaks = false): void
    {
        foreach([ $this->leader, $this->friend ] as $pet)
        {
            $pet->setFoodAndSafety(5, 5);
            $pet->getHouseTime()->setActivityTime(600);
        }

        $rng = $this->createStub(IRandom::class);
        $rng->method('rngNextInt')->willReturnCallback(fn(int $min, int $max) => $bonusBreaks ? min($max, 12) : $max);
        $rng->method('rngNextBool')->willReturn(true);
        $rng->method('rngNextFromArray')->willReturnCallback(fn(array $array) => reset($array));
        $rng->method('rngSkillRoll')->willReturnCallback(fn() => $this->skillRoll);

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);
        /** @var EatingService $eatingService */
        $eatingService = self::getContainer()->get(EatingService::class);
        /** @var HouseSimService $houseSimService */
        $houseSimService = self::getContainer()->get(HouseSimService::class);
        /** @var PetExperienceService $petExperienceService */
        $petExperienceService = self::getContainer()->get(PetExperienceService::class);
        /** @var HattierService $hattierService */
        $hattierService = self::getContainer()->get(HattierService::class);

        $inventoryService = new InventoryService($this->em, $responseService, $rng, $eatingService, $houseSimService, new Clock());

        new BurntForest(
            $rng,
            $inventoryService,
            $petExperienceService,
            $this->em,
            new FieldGuideService($responseService, $this->em),
            $hattierService,
            $this->expeditionLocationService,
            new ExpeditionPartyService($this->em, $rng, $petExperienceService),
            new ExpeditionLootService($this->em, $rng, $inventoryService)
        )->run($this->leader->getComputedSkills());

        $this->em->flush();
    }
}
