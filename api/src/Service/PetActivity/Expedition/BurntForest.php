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

use App\Entity\Inventory;
use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\User;
use App\Entity\UserExpeditionLocation;
use App\Enum\ActivityPersonalityEnum;
use App\Enum\BurntForestStageEnum;
use App\Enum\MeritEnum;
use App\Enum\PetActivityLogInterestingness;
use App\Enum\PetActivityLogTagEnum;
use App\Enum\PetActivityStatEnum;
use App\Enum\PetBadgeEnum;
use App\Enum\PetSkillEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\StatusEffectEnum;
use App\Enum\UnlockableFeatureEnum;
use App\Functions\ActivityHelpers;
use App\Functions\InventoryHelpers;
use App\Functions\NumberFunctions;
use App\Functions\PetActivityLogFactory;
use App\Functions\PetActivityLogTagHelpers;
use App\Functions\PetBadgeHelpers;
use App\Functions\StatusEffectHelpers;
use App\Functions\UserQuestRepository;
use App\Model\ComputedPetSkills;
use App\Model\PetChanges;
use App\Model\ExpeditionParty;
use App\Model\ExpeditionPartyRoll;
use App\Service\FieldGuideService;
use App\Service\HattierService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetActivity\IPetActivity;
use App\Service\PetExperienceService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Once called Valnötvale, until a meteor struck. See the "Burnt Forest" field guide entry.
 */
class BurntForest implements IPetActivity
{
    private const string RequiredBonus = 'Burnt';

    public function __construct(
        private readonly IRandom $rng,
        private readonly InventoryService $inventoryService,
        private readonly PetExperienceService $petExperienceService,
        private readonly EntityManagerInterface $em,
        private readonly FieldGuideService $fieldGuideService,
        private readonly HattierService $hattierService,
        private readonly ExpeditionLocationService $expeditionLocationService,
        private readonly ExpeditionPartyService $expeditionPartyService,
        private readonly ExpeditionLootService $expeditionLootService
    )
    {
    }

    public function preferredWithFullHouse(): bool { return false; }

    public function groupKey(): string { return 'burntForest'; }

    public function groupDesire(ComputedPetSkills $petWithSkills): int
    {
        $pet = $petWithSkills->getPet();
        $tool = self::getBurntTool($pet);

        if(!$tool)
            return 0;

        $desire = $petWithSkills->getStamina()->getTotal() + $petWithSkills->getIntelligence()->getTotal() + $petWithSkills->getArcana()->getTotal() + $petWithSkills->getUmbraBonus()->getTotal();

        if($tool->getItem()->getTool())
            $desire += $tool->getItem()->getTool()->getArcana() + $tool->getItem()->getTool()->getUmbra();

        if($pet->hasActivityPersonality(ActivityPersonalityEnum::Umbra))
            $desire += 4;
        else
            $desire += $this->rng->rngNextInt(1, 4);

        return max([
            (int)ceil($desire * $pet->getPsychedelic() * 2 / $pet->getMaxPsychedelic()),
            $desire
        ]);
    }

    public function possibilities(ComputedPetSkills $petWithSkills): array
    {
        if(!self::getBurntTool($petWithSkills->getPet()))
            return [];

        return [ $this->run(...) ];
    }

