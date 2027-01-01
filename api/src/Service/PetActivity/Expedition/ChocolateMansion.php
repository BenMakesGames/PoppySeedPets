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
use App\Enum\ChocolateMansionStageEnum;
use App\Enum\MeritEnum;
use App\Enum\PetActivityLogInterestingness;
use App\Enum\PetActivityLogTagEnum;
use App\Enum\PetActivityStatEnum;
use App\Enum\PetBadgeEnum;
use App\Enum\PetSkillEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\StatusEffectEnum;
use App\Functions\ActivityHelpers;
use App\Functions\AdventureMath;
use App\Functions\EquipmentFunctions;
use App\Functions\PetActivityLogFactory;
use App\Functions\PetActivityLogTagHelpers;
use App\Functions\PetBadgeHelpers;
use App\Functions\StatusEffectHelpers;
use App\Model\ComputedPetSkills;
use App\Model\ExpeditionParty;
use App\Model\VampirePlanOutcome;
use App\Service\Clock;
use App\Service\FieldGuideService;
use App\Service\InventoryService;
use App\Service\IRandom;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Loot: every pet in the party gets ONE item. Really good stuff goes only to the leader, who gave up a Chocolate Key for
 * it; the other pets get something more modest.
 */
class ChocolateMansion
{
    private const array VampireStash = [ 'Blood Wine', 'Chocolate Wine', 'Ill-gotten Grains' ];

    private const int BonusForGettingTheJumpOnTheVampire = 10;

    public function __construct(
        private readonly IRandom $rng,
        private readonly InventoryService $inventoryService,
        private readonly EntityManagerInterface $em,
        private readonly FieldGuideService $fieldGuideService,
        private readonly Clock $clock,
        private readonly ExpeditionLocationService $expeditionLocationService,
        private readonly ExpeditionPartyService $expeditionPartyService,
        private readonly ExpeditionLootService $expeditionLootService,
        private readonly VampirePlanService $vampirePlanService
    )
    {
    }

