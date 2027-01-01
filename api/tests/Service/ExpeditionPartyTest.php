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

use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Merit;
use App\Entity\Pet;
use App\Entity\PetRelationship;
use App\Entity\StatusEffect;
use App\Entity\User;
use App\Enum\LocationEnum;
use App\Enum\MeritEnum;
use App\Enum\PetActivityStatEnum;
use App\Enum\ChocolateMansionStageEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\RelationshipEnum;
use App\Enum\StatusEffectEnum;
use App\Enum\UnlockableFeatureEnum;
use App\Functions\PetActivityLogFactory;
use App\Model\ComputedPetSkills;
use App\Model\ExpeditionParty;
use App\Service\Clock;
use App\Service\IRandom;
use App\Service\PetActivity\Expedition\ExpeditionLocationService;
use App\Service\PetActivity\Expedition\ExpeditionPartyService;
use App\Service\PetExperienceService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: Expedition parties spend the time of pets that belong to OTHER players, while house hours are only partly
 * saved to the database. A mistake there silently steals time from, or gives free adventures to, someone who isn't
 * even online to notice.
 */
class ExpeditionPartyTest extends InMemoryDatabaseTestCase
{
    private User $alice;
    private User $bob;
    private Pet $leader;
    private Pet $friend;
    private PetRelationship $relationship;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = $this->createUser('Alice');
        $this->bob = $this->createUser('Bob');
        $this->leader = $this->createReadyPet('Apple', $this->alice);
        $this->friend = $this->createReadyPet('Banana', $this->bob);
        $this->relationship = $this->befriend($this->leader, $this->friend);