    public function run(ComputedPetSkills $petWithSkills): PetActivityLog
    {
        $leader = $petWithSkills->getPet();
        $tool = self::getBurntTool($leader) ?? throw new \LogicException('Only pets with a Burnt tool can visit the Burnt Forest.');

        if($this->toolLosesItsBonus($petWithSkills))
        {
            $changes = new PetChanges($leader);
            $entryDescription = $this->getEntryDescription(new ExpeditionParty($petWithSkills, [])); // names the tool, so must come before it changes

            $activityLog = $this->breakToolBonus($leader, $tool)
                ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ ExpeditionLocationEnum::BurntForest->getActivityLogTag(), PetActivityLogTagEnum::Adventure ]))
            ;

            $this->fieldGuideService->maybeUnlock($leader->getOwner(), 'Burnt Forest', $entryDescription);

            PetBadgeHelpers::awardBadge($this->em, $leader, PetBadgeEnum::VisitedTheBurntForest, $activityLog);

            return $activityLog->setChanges($leader, $changes->compare($leader));
        }

        $party = $this->expeditionPartyService->formParty($petWithSkills);
        $progress = $this->expeditionLocationService->beginExpedition($party->getExpeditionOwner(), ExpeditionLocationEnum::BurntForest);

        $activityLog = $this->pickEncounter($progress)($party, $progress)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [
                ExpeditionLocationEnum::BurntForest->getActivityLogTag(),
                PetActivityLogTagEnum::The_Umbra,
                PetActivityLogTagEnum::Adventure,
            ]))
        ;

        $this->fieldGuideService->maybeUnlock($party->getExpeditionOwner(), 'Burnt Forest', $this->getEntryDescription($party));

        foreach($party->getPets() as $pet)
            PetBadgeHelpers::awardBadge($this->em, $pet, PetBadgeEnum::VisitedTheBurntForest, $activityLog);

        $party->recordChanges($activityLog);

        return $activityLog;
    }

    private static function getBurntTool(Pet $pet): ?Inventory
    {
        $tool = $pet->getTool();

        return $tool?->getEnchantment()?->getName() === self::RequiredBonus ? $tool : null;
    }

    private function toolLosesItsBonus(ComputedPetSkills $petWithSkills): bool
    {
        $skill = (int)((
            $petWithSkills->getStrength()->getTotal() +
            $petWithSkills->getBrawl()->getTotal() +
            $petWithSkills->getIntelligence()->getTotal() +
            $petWithSkills->getArcana()->getTotal()
        ) / 2);

        $maxRoll = NumberFunctions::clamp(10 + $skill - $petWithSkills->getPet()->getAlcohol() + $petWithSkills->getUmbraBonus()->getTotal(), 1, 15);

        return in_array($this->rng->rngNextInt(1, $maxRoll), [ 12, 13 ], true);
    }

    private function breakToolBonus(Pet $pet, Inventory $tool): PetActivityLog
    {
        $petName = ActivityHelpers::PetName($pet);
        $toolName = $tool->getItem()->getName();

        $activityLog = PetActivityLogFactory::createUnreadLog($this->em, $pet, $petName . ' tried to visit the Burnt Forest, but a crack of light appeared on ' . $toolName . ', and it lost its "' . self::RequiredBonus . '" bonus! Before the crack faded, a strange piece of paper slipped out of it...')
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ PetActivityLogTagEnum::The_Umbra ]))
        ;

        $this->petExperienceService->gainExp($pet, 1, [ PetSkillEnum::Arcana ], $activityLog);

        $this->inventoryService->petCollectsItem('Fairy\'s Scroll', $pet, 'This slipped out of a crack of light in ' . $pet->getName() . '\'s ' . $toolName . '...', $activityLog);

        $this->petExperienceService->spendTime($pet, $this->rng->rngNextInt(30, 45), PetActivityStatEnum::OTHER, true);

        InventoryHelpers::removeEnchantment($this->em, $tool);

        return $activityLog;
    }

    /**
     * @return callable(ExpeditionParty, UserExpeditionLocation): PetActivityLog
     */
    private function pickEncounter(UserExpeditionLocation $progress): callable
    {
        [ $next, $explored ] = match(self::getStage($progress))
        {
            BurntForestStageEnum::Ashes => [
                $this->searchTheAshes(...),
                [],
            ],
            BurntForestStageEnum::WoundedFairy => [
                $this->helpAFairy(...),
                [ $this->searchTheAshes(...) ],
            ],
            BurntForestStageEnum::BurningTree => [
                $this->findABurningTree(...),
                [ $this->searchTheAshes(...), $this->helpAFairy(...) ],
            ],
            BurntForestStageEnum::Tentacles => [
                $this->fightTentacles(...),
                [ $this->searchTheAshes(...), $this->helpAFairy(...), $this->findABurningTree(...) ],
            ],
            BurntForestStageEnum::Crater => [
                $this->exploreTheCrater(...),
                [ $this->searchTheAshes(...), $this->helpAFairy(...), $this->findABurningTree(...), $this->fightTentacles(...) ],
            ],
            BurntForestStageEnum::Tear => [
                $this->closeTheTear(...),
                [ $this->searchTheAshes(...), $this->helpAFairy(...), $this->findABurningTree(...), $this->fightTentacles(...), $this->exploreTheCrater(...) ],
            ],
            BurntForestStageEnum::Complete => [
                null,
                [ $this->wanderAmongTheSaplings(...), $this->helpAFairy(...), $this->visitTheTree(...), $this->findAStrayTentacle(...), $this->searchTheCrater(...) ],
            ],
        };

        if($next !== null && (count($explored) === 0 || $this->rng->rngNextBool()))
            return $next;

        return $this->rng->rngNextFromArray($explored);
    }

    private function searchTheAshes(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        if(self::getStage($progress) === BurntForestStageEnum::Ashes)
        {
            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);
            $this->expeditionLocationService->advance($progress, BurntForestStageEnum::WoundedFairy);

            $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Charcoal', 'Crooked Stick' ]);

            $activityLog = $this->createLog(
                $party,
                'At first, all they found were ashes... but then they heard a faint whimper, and followed it to a wounded fairy, sheltering beneath a fallen tree! They didn\'t have anything to treat its wounds with, so they\'ll have to come back better prepared. On the way home, ' . $this->expeditionLootService->describe($party, $loot),
                [ PetActivityLogTagEnum::Fae_kind ]
            );

            $this->expeditionLootService->collect($party, $loot, '%pet% found this in the ashes of the Burnt Forest.', $activityLog);
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

            return $activityLog;
        }

        $search = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getPerception()->getTotal());

        if($search->roll < 7)
        {
            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(30, 60), PetActivityStatEnum::UMBRA, false);

            return $this->createLog($party, 'They searched around, but all they found were ashes...', [])
                ->setIcon('icons/activity-logs/confused')
            ;
        }

        return $this->findOddsAndEnds($party, 'They explored for a while. They didn\'t encounter anything _super_ weird, but they did find some odds and ends. ', [
            'Charcoal', 'Charcoal',
            'Crooked Stick',
            'Chanterelle',
            'Iron Ore',
            'Silica Grounds',
            'Grandparoot',
            $this->rng->rngNextFromArray([ 'Glowing Four-sided Die', 'Glowing Six-sided Die' ]),
        ]);
    }

    private function wanderAmongTheSaplings(ExpeditionParty $party): PetActivityLog
    {
        return $this->findOddsAndEnds($party, 'Green saplings are growing among the ashes, now! They wandered between them for a while, and found some odds and ends. ', [
            'Blackberries', 'Blueberries',
            'Chanterelle', 'Toadstool',
            'Red Clover', 'Viscaria', 'Purple Violet',
            'Witch-hazel',
            'Grandparoot',
            $this->rng->rngNextFromArray([ 'Glowing Four-sided Die', 'Glowing Six-sided Die' ]),
        ]);
    }

    /**
     * @param non-empty-list<string> $possibleLoot
     */
    private function findOddsAndEnds(ExpeditionParty $party, string $description, array $possibleLoot): PetActivityLog
    {
        $loot = $this->expeditionLootService->randomForEveryone($party, $possibleLoot);

        if($this->rng->rngNextInt(1, 2000) < $party->leader->getPerception()->getTotal())
        {
            $loot = $this->expeditionLootService->specialForLeader($party, [ 'Striped Microcline' ], $possibleLoot);
            $party->leader->getPet()->increaseEsteem(4);
        }

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);

        $activityLog = $this->createLog($party, $description . $this->expeditionLootService->describe($party, $loot), [ PetActivityLogTagEnum::Gathering ]);

        $this->expeditionLootService->collect($party, $loot, '%pet% found this while exploring the Burnt Forest.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

        return $activityLog;
    }

    private function helpAFairy(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $stage = self::getStage($progress);
        $healing = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getArcana()->getTotal() + $p->getIntelligence()->getTotal() + $p->getDexterity()->getTotal());
        $success = $healing->roll >= 11;

        $this->expeditionPartyService->spendTime($party, $success ? $this->rng->rngNextInt(45, 60) : $this->rng->rngNextInt(30, 45), PetActivityStatEnum::UMBRA, $success);

        $description = match($stage)
        {
            BurntForestStageEnum::WoundedFairy => 'They returned to the wounded fairy',
            BurntForestStageEnum::Complete => 'They found a fairy who\'d been hurt while planting new saplings',
            default => 'They found another wounded fairy',
        };

        if(!$success)
        {
            $activityLog = $this->createLog($party, $description . ', but weren\'t able to help. The fairy thanked them for trying, anyway...', [ PetActivityLogTagEnum::Fae_kind ]);
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

            return $activityLog;
        }

        $description .= ', and ' . ActivityHelpers::PetName($healing->pet) . ' bandaged it up! Thankful, the fairy cast a minor blessing on ' . ActivityHelpers::PetNames($party->getPets());

        $owner = $party->getExpeditionOwner();

        if($owner->hasUnlockedFeature(UnlockableFeatureEnum::Basement) && $owner->getBasementSize() < User::MaxBasementSize)
        {
            $owner->increaseBasementSize(10);
            $description .= ', AND on ' . ActivityHelpers::UserNamePossessive($owner) . ' Basement - it can now hold ' . $owner->getBasementSize() . ' items';
        }

        $description .= '!';

        if($stage === BurntForestStageEnum::WoundedFairy)
        {
            $this->expeditionLocationService->advance($progress, BurntForestStageEnum::BurningTree);
            $description .= ' Then it pointed deeper into the forest, where smoke was still rising...';
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Fae_kind ]);

        foreach($party->getPets() as $pet)
        {
            StatusEffectHelpers::applyStatusEffect($this->em, $pet, $this->rng->rngNextFromArray([
                StatusEffectEnum::Inspired, StatusEffectEnum::Oneiric, StatusEffectEnum::ExtraExtroverted
            ]), 4 * 60);

            $pet->increaseEsteem($this->rng->rngNextInt(1, 2));
        }

        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

        // triggers Hyssop letter #1
        $this->allowFairyLetter($owner, 1);

        return $activityLog;
    }

    private function findABurningTree(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $stage = self::getStage($progress);

        $description = $stage === BurntForestStageEnum::BurningTree
            ? 'They followed the smoke, and found a fire spirit burning a still-living tree! '
            : 'They found another fire spirit burning a still-living tree! '
        ;

        $search = $this->rollToFindCharcoal($party);

        if($search->roll >= 15)
        {
            $loot = $this->getTreeGifts($party);
            $description .= ActivityHelpers::PetName($search->pet) . ' found a piece of Charcoal, and convinced the spirit to eat that, instead. Grateful, the tree offered them gifts: ' . $this->expeditionLootService->describe($party, $loot);

            if($stage === BurntForestStageEnum::BurningTree)
            {
                $this->expeditionLocationService->advance($progress, BurntForestStageEnum::Tentacles);
                $description .= ' As the spirit ate, it kept glancing toward the center of the forest. Whatever started these fires must be there!';
            }

            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);

            $activityLog = $this->createLog($party, $description, []);

            $this->receiveTreeGifts($party, $loot, $activityLog);
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);
            $this->fireSpiritMaybeFollowsLeaderHome($party);

            // triggers Hyssop letter #2
            $this->allowFairyLetter($party->getExpeditionOwner(), 2);

            return $activityLog;
        }

        // without any Charcoal, the fire can still be put out... but the spirit will still be hungry
        $firefighting = $this->rollToFight($party);
        $success = $firefighting->roll >= 15;

        $description .= 'They looked for a piece of Charcoal to distract the spirit with, but couldn\'t find any... ';

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, $success);

        if($success)
        {
            $loot = $this->getTreeGifts($party);

            $activityLog = $this->createLog(
                $party,
                $description . 'so they chased it off, and put the fire out! Grateful, the tree offered them gifts: ' . $this->expeditionLootService->describe($party, $loot) . ' (That spirit still looked hungry, though...)',
                [ PetActivityLogTagEnum::Fighting ]
            );

            $this->receiveTreeGifts($party, $loot, $activityLog);
        }
        else
        {
            $activityLog = $this->createLog(
                $party,
                $description . 'and by the time they chased it off, the tree was already dead.',
                [ PetActivityLogTagEnum::Fighting ]
            );

            foreach($party->getPets() as $pet)
                $pet->increaseEsteem(-$this->rng->rngNextInt(2, 4));
        }

        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function visitTheTree(ExpeditionParty $party): PetActivityLog
    {
        $loot = $this->getTreeGifts($party);
        $search = $this->rollToFindCharcoal($party);
        $foundCharcoal = $search->roll >= 15;

        $description = 'They visited the tree they\'d saved. The fire spirit was there, too, keeping warm in a little ring of stones! ';

        if($foundCharcoal)
            $description .= ActivityHelpers::PetName($search->pet) . ' found some Charcoal for it to snack on. ';

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);

        $activityLog = $this->createLog($party, $description . 'Before they left, the tree offered them gifts: ' . $this->expeditionLootService->describe($party, $loot), []);

        $this->receiveTreeGifts($party, $loot, $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

        if($foundCharcoal)
            $this->fireSpiritMaybeFollowsLeaderHome($party);

        return $activityLog;
    }

    private function fightTentacles(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $isFirstTime = self::getStage($progress) === BurntForestStageEnum::Tentacles;
        $success = $this->rollToFight($party)->roll >= 12;

        $description = $isFirstTime
            ? 'They headed for the center of the forest, but were ambushed by a mass of flaming tentacles! '
            : 'They were ambushed by a mass of flaming tentacles! '
        ;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, $success);

        if(!$success)
            return $this->fleeFromTentacles($party, $description, 15);

        $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Tentacle', 'Tentacle', 'Quintessence' ]);
        $description .= 'They beat the tentacles back! ' . $this->expeditionLootService->describe($party, $loot) . $this->describeBurns($this->burnPets($party, 10, 2, 4));

        if($isFirstTime)
        {
            $this->expeditionLocationService->advance($progress, BurntForestStageEnum::Crater);
            $description .= ' The tentacles slithered away, leaving a trail of scorched earth behind them...';
        }

        $activityLog = $this->createLog($party, $description, [ PetActivityLogTagEnum::Fighting, PetActivityLogTagEnum::Heatstroke ]);

        foreach($party->getPets() as $pet)
            $pet->increaseEsteem($this->rng->rngNextInt(2, 4));

        $this->expeditionLootService->collect($party, $loot, '%pet% received this by defeating a mass of flaming tentacles in the Burnt Forest!', $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function findAStrayTentacle(ExpeditionParty $party): PetActivityLog
    {
        $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Tentacle', 'Tentacle', 'Quintessence' ]);

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);

        $activityLog = $this->createLog(
            $party,
            'They found a few stray tentacles, which must have been left behind when the tear closed. They were still smoldering a bit, but didn\'t put up much of a fight! ' . $this->expeditionLootService->describe($party, $loot),
            [ PetActivityLogTagEnum::Fighting ]
        );

        $this->expeditionLootService->collect($party, $loot, '%pet% got this from some stray tentacles in the Burnt Forest.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function exploreTheCrater(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $isFirstTime = self::getStage($progress) === BurntForestStageEnum::Crater;
        $harvesting = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getArcana()->getTotal() + $p->getIntelligence()->getTotal() + $p->getDexterity()->getTotal());
        $success = $harvesting->roll >= 13;

        $description = $isFirstTime
            ? 'They followed the trail of scorched earth to an enormous crater. At the bottom, where a meteor must have struck, was a tear in the fabric of reality! '
            : 'They returned to the crater, and the tear in the fabric of reality. '
        ;

        $this->expeditionPartyService->spendTime($party, $success ? $this->rng->rngNextInt(45, 60) : $this->rng->rngNextInt(30, 45), PetActivityStatEnum::UMBRA, $success);

        if(!$success)
        {
            $activityLog = $this->createLog($party, $description . 'They thought about harvesting some Quintessence, but were worried about getting unraveled, themselves!', []);
            $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

            return $activityLog;
        }

        $loot = $this->expeditionLootService->sameForEveryone($party, 'Quintessence');
        $description .= 'It was a little intimidating, but they managed to harvest some Quintessence!';

        if($isFirstTime)
        {
            $this->expeditionLocationService->advance($progress, BurntForestStageEnum::Tear);
            $description .= ' While they worked, ' . ActivityHelpers::PetName($harvesting->pet) . ' caught a glimpse of the other side: something huge, scaly, and on fire was trying to squeeze its way through!';
        }

        $activityLog = $this->createLog($party, $description, []);

        $this->expeditionLootService->collect($party, $loot, '%pet% got this in the Burnt Forest, from a tear in the fabric of reality.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

        return $activityLog;
    }

    /**
     * The finale: win the fight, AND close the tear.
     */
    private function closeTheTear(ExpeditionParty $party, UserExpeditionLocation $progress): PetActivityLog
    {
        $description = 'They returned to the crater. A mass of flaming, scaly tentacles was pouring out of the tear! ';
        $wonFight = $this->rollToFight($party)->roll >= 16;

        if(!$wonFight)
        {
            $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, false);

            return $this->fleeFromTentacles($party, $description, 20);
        }

        $closing = $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getArcana()->getTotal() + $p->getIntelligence()->getTotal() + $p->getUmbraBonus()->getTotal());
        $closer = ActivityHelpers::PetName($closing->pet);
        $success = $closing->roll >= 12;

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, $success);

        $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Dark Scales', 'Quinacridone Magenta Dye', 'Quintessence' ]);
        $burns = $this->describeBurns($this->burnPets($party, 15, 2, 4));
        $tags = [ PetActivityLogTagEnum::Fighting, PetActivityLogTagEnum::Heatstroke ];

        if($success)
        {
            $this->expeditionLocationService->complete($progress, BurntForestStageEnum::Complete, $party->leader->getPet());

            $activityLog = $this->createLog(
                $party,
                $description . 'They fought the tentacles back, and ' . $closer . ' started to pull the tear closed, but it was too much to manage alone! Just then, help arrived: the fairy they\'d healed held the edges of the tear together, and the fire spirit they\'d fed welded them shut! The tear vanished with a quiet _pop_... and there, in the ashes, was a tiny green sprout. ' . $this->expeditionLootService->describe($party, $loot) . $burns,
                [ ...$tags, PetActivityLogTagEnum::Fae_kind ]
            )->addInterestingness(PetActivityLogInterestingness::OneTimeQuestActivity);
        }
        else
        {
            $activityLog = $this->createLog(
                $party,
                $description . 'They fought the tentacles back, and ' . $closer . ' tried to pull the tear closed, but it slipped open again, and even more tentacles came through! They grabbed what they could, and ran. ' . $this->expeditionLootService->describe($party, $loot) . $burns,
                $tags
            );
        }

        $this->expeditionPartyService->increaseEsteem($party, $success ? 12 : 3);
        $this->expeditionLootService->collect($party, $loot, '%pet% got this while fighting a mass of flaming, scaly tentacles in the Burnt Forest!', $activityLog);
        $this->expeditionPartyService->gainExp($party, $success ? 3 : 2, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    private function searchTheCrater(ExpeditionParty $party): PetActivityLog
    {
        $loot = $this->expeditionLootService->randomForEveryone($party, [ 'Dark Scales', 'Quinacridone Magenta Dye', 'Quintessence', 'Silica Grounds', 'Iron Ore' ]);

        $this->expeditionPartyService->spendTime($party, $this->rng->rngNextInt(45, 60), PetActivityStatEnum::UMBRA, true);

        $activityLog = $this->createLog(
            $party,
            'They went to check on the crater. The tear is still closed, and rain has started to fill the crater, turning it into a pond! They searched along its shore. ' . $this->expeditionLootService->describe($party, $loot),
            [ PetActivityLogTagEnum::Gathering ]
        );

        $this->expeditionLootService->collect($party, $loot, '%pet% found this by a pond in the Burnt Forest, where a tear in the fabric of reality used to be.', $activityLog);
        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Arcana, $activityLog);

        return $activityLog;
    }

    private function rollToFight(ExpeditionParty $party): ExpeditionPartyRoll
    {
        return $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getBrawl()->getTotal() + $p->getStrength()->getTotal() + $p->getDexterity()->getTotal());
    }

    private function rollToFindCharcoal(ExpeditionParty $party): ExpeditionPartyRoll
    {
        return $this->expeditionPartyService->skillRoll($party, fn(ComputedPetSkills $p) => $p->getArcana()->getTotal() + $p->getIntelligence()->getTotal() + $p->getPerception()->getTotal());
    }

    private function fleeFromTentacles(ExpeditionParty $party, string $description, int $burnDifficulty): PetActivityLog
    {
        $burned = $this->burnPets($party, $burnDifficulty, 4, 8);

        foreach($party->getPets() as $pet)
        {
            if(!in_array($pet, $burned, true))
                $pet->increaseSafety(-$this->rng->rngNextInt(2, 4));
        }

        $activityLog = $this->createLog(
            $party,
            $description . 'They tried to fight, but were forced to flee!' . $this->describeBurns($burned),
            [ PetActivityLogTagEnum::Fighting, PetActivityLogTagEnum::Heatstroke ]
        );

        $this->expeditionPartyService->gainExp($party, 1, PetSkillEnum::Brawl, $activityLog);

        return $activityLog;
    }

    /**
     * @return list<Pet> the pets that got burned
     */
    private function burnPets(ExpeditionParty $party, int $difficulty, int $minSafetyLoss, int $maxSafetyLoss): array
    {
        $burned = [];

        foreach($party->members as $member)
        {
            if($member->getHasProtectionFromHeat()->getTotal() > 0 || $this->rng->rngSkillRoll($member->getStamina()->getTotal()) >= $difficulty)
                continue;

            $member->getPet()->increaseSafety(-$this->rng->rngNextInt($minSafetyLoss, $maxSafetyLoss));
            $burned[] = $member->getPet();
        }

        return $burned;
    }

    /**
     * @param list<Pet> $burned
     */
    private function describeBurns(array $burned): string
    {
        return count($burned) === 0 ? '' : ' (' . ActivityHelpers::PetNames($burned) . ' got burned in the fight!)';
    }

    /**
     * @return non-empty-list<non-empty-list<string>>
     */
    private function getTreeGifts(ExpeditionParty $party): array
    {
        return $this->expeditionLootService->randomForEveryone($party, [
            'Crooked Stick',
            'Quintessence',
            $this->rng->rngNextFromArray([ 'Red', 'Orange', 'Pamplemousse', 'Apricot', 'Naner', 'Yellowy Lime', 'Ponzu' ])
        ]);
    }

    /**
     * @param non-empty-list<non-empty-list<string>> $loot
     */
    private function receiveTreeGifts(ExpeditionParty $party, array $loot, PetActivityLog $activityLog): void
    {
        $this->expeditionLootService->collect($party, $loot, '%pet% was given this by a tree in the Burnt Forest, as thanks for saving it!', $activityLog);

        foreach($party->getPets() as $pet)
            $pet->increaseLove($this->rng->rngNextInt(2, 4));
    }

    private function fireSpiritMaybeFollowsLeaderHome(ExpeditionParty $party): void
    {
        $leader = $party->leader->getPet();

        if(!$leader->hasMerit(MeritEnum::BEHATTED))
            return;

        $leaderName = ActivityHelpers::PetName($leader);

        $this->hattierService->petMaybeUnlockAura(
            $leader,
            'of Living Flame',
            'After finishing its Charcoal, the fire spirit from the Burnt Forest decided to follow ' . $leaderName . ' home in their hat!',
            'After finishing its Charcoal, the fire spirit from the Burnt Forest decided to follow ' . $leaderName . ' home!',
            $leaderName . ' fed a hungry fire spirit a bit of Charcoal, and the spirit followed them home...'
        );
    }

    /**
     * Letters are sent in order, so this does nothing unless the player is ready for this one.
     */
    private function allowFairyLetter(User $user, int $letterNumber): void
    {
        $lettersAllowed = UserQuestRepository::findOrCreate($this->em, $user, 'Can Receive Letters from Fairies', 0);

        if($lettersAllowed->getIntValue() === $letterNumber - 1)
            $lettersAllowed->setValue($letterNumber);
    }

    private static function getStage(UserExpeditionLocation $progress): BurntForestStageEnum
    {
        return BurntForestStageEnum::from($progress->getStage()->value);
    }

    private function getEntryDescription(ExpeditionParty $party): string
    {
        $companions = $party->getPets();
        $leader = array_shift($companions);
        $toolName = $leader->getTool()?->getFullItemName() ?? 'tool';

        return
            ActivityHelpers::PetName($leader) . ' used their ' . $toolName . ' to visit the Burnt Forest' .
            (count($companions) === 0 ? '' : ', and brought ' . ActivityHelpers::PetNames($companions) . ' along') .
            '. '
        ;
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