    public function adventure(ComputedPetSkills $petWithSkills): void
    {
        $leader = $petWithSkills->getPet();
        $party = $this->expeditionPartyService->formParty($petWithSkills);
        $progress = $this->expeditionLocationService->beginExpedition($party->getExpeditionOwner(), ExpeditionLocationEnum::ChocolateMansion);

        // the key itself might be what makes a plan possible (by having a bonus that makes the leader pale, for example), so
        // check before breaking it
        $vampirePlans = $this->vampirePlanService->getPossiblePlans($party);

        EquipmentFunctions::destroyPetTool($this->em, $leader);

        $activityLog = $this->pickRoom($progress, $vampirePlans)($party, $progress);

        $activityLog
            ->addInterestingness(PetActivityLogInterestingness::UncommonActivity)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ ExpeditionLocationEnum::ChocolateMansion->getActivityLogTag(), PetActivityLogTagEnum::Adventure ]))
        ;

        $party->recordChanges($activityLog);

        $this->fieldGuideService->maybeUnlock($party->getExpeditionOwner(), 'Le Manoir de Chocolat', $this->getEntryDescription($party));

        if(AdventureMath::petAttractsBug($this->rng, $leader, 75))
            $this->inventoryService->petAttractsRandomBug($leader);
    }

    /**
     * Half of all trips go to wherever there's progress to be made; the rest revisit places that have been explored.
     *
     * @param non-empty-list<callable(): VampirePlanOutcome> $vampirePlans
     * @return callable(ExpeditionParty, UserExpeditionLocation): PetActivityLog
     */
    private function pickRoom(UserExpeditionLocation $progress, array $vampirePlans): callable
    {
        $stage = self::getStage($progress);

        $unresolved = match($stage)
        {
            ChocolateMansionStageEnum::Patio => [ $this->explorePatio(...) ],
            ChocolateMansionStageEnum::Gardens => [ $this->exploreGardens(...) ],
            ChocolateMansionStageEnum::Interior => [ $this->exploreParlor(...), $this->exploreMasterBedroom(...), $this->exploreStudy(...) ],
            ChocolateMansionStageEnum::Attic => [ $this->exploreAttic(...) ],
            ChocolateMansionStageEnum::Vampire => [
                fn(ExpeditionParty $party, UserExpeditionLocation $progress) => $this->fightVampire($party, $progress, $vampirePlans)
            ],
            ChocolateMansionStageEnum::Complete => [],
        };

        $explored = match($stage)
        {
            ChocolateMansionStageEnum::Patio => [],
            ChocolateMansionStageEnum::Gardens => [ $this->explorePatio(...) ],
            ChocolateMansionStageEnum::Interior => [ $this->explorePatio(...), $this->exploreGardens(...), $this->exploreFoyer(...) ],
            ChocolateMansionStageEnum::Attic => [
                $this->explorePatio(...), $this->exploreGardens(...), $this->exploreFoyer(...),
                $this->exploreParlor(...), $this->exploreMasterBedroom(...), $this->exploreStudy(...),
            ],
            ChocolateMansionStageEnum::Vampire => [
                $this->explorePatio(...), $this->exploreGardens(...), $this->exploreFoyer(...),
                $this->exploreParlor(...), $this->exploreMasterBedroom(...), $this->exploreStudy(...),
                $this->exploreAttic(...),
            ],
            ChocolateMansionStageEnum::Complete => [
                $this->explorePatio(...), $this->exploreGardens(...), $this->exploreFoyer(...),
                $this->exploreParlor(...), $this->exploreMasterBedroom(...), $this->exploreStudy(...),
                $this->exploreAttic(...), $this->exploreCellar(...),
            ],
        };

        if(count($explored) === 0 || (count($unresolved) > 0 && $this->rng->rngNextBool()))
            return $this->rng->rngNextFromArray($unresolved);

        return $this->rng->rngNextFromArray($explored);
    }

    private function explorePatio(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $isFirstVisit = self::getStage($progress) === ChocolateMansionStageEnum::Patio;

        $climber = array_find(
            $party->members,
            fn(ComputedPetSkills $p) => $this->rng->rngNextInt(1, 5) <= $p->getClimbingBonus()->getTotal()
        )?->getPet();

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, true);

        if($isFirstVisit)
        {
            $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Gardens);
            $description = 'They tried to enter the mansion\'s front door, but two, giant choco-steel bars blocked entry... ';
        }
        else
            $description = 'They explored the mansion\'s front patio. ';

        if($climber)
        {
            $climber->increaseEsteem($this->rng->rngNextInt(2, 4));

            $activityLog = $this->createLog(
                $party,
                $description . ActivityHelpers::PetName($climber) . ' climbed up to the roof of the mansion, and broke off some of its chocolate shingles.',
                [ PetActivityLogTagEnum::Gathering ]
            );

            $this->expeditionLootService->collect($party, $this->expeditionLootService->sameForEveryone($party, 'Chocolate Bar'), 'This "shingle" was broken off the roof of le Manoir de Chocolat.', $activityLog);

            return $activityLog;
        }

        if($this->rng->rngNextBool())
        {
            $activityLog = $this->createLog(
                $party,
                $description . 'While poking around, they kicked up a pile of finely-ground powder. They came home covered in the stuff, and shook it off in the kitchen. It\'s... probably still good?',
                [ PetActivityLogTagEnum::Gathering ]
            );

            $this->expeditionLootService->collect($party, $this->expeditionLootService->randomForEveryone($party, [ 'Cocoa Powder', 'Sugar' ]), '%pet% got dusted with this while exploring the front patio of le Manoir de Chocolat.', $activityLog);

            return $activityLog;
        }

        $combat = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getBrawl()->getTotal() + $p->getDexterity()->getTotal() + $p->getStamina()->getTotal());
        $description .= 'While they were poking around, a Chocolate Mastiff attacked! ';

        if($combat->roll > 15)
        {
            $activityLog = $this->createLog(
                $party,
                $description . self::getFighters($party) . ' fought back, and took a chunk out of the creature, forcing it to flee!',
                [ PetActivityLogTagEnum::Fighting ]
            );

            $this->expeditionLootService->collect(
                $party,
                $this->expeditionLootService->randomForEveryone($party, [
                    'Chocolate Bar',
                    'Orange Chocolate Bar', 'Orange Chocolate Bar',
                    'Spicy Chocolate Bar', 'Spicy Chocolate Bar',
                ]),
                'This was broken off of a Chocolate Mastiff at le Manoir de Chocolat.',
                $activityLog
            );

            $this->expeditionPartyService->gainExp($party, 2, PetSkillEnum::Brawl, $activityLog);
        }
        else
        {
            $activityLog = $this->createLog($party, $description . 'It gave chase, and they were forced to flee!', [ PetActivityLogTagEnum::Fighting ]);

            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Brawl, $activityLog);
        }

        return $activityLog;
    }

    private function exploreGardens(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $climber = array_find($party->members, fn(ComputedPetSkills $p) => $p->getClimbingBonus()->getTotal() > 0)?->getPet();
        $navigator = array_find($party->getPets(), fn(Pet $p) => $p->hasMerit(MeritEnum::EIDETIC_MEMORY));
        $gourmand = array_find($party->getPets(), fn(Pet $p) => $p->hasMerit(MeritEnum::GOURMAND) && $p->getFood() <= $p->getStomachSize() * 3 / 4);

        $tags = [ PetActivityLogTagEnum::Gathering ];
        $usedMerit = false;
        $success = true;
        $description = 'They explored the mansion\'s chocolate hedge maze. ';

        if($climber)
        {
            $minutes = $this->rng->rngNextInt(15, 30);
            $description .= ActivityHelpers::PetName($climber) . ' climbed over its walls, and led the way straight to the center! ';
        }
        else if($navigator)
        {
            $minutes = $this->rng->rngNextInt(15, 30);
            $description .= 'Finding the center was super-easy thanks to ' . ActivityHelpers::PetName($navigator) . '\'s Eidetic Memory! ';
            $usedMerit = true;
        }
        else if($gourmand)
        {
            $minutes = $this->rng->rngNextInt(30, 45);
            $description .= ActivityHelpers::PetName($gourmand) . ' ate a path straight to the center! ';
            $usedMerit = true;
            $tags[] = PetActivityLogTagEnum::Eating;
            $tags[] = PetActivityLogTagEnum::Gourmand;

            $gourmand->increaseFood($this->rng->rngNextInt(4, 8));
        }
        else
        {
            $minutes = $this->rng->rngNextInt(45, 60);
            $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getIntelligence()->getTotal());
            $success = $search->roll > 15;

            if($success)
                $description .= ActivityHelpers::PetName($search->pet) . ' eventually figured out how to get to its center! ';
            else
                $description .= 'Unfortunately, they got hopelessly lost...';
        }

        $this->expeditionPartyService->spendTime($party, $minutes, PetActivityStatEnum::GATHER, $success);

        if($success)
        {
            $description .= 'There was a chocolate fountain there, so they bottled some of the liquid.';

            if(self::getStage($progress) === ChocolateMansionStageEnum::Gardens)
            {
                $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Interior);
                $description .= ' While they were doing so, they spotted a lever. Pulling it, a large \\*CLANK\\* was heard coming from the front of the house!';
            }
        }

        $activityLog = $this->createLog($party, $description, $tags);

        if($success)
            $this->expeditionLootService->collect($party, $this->expeditionLootService->sameForEveryone($party, 'Chocolate Syrup'), '%pet% collected this from a chocolate fountain in the center of le Manoir de Chocolat\'s chocolate hedge maze.', $activityLog);

        if($usedMerit)
            $activityLog->addInterestingness(PetActivityLogInterestingness::ActivityUsingMerit);

        return $activityLog;
    }

    private function exploreFoyer(ExpeditionParty $party): PetActivityLog
    {
        $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getDexterity()->getTotal() + $p->getStealth()->getTotal() + $p->getGatheringBonus()->getTotal());
        $success = $search->roll >= 16;
        $searcher = ActivityHelpers::PetName($search->pet);

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, $success);

        $description = 'They spent some time snooping around the foyer. ';
        $searchedArmor = $this->rng->rngNextBool();
        $loot = $this->expeditionLootService->sameForEveryone($party, 'Chocolate Bar');

        if($search->roll <= 2)
        {
            foreach($party->getPets() as $pet)
                $pet->increaseSafety(-$this->rng->rngNextInt(3, 6));

            $description .= 'While there, a chocolate chandelier fell, almost hitting ' . $searcher . '! They grabbed some of its remains, and hightailed it out of there.';
            $comment = '%pet% recovered this from a chandelier that tried to fall on them?!';
        }
        else if($success)
        {
            if($searchedArmor)
            {
                $loot = $this->expeditionLootService->randomForEveryone($party, [
                    'Minor Scroll of Riches', 'Piece of Cetgueli\'s Map', 'Wings', 'Cast Net',
                    'Glowing Six-sided Die', 'Glowing Six-sided Die',
                ]);
                $description .= $searcher . ' opened the visor of a chocolate suit of armor, and discovered some things inside! ';
                $comment = '%pet% got this from a chocolate suit of armor.';
            }
            else
            {
                $loot = $this->expeditionLootService->randomForEveryone($party, [
                    'Pepperbox', 'Gold Bar', 'Warping Wand', 'XOR',
                    'Glowing Six-sided Die', 'Glowing Six-sided Die',
                ]);
                $description .= $searcher . ' noticed a chocolate grandfather clock had the wrong time, and fixed it. While they had it open, they discovered some things inside! ';
                $comment = '%pet% got this from a chocolate grandfather clock.';
            }

            $description .= $this->expeditionLootService->describe($party, $loot);
        }
        else
        {
            $search->pet->increaseEsteem(-2);

            if($searchedArmor)
            {
                $description .= $searcher . ' tried to open the visor of a chocolate suit of armor, but accidentally broke it, instead!';
                $comment = 'A piece broken off of a chocolate suit of armor.';
            }
            else
            {
                $description .= $searcher . ' noticed a chocolate grandfather clock had the wrong time, and tried to fix it, but accidentally broke it, instead!';
                $comment = 'A piece broken off of a chocolate grandfather clock.';
            }
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Gathering, PetActivityLogTagEnum::Stealth ]);

        $this->expeditionLootService->collect($party, $loot, $comment, $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Stealth, $activityLog);

        return $activityLog;
    }

    private function exploreParlor(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, true);

        $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Chocolate Cue Ball', 'Chocolate Wine' ]);

        $activityLog = $this->createLog(
            $party,
            'They entered a parlor, and looked around for anything interesting. A chocolate pool table and a wine rack caught their attention. ' . $this->expeditionLootService->describe($party, $loot),
            [ PetActivityLogTagEnum::Gathering, PetActivityLogTagEnum::Stealth ]
        );

        $this->expeditionLootService->collect($party, $loot, '%pet% found this in the parlor of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 2, PetSkillEnum::Stealth, $activityLog);

        if(self::getStage($progress) === ChocolateMansionStageEnum::Interior)
            $this->attemptPianoPuzzle($party, $progress, $activityLog);

        return $activityLog;
    }

    private function attemptPianoPuzzle(ExpeditionParty $party, UserExpeditionLocation $progress, PetActivityLog $activityLog): void
    {
        if(self::isInWereform($party))
        {
            $activityLog->appendEntry('The parlor also had a grand piano with some sheet music on it, but it\'s hard to play piano in wereform! After a few discordant smashes of the keys, they gave up.');

            return;
        }

        $music = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getIntelligence()->getTotal() + $p->getDexterity()->getTotal() + $p->getMusic()->getTotal());
        $musician = ActivityHelpers::PetName($music->pet);
        $description = 'The parlor also had a grand piano with some sheet music on it';

        if($music->roll <= 2)
        {
            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(5, 10), PetActivityStatEnum::OTHER, false);
            $activityLog->appendEntry($description . ', but the music was crazy-complicated, so they left it alone.');
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Music, $activityLog);

            return;
        }

        $success = $music->roll >= 15;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(15, 30), PetActivityStatEnum::OTHER, $success);

        if($success)
        {
            $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Attic);
            $this->expeditionPartyService->increaseEsteem($party, 8);
            $activityLog->appendEntry($description . '. ' . $musician . ' played it, producing a Music Note; when they had finished, a strange "click" was heard from somewhere above. The door to the attic was unlocked! (A dungeon puzzle!?)');
        }
        else
            $activityLog->appendEntry($description . '. ' . $musician . ' tried to play it, but couldn\'t get past a tricky part in the middle. They produced a Music Note, but ultimately had to give up, and move on.');

        $this->inventoryService->petCollectsItem('Music Note', $music->pet, $music->pet->getName() . ' created this while playing a piano in the parlor of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Music, $activityLog);
    }

    private function exploreMasterBedroom(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() * 2 + $p->getStealth()->getTotal() + $p->getGatheringBonus()->getTotal());
        $success = $search->roll >= 20;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, $success);

        $description = 'They entered the master bedroom, and searched for anything interesting';

        if($success)
        {
            $loot = $this->expeditionLootService->specialForLeader($party, [ 'Chocolate Chest' ], [ 'Chocolate-stained Cloth', 'Chocolate Bar' ]);
            $description .= '. Underneath the bed, ' . ActivityHelpers::PetName($search->pet) . ' found a Chocolate Chest!';
        }
        else
        {
            $loot = $this->expeditionLootService->sameForEveryone($party, 'Chocolate-stained Cloth');
            $description .= ', but just found a bunch of Chocolate-stained Cloth...';
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Gathering, PetActivityLogTagEnum::Stealth ]);

        $this->expeditionLootService->collect($party, $loot, '%pet% got this from the master bedroom of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Stealth, $activityLog);

        if($search->roll >= 25 && self::getStage($progress) === ChocolateMansionStageEnum::Interior)
        {
            $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Attic);
            $this->expeditionPartyService->increaseEsteem($party, 8);
            $activityLog->appendEntry('While they were poking around, ' . ActivityHelpers::PetName($search->pet) . ' found a secret passage to the mansion\'s attic, and unlocked its door before returning home!');
        }

        return $activityLog;
    }

    private function exploreStudy(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getDexterity()->getTotal() + $p->getStealth()->getTotal() + $p->getGatheringBonus()->getTotal());
        $success = $search->roll >= 15;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, $success);

        $description = 'They entered a large study, and searched the shelves for anything interesting';

        if($success)
        {
            $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Tiny Scroll of Resources', 'Le Chocolat', 'Scroll of Chocolate' ]);
            $description .= '. Most of the books just broke into chocolate, but not all of them! ' . $this->expeditionLootService->describe($party, $loot);
        }
        else
        {
            $loot = $this->expeditionLootService->sameForEveryone($party, 'Chocolate Bar');
            $description .= ', but every book they checked broke into pieces of chocolate!';
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Gathering, PetActivityLogTagEnum::Stealth ]);

        $this->expeditionLootService->collect($party, $loot, '%pet% got this from the study of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Stealth, $activityLog);

        if(self::getStage($progress) === ChocolateMansionStageEnum::Interior)
            $this->attemptChemistryPuzzle($party, $progress, $activityLog);

        return $activityLog;
    }

    private function attemptChemistryPuzzle(ExpeditionParty $party, UserExpeditionLocation $progress, PetActivityLog $activityLog): void
    {
        if(self::isInWereform($party))
        {
            $activityLog->appendEntry('One of the tables in the study was littered with notes, bottles, and chemistry equipment, but it\'s hard to do delicate science in wereform! After breaking a few of the bottles, they gave up.');

            return;
        }

        $science = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getIntelligence()->getTotal() + $p->getScience()->getTotal());
        $scientist = ActivityHelpers::PetName($science->pet);

        $activityLog
            ->appendEntry('One of the tables in the study was littered with notes, bottles, and chemistry equipment.')
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ PetActivityLogTagEnum::Physics ]))
        ;

        if($science->roll <= 2)
        {
            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(5, 10), PetActivityStatEnum::PROGRAM, false);
            $activityLog->appendEntry('They weren\'t sure what to make of it.');
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Science, $activityLog);

            return;
        }

        $success = $science->roll >= 15;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(15, 30), PetActivityStatEnum::PROGRAM, $success);

        if($success)
        {
            $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Attic);
            $this->expeditionPartyService->increaseEsteem($party, 8);
            $activityLog->appendEntry($scientist . ' realized it was some kind of "dungeon puzzle". After following the instructions, they produced a liquid which puffed away immediately, and a strange "click" was heard from somewhere above. The door to the attic was unlocked! (Dungeon puzzle!)');
        }
        else
        {
            $activityLog->appendEntry($scientist . ' realized it was some kind of "dungeon puzzle", but after following the instructions, they were left with some Useless Fizz. (Must have messed something up!)');
            $this->inventoryService->petCollectsItem('Useless Fizz', $science->pet, $science->pet->getName() . ' created this while trying to do some SCIENCE.', $activityLog);
        }

        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Science, $activityLog);
    }

    private function exploreAttic(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $stage = self::getStage($progress);
        $listening = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getArcana()->getTotal());
        $success = $listening->roll >= 15;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, $success);

        $description = 'They entered the attic, where a sorrowful spectre was drifting among the dusty furniture. ';

        if($stage !== ChocolateMansionStageEnum::Attic)
            $description .= 'It was a different spectre from last time! ';

        $description .= 'They sat with it, and listened. ';

        if(!$success)
        {
            $activityLog = $this->createLog(
                $party,
                $description . 'Its whispers were too faint to make out, though, and before long it faded away. They gathered up some Chocolate-stained Cloth, and headed home.',
                [ PetActivityLogTagEnum::The_Umbra ]
            );

            $this->expeditionLootService->collect($party, $this->expeditionLootService->sameForEveryone($party, 'Chocolate-stained Cloth'), '%pet% found this in the attic of le Manoir de Chocolat.', $activityLog);
            $this->expeditionPartyService->gainExp($party, 2, PetSkillEnum::Arcana, $activityLog);

            return $activityLog;
        }

        if($stage === ChocolateMansionStageEnum::Attic)
        {
            $this->expeditionLocationService->advance($progress, ChocolateMansionStageEnum::Vampire);
            $description .= ActivityHelpers::PetName($listening->pet) . ' caught its every whisper: long ago, it was a guest of the mansion... until a vampire, who still lurks in the cellar, made a victim of it! It wasn\'t the first, nor the last. The spectre gestured, and the door to the cellar creaked open. ';
        }
        else if($stage === ChocolateMansionStageEnum::Complete)
            $description .= 'It, too, was a victim of the vampire, and it thanked them for defeating the monster! ';
        else
            $description .= 'It, too, was a victim of the vampire, and it wished them luck in defeating the monster! ';

        $hat = $this->rng->rngNextFromArray([ 'Chocolate Feather Bonnet', 'Chocolate Top Hat' ]);
        $loot = $this->expeditionLootService->specialForLeader($party, [ $hat ], [ 'Quintessence' ]);
        $description .= 'Before fading away, it gave its ' . $hat . ' to ' . ActivityHelpers::PetName($party->leader->getPet()) . '.';

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::The_Umbra ]);

        foreach($party->getPets() as $pet)
            $pet->increaseLove($this->rng->rngNextInt(2, 4));

        $this->expeditionLootService->collect($party, $loot, '%pet% got this after listening to a spectre in the attic of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 3, PetSkillEnum::Arcana, $activityLog);

        if($hat === 'Chocolate Feather Bonnet')
            PetBadgeHelpers::awardBadge($this->em, $party->leader->getPet(), PetBadgeEnum::FoundAChocolateFeatherBonnet, $activityLog);

        return $activityLog;
    }

    /**
     * The finale! Each player only gets to do this once (though their pets might help out with another player's).
     *
     * @param non-empty-list<callable(): VampirePlanOutcome> $vampirePlans
     */
    private function fightVampire(ExpeditionParty $party, UserExpeditionLocation $progress, array $vampirePlans): PetActivityLog
    {
        $combat = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getStrength()->getTotal() + $p->getDexterity()->getTotal() + $p->getBrawl(false)->getTotal());
        $fighter = ActivityHelpers::PetName($combat->pet);
        $plan = $this->rng->rngNextFromArray($vampirePlans)();

        $description = 'They snuck down into the cellar, where the vampire was lurking! ' . $plan->description;
        $roll = $combat->roll + ($plan->gotTheJumpOnTheVampire ? self::BonusForGettingTheJumpOnTheVampire : 0);
        $success = $roll >= 20;
        $isBitten =
            !$success &&
            $combat->roll < 2 &&
            $this->clock->getMonthAndDay() >= 1000 && $this->clock->getMonthAndDay() < 1200 &&
            !StatusEffectHelpers::isImmuneToStatusEffect($combat->pet, StatusEffectEnum::BittenByAVampire)
        ;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::HUNT, $success);

        if($success)
        {
            $this->expeditionLocationService->complete($progress, ChocolateMansionStageEnum::Complete, $party->leader->getPet());
            $this->expeditionPartyService->increaseEsteem($party, 12);

            $loot = $this->expeditionLootService->randomForEveryone($party, self::VampireStash);
            $description .= 'It was a fierce battle, but ' . $fighter . ' landed the final blow, and the vampire crumbled into cocoa powder! From somewhere far above, there came a chorus of ghostly cheers. Before heading home, they helped themselves to the vampire\'s stash. ' . $this->expeditionLootService->describe($party, $loot);

            $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Fighting ])
                ->addInterestingness(PetActivityLogInterestingness::OneTimeQuestActivity)
            ;

            $this->expeditionLootService->collect($party, $loot, '%pet% took this from the cellar of le Manoir de Chocolat, after defeating the vampire that lived there!', $activityLog);
        }
        else
        {
            foreach($party->getPets() as $pet)
                $pet->increaseSafety(-3);

            $description .= self::getFighters($party) . ' fought hard, but the vampire was too powerful, and they were forced to flee';

            if($isBitten)
            {
                $combat->pet->increaseSafety(-3);
                StatusEffectHelpers::applyStatusEffect($this->em, $combat->pet, StatusEffectEnum::BittenByAVampire, 1);
                $description .= '... but not before ' . $fighter . ' got bitten! (Uh oh!)';
            }
            else
                $description .= '!';

            $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Fighting ]);
        }

        $this->expeditionPartyService->gainExp($party, $success ? 3 : 2, PetSkillEnum::Brawl, $activityLog);

        foreach($plan->deceivers as $pet)
            PetBadgeHelpers::awardBadge($this->em, $pet, PetBadgeEnum::DeceivedAVampire, $activityLog);

        return $activityLog;
    }

    private function exploreCellar(ExpeditionParty $party): PetActivityLog
    {
        $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal() + $p->getStrength()->getTotal() + $p->getGatheringBonus()->getTotal());
        $success = $search->roll >= 12;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::GATHER, $success);

        $description = 'They explored the cellar. With the vampire gone, it was quiet, and almost cozy. ';

        if($success)
        {
            $loot = $this->expeditionLootService->randomForEveryone($party, self::VampireStash);
            $description .= ActivityHelpers::PetName($search->pet) . ' found some of the vampire\'s old stash behind a loose brick of chocolate. ' . $this->expeditionLootService->describe($party, $loot);
        }
        else
        {
            $loot = $this->expeditionLootService->sameForEveryone($party, 'Chocolate Bar');
            $description .= 'They didn\'t find anything but empty bottles, so they broke some chocolate off the walls, instead.';
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Gathering ]);

        $this->expeditionLootService->collect($party, $loot, '%pet% got this from the cellar of le Manoir de Chocolat.', $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 2 : 1, PetSkillEnum::Stealth, $activityLog);

        return $activityLog;
    }

    private static function getStage(UserExpeditionLocation $progress): ChocolateMansionStageEnum
    {
        return ChocolateMansionStageEnum::from($progress->getStage()->value);
    }

    /**
     * For starting a sentence about something the whole party did.
     */
    private static function getFighters(ExpeditionParty $party): string
    {
        return count($party->members) > 1 ? 'They' : ActivityHelpers::PetName($party->leader->getPet());
    }

    private static function isInWereform(ExpeditionParty $party): bool
    {
        // werecreatures only go on expeditions with other werecreatures, so checking the leader is enough
        return $party->leader->getPet()->hasStatusEffect(StatusEffectEnum::Wereform);
    }

    private function getEntryDescription(ExpeditionParty $party): string
    {
        $pets = $party->getPets();
        $leader = ActivityHelpers::PetName(array_shift($pets));

        if(count($pets) === 0)
            return $leader . ' used (and broke) their Chocolate Key to open the gates of le Manoir de Chocolat. ';

        return $leader . ' used (and broke) their Chocolate Key to open the gates of le Manoir de Chocolat, and brought ' . ActivityHelpers::PetNames($pets) . ' along. ';
    }

    /**
     * @param string[] $tags
     */
    private function createLog(ExpeditionParty $party, string $description, array $tags): PetActivityLog
    {
        return PetActivityLogFactory::createUnreadGroupLog($this->em, $party->getPets(), $this->getEntryDescription($party) . $description)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, $tags))
        ;
    }
}