        $this->em->flush();
        $this->em->refresh($this->leader); // initializes relationships that Pet's constructor doesn't
        $this->em->refresh($this->friend);
    }

    public function testFriendsFromOtherAccountsJoin(): void
    {
        self::assertSame([ $this->leader, $this->friend ], $this->formParty()->getPets());
    }

    public function testProgressBelongsToLeadersOwner(): void
    {
        self::assertSame($this->alice, $this->formParty()->getExpeditionOwner());
    }

    public function testFriendWithoutEnoughTimeStaysHome(): void
    {
        $this->friend->getHouseTime()->setActivityTime(59);
        $this->em->flush();

        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    public function testTimeThatIsSpentButNotYetSavedCannotBeSpentAgain(): void
    {
        $this->friend->getHouseTime()->setActivityTime(90);
        $this->em->flush();

        $party = $this->formParty();
        self::assertCount(2, $party->getPets());

        $this->getPartyService()->spendTime($party, 45, PetActivityStatEnum::GATHER, true);

        // note the lack of a flush()!
        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    public function testEveryoneSpendsTime(): void
    {
        $this->getPartyService()->spendTime($this->formParty(), 45, PetActivityStatEnum::GATHER, true);

        self::assertSame(555, $this->leader->getHouseTime()->getActivityTime());
        self::assertSame(555, $this->friend->getHouseTime()->getActivityTime());
    }

    public function testUnfriendlyPetsAreNotInvited(): void
    {
        $this->relationship->setCurrentRelationship(RelationshipEnum::Dislike);
        $this->em->flush();

        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    /**
     * Other code relies on this, by only checking whether or not the LEADER is a werecreature.
     */
    public function testWerecreaturesOnlyPartyWithWerecreatures(): void
    {
        $this->turnIntoWerecreature($this->leader);
        self::assertSame([ $this->leader ], $this->formParty()->getPets());

        $this->turnIntoWerecreature($this->friend);
        self::assertSame([ $this->leader, $this->friend ], $this->formParty()->getPets());
    }

    public function testWerecreaturesDoNotJoinOrdinaryPets(): void
    {
        $this->turnIntoWerecreature($this->friend);

        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    public function testAffectionlessLeaderGoesAlone(): void
    {
        $merit = new Merit()->setName(MeritEnum::AFFECTIONLESS)->setDescription('');
        $this->em->persist($merit);
        $this->leader->addMerit($merit);

        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    public function testFriendsWithFullHousesStayHome(): void
    {
        $item = new Item()->setName('Rock')->setImage('test');
        $this->em->persist($item);

        for($i = 0; $i < User::MaxHouseInventory; $i++)
            $this->em->persist(new Inventory(owner: $this->bob, item: $item)->setLocation(LocationEnum::Home));

        $this->em->flush();

        self::assertSame([ $this->leader ], $this->formParty()->getPets());
    }

    public function testAtMostTwoFriendsJoin(): void
    {
        foreach([ 'Cherry', 'Date' ] as $name)
            $this->befriend($this->leader, $this->createReadyPet($name, $this->bob));

        $this->em->flush();

        $pets = $this->formParty()->getPets();

        self::assertCount(3, $pets);
        self::assertCount(3, array_unique(array_map(fn(Pet $p) => $p->getId(), $pets)));
    }

    public function testBestPetRollsWithHelp(): void
    {
        $bonuses = [ $this->leader->getId() => 3, $this->friend->getId() => 12 ];

        $result = $this->getPartyService()->skillRoll(
            $this->formParty(),
            fn(ComputedPetSkills $p) => $bonuses[$p->getPet()->getId()]
        );

        self::assertSame($this->friend, $result->pet);
        self::assertSame(13, $result->roll); // the stub "rolls" the bonus itself
    }

    public function testChangesAreRecordedForEveryPet(): void
    {
        $party = $this->formParty();
        $log = PetActivityLogFactory::createUnreadGroupLog($this->em, $party->getPets(), 'They did a thing.');

        $this->friend->increaseEsteem(10);
        $party->recordChanges($log);

        self::assertNull($log->getChanges($this->leader)?->esteem);
        self::assertNotNull($log->getChanges($this->friend)?->esteem);
    }

    public function testProgressIsSharedBeforeItIsSaved(): void
    {
        $service = $this->getLocationService();
        $progress = $service->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion);

        self::assertSame($progress, $service->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion));
        self::assertNotSame($progress, $service->findOrCreateProgress($this->bob, ExpeditionLocationEnum::ChocolateMansion));
    }

    public function testFirstProgressUnlocksExpeditions(): void
    {
        $service = $this->getLocationService();
        $progress = $service->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion);

        self::assertFalse($this->alice->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions));

        $service->advance($progress, ChocolateMansionStageEnum::Gardens);
        $this->em->flush();

        self::assertSame(ChocolateMansionStageEnum::Gardens, $progress->getStage());
        self::assertTrue($this->alice->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions));
        self::assertFalse($this->bob->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions));
    }

    public function testStagesCannotBeSkipped(): void
    {
        $service = $this->getLocationService();
        $progress = $service->findOrCreateProgress($this->alice, ExpeditionLocationEnum::ChocolateMansion);

        $this->expectException(\InvalidArgumentException::class);
        $service->advance($progress, ChocolateMansionStageEnum::Interior);
    }

    private function turnIntoWerecreature(Pet $pet): void
    {
        $statusEffect = new StatusEffect()->setStatus(StatusEffectEnum::Wereform)->setTotalDuration(600)->setTimeRemaining(600);

        $pet->addStatusEffect($statusEffect);
        $this->em->persist($statusEffect);
    }

    private function getLocationService(): ExpeditionLocationService
    {
        return new ExpeditionLocationService($this->em, new Clock());
    }

    private function getPartyService(): ExpeditionPartyService
    {
        // always invite as many friends as possible
        $rng = $this->createStub(IRandom::class);
        $rng->method('rngNextInt')->willReturnCallback(fn(int $min, int $max) => $max);
        $rng->method('rngSkillRoll')->willReturnCallback(fn(int $bonus) => $bonus);

        /** @var PetExperienceService $petExperienceService */
        $petExperienceService = self::getContainer()->get(PetExperienceService::class);

        return new ExpeditionPartyService($this->em, $rng, $petExperienceService);
    }

    private function formParty(): ExpeditionParty
    {
        return $this->getPartyService()->formParty($this->leader->getComputedSkills());
    }

    private function createReadyPet(string $name, User $owner): Pet
    {
        $pet = $this->createPet($name, $owner);
        $pet->setFoodAndSafety(5, 0);
        $pet->getHouseTime()->setActivityTime(600);

        return $pet;
    }

    private function befriend(Pet $pet, Pet $friend): PetRelationship
    {
        $relationship = new PetRelationship($pet, $friend, RelationshipEnum::Friend, RelationshipEnum::Friend)
            ->setMetDescription('Met in a test.')
        ;

        $this->em->persist($relationship);

        return $relationship;
    }
}
