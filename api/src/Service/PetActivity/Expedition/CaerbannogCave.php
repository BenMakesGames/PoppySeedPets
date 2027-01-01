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

namespace App\Service\PetActivity\Expedition;

use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\UserExpeditionLocation;
use App\Enum\CaerbannogCaveStageEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\MeritEnum;
use App\Enum\PetActivityLogInterestingness;
use App\Enum\PetActivityLogTagEnum;
use App\Enum\PetActivityStatEnum;
use App\Enum\PetSkillEnum;
use App\Functions\ActivityHelpers;
use App\Functions\AdventureMath;
use App\Functions\DateFunctions;
use App\Functions\EquipmentFunctions;
use App\Functions\PetActivityLogFactory;
use App\Functions\PetActivityLogTagHelpers;
use App\Model\ComputedPetSkills;
use App\Model\ExpeditionParty;
use App\Service\Clock;
use App\Service\HattierService;
use App\Service\InventoryService;
use App\Service\IRandom;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Until a player's pets defeat the boss bunny, it's the only thing they'll find here. After that, they fight ordinary (much
 * easier) bunnies.
 *
 * Loot: the leader, who gave up a Carrot Key, gets several items for winning; the other pets get ONE item each.
 */
class CaerbannogCave
{
    private const int BossDifficulty = 20;
    private const int OrdinaryBunnyDifficulty = 10;
    private const int CapChance1InX = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IRandom $rng,
        private readonly InventoryService $inventoryService,
        private readonly Clock $clock,
        private readonly HattierService $hattierService,
        private readonly ExpeditionLocationService $expeditionLocationService,
        private readonly ExpeditionPartyService $expeditionPartyService,
        private readonly ExpeditionLootService $expeditionLootService
    )
    {
    }

    public function adventure(ComputedPetSkills $petWithSkills): void
    {
        $leader = $petWithSkills->getPet();
        $party = $this->expeditionPartyService->formParty($petWithSkills);
        $progress = $this->expeditionLocationService->beginExpedition($party->getExpeditionOwner(), ExpeditionLocationEnum::CaerbannogCave);

        EquipmentFunctions::destroyPetTool($this->em, $leader);

        $activityLog = self::getStage($progress) === CaerbannogCaveStageEnum::Complete
            ? $this->fightOrdinaryBunny($party)
            : $this->fightBossBunny($party, $progress)
        ;

        $activityLog
            ->setIcon('items/key/carrot')
            ->addInterestingness(PetActivityLogInterestingness::UncommonActivity)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [
                ExpeditionLocationEnum::CaerbannogCave->getActivityLogTag(),
                PetActivityLogTagEnum::Adventure,
                PetActivityLogTagEnum::Fighting,
            ]))
        ;

        $party->recordChanges($activityLog);

        if(AdventureMath::petAttractsBug($this->rng, $leader, 75))
            $this->inventoryService->petAttractsRandomBug($leader);
    }

    /**
     * The finale! Each player only gets to win this once (though their pets might help out with another player's).
     */
    private function fightBossBunny(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $combat = $this->expeditionPartyService->skillRoll($party, self::getCombatBonus(...));
        $success = $combat->roll >= self::BossDifficulty;

        $description = self::getStage($progress) === CaerbannogCaveStageEnum::Unexplored
            ? 'Lurking inside was an enormous bunny, easily the most terrifying creature living there! '
            : 'The enormous bunny was waiting for them! '
        ;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::HUNT, $success);

        if(!$success)
        {
            // losing counts as progress, so that players can find out (from the Expeditions page) that there's a rematch to be had
            if(self::getStage($progress) === CaerbannogCaveStageEnum::Unexplored)
                $this->expeditionLocationService->advance($progress, CaerbannogCaveStageEnum::BossBunny);

            return $this->flee($party, $description . 'It was far too powerful, and they were forced to flee!', 2);
        }

        $this->expeditionLocationService->complete($progress, CaerbannogCaveStageEnum::Complete, $party->leader->getPet());
        $this->expeditionPartyService->increaseEsteem($party, 12);

        $leader = $party->leader->getPet();
        $loot = $this->expeditionLootService->specialForLeader($party, $this->pickRandomItems(3), $this->getPossibleLoot());

        $activityLog = $this->createLog(
            $party,
            $description . 'It was a fierce battle, but ' . ActivityHelpers::PetName($combat->pet) . ' landed the final blow, and the bunny surrendered its Carrot Cap to ' . ActivityHelpers::PetName($leader) . '! ' . $this->expeditionLootService->describe($party, $loot)
        )->addInterestingness(PetActivityLogInterestingness::OneTimeQuestActivity);

        $this->inventoryService->petCollectsItem('Carrot Cap', $leader, $leader->getName() . ' got this from the Caerbannog Cave, by defeating the boss bunny!', $activityLog);
        $this->expeditionLootService->collect($party, $loot, '%pet% got this from the Caerbannog Cave, after defeating the boss bunny!', $activityLog);
        $this->expeditionPartyService->gainExp($party, 6, PetSkillEnum::Brawl, $activityLog);

        $this->unlockStyle($leader);

        return $activityLog;
    }

    private function fightOrdinaryBunny(ExpeditionParty $party): PetActivityLog
    {
        $roll = $this->expeditionPartyService->reliableSkillRoll($party, self::getCombatBonus(...))->roll;
        $success = $roll >= self::OrdinaryBunnyDifficulty;

        $description = 'They encountered one of the terrifying creatures living there';

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::HUNT, $success);

        if(!$success)
            return $this->flee($party, $description . ', and were forced to flee!', 1);

        // no special drops on holidays, or else the "correct" way to play is to never use Carrot Keys EXCEPT on holidays!
        $leaderLoot = match(true)
        {
            $roll >= 40 => [ ...$this->pickRandomItems(3), 'Blue Plastic Egg' ],
            $roll >= 25 => $this->pickRandomItems(4),
            $roll >= 15 => $this->pickRandomItems(3),
            default => $this->pickRandomItems(2),
        };

        $foundCap = false;
        $isLucky = false;

        if($this->rng->rngNextInt(1, self::CapChance1InX) === 1)
            $foundCap = true;
        else if($party->leader->getPet()->hasMerit(MeritEnum::LUCKY) && $this->rng->rngNextInt(1, self::CapChance1InX) === 1)
        {
            $foundCap = true;
            $isLucky = true;
        }

        if($foundCap)
            $leaderLoot[] = 'Carrot Cap';

        $exp = min(6, 2 + intdiv($roll - self::OrdinaryBunnyDifficulty, 5));
        $loot = $this->expeditionLootService->specialForLeader($party, $leaderLoot, $this->getPossibleLoot());

        $activityLog = $this->createLog($party, $description . ', and proved victorious! ' . $this->expeditionLootService->describe($party, $loot));

        if($foundCap)
            $activityLog->addInterestingness(PetActivityLogInterestingness::RareActivity);

        if($isLucky)
        {
            $activityLog
                ->appendEntry('(A Carrot Cap!? Lucky~!)')
                ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ PetActivityLogTagEnum::Lucky ]))
            ;
        }

        $this->expeditionLootService->collect($party, $loot, '%pet% looted this from the Caerbannog Cave.', $activityLog);
        $this->expeditionPartyService->increaseEsteem($party, (int)ceil($exp / 2) * 2);
        $this->expeditionPartyService->gainExp($party, $exp, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function flee(ExpeditionParty $party, string $description, int $exp): PetActivityLog
    {
        foreach($party->getPets() as $pet)
            $pet->increaseSafety(-2);

        $loot = $this->expeditionLootService->randomForEveryone($party, $this->getPossibleLoot());

        $activityLog = $this->createLog($party, $description . ' (They grabbed what they could on their way out, at least. ' . $this->expeditionLootService->describe($party, $loot) . ')');

        $this->expeditionLootService->collect($party, $loot, '%pet% looted this from the Caerbannog Cave.', $activityLog);
        $this->expeditionPartyService->gainExp($party, $exp, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function unlockStyle(Pet $leader): void
    {
        $leaderName = ActivityHelpers::PetName($leader);

        $this->hattierService->petMaybeUnlockAura(
            $leader,
            'of Caerbannog',
            'Defeating the boss bunny of the Caerbannog Cave left a real impression on ' . $leaderName . '... and their hat!',
            'Defeating the boss bunny of the Caerbannog Cave left a real impression on ' . $leaderName . '!',
            $leaderName . ' defeated the boss bunny of the Caerbannog Cave!'
        );
    }

    private static function getCombatBonus(ComputedPetSkills $pet): int
    {
        return $pet->getStrength()->getTotal() + $pet->getDexterity()->getTotal() + $pet->getBrawl()->getTotal();
    }

    /**
     * @return non-empty-list<string>
     */
    private function pickRandomItems(int $quantity): array
    {
        $possibleLoot = $this->getPossibleLoot();

        return array_map(fn() => $this->rng->rngNextFromArray($possibleLoot), range(1, $quantity));
    }

    /**
     * @return non-empty-list<string>
     */
    private function getPossibleLoot(): array
    {
        $wheatOrCorn = DateFunctions::isCornMoon($this->clock->now) ? 'Corn' : 'Wheat';

        return [ 'Carrot', 'Crooked Stick', $wheatOrCorn, $wheatOrCorn, 'Dandelion', 'Coriander Flower', 'Mint', 'Fluff' ];
    }

    private static function getStage(UserExpeditionLocation $progress): CaerbannogCaveStageEnum
    {
        return CaerbannogCaveStageEnum::from($progress->getStage()->value);
    }

    private function createLog(ExpeditionParty $party, string $description): PetActivityLog
    {
        $companions = $party->getPets();
        $leader = array_shift($companions);

        $entry =
            ActivityHelpers::PetName($leader) . ' used their Carrot Key to enter the Caerbannog Cave' .
            (count($companions) === 0 ? '' : ', and brought ' . ActivityHelpers::PetNames($companions) . ' along') .
            '. '
        ;

        return PetActivityLogFactory::createUnreadGroupLog($this->em, $party->getPets(), $entry . $description);
    }
}
