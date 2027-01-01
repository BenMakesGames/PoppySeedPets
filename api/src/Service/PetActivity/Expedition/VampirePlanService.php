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
use App\Enum\MeritEnum;
use App\Enum\StatusEffectEnum;
use App\Functions\ActivityHelpers;
use App\Model\ComputedPetSkills;
use App\Model\ExpeditionParty;
use App\Model\VampirePlanOutcome;

/**
 * How a party might approach the vampire in le Manoir de Chocolat. Think "what would a group of players try, given what
 * their characters can do?"
 *
 * Every plan ends in a fight; a plan that works lets the party get the jump on the vampire.
 */
class VampirePlanService
{
    private const int Difficulty = 12;

    public function __construct(
        private readonly ExpeditionPartyService $expeditionPartyService
    )
    {
    }

    /**
     * @return non-empty-list<callable(): VampirePlanOutcome>
     */
    public function getPossiblePlans(ExpeditionParty $party): array
    {
        // werecreatures and vampires are ancient enemies, so there's no subtlety here.
        // (werecreatures only go on expeditions with other werecreatures, so checking the leader is enough.)
        if($party->leader->getPet()->hasStatusEffect(StatusEffectEnum::Wereform))
            return [ fn() => $this->attackAsAPack($party) ];

        $plans = [];

        if($performers = self::findPets($party, self::couldPassForAVampire(...)))
            $plans[] = fn() => $this->poseAsVampires($party, $performers);

        if($performers = self::findPets($party, fn(Pet $p) => $p->hasStatusEffect(StatusEffectEnum::Cordial)))
            $plans[] = fn() => $this->beCordial($party, $performers);

        if($performers = self::findPets($party, fn(Pet $p) => $p->hasMerit(MeritEnum::SOOTHING_VOICE)))
            $plans[] = fn() => $this->singALullaby($party, $performers);

        if($performers = self::findPets($party, fn(Pet $p) => $p->hasMerit(MeritEnum::SPECTRAL)))
            $plans[] = fn() => $this->poseAsGhosts($party, $performers);

        if($performers = self::findPets($party, fn(Pet $p) => $p->hasStatusEffect(StatusEffectEnum::Invisible)))
            $plans[] = fn() => $this->sneakUpInvisibly($party, $performers);

        if($performers = self::findPets($party, fn(Pet $p) => $p->hasMerit(MeritEnum::LUMINARY_ESSENCE) || $p->getTool()?->providesLight() === true))
            $plans[] = fn() => $this->dazzleWithLight($party, $performers);

        if(count($plans) === 0)
            $plans[] = fn() => new VampirePlanOutcome('With no clever plan in mind, they just charged right in! ', false);

        return $plans;
    }

    private function attackAsAPack(ExpeditionParty $party): VampirePlanOutcome
    {
        $success = $this->attempt($party->members, fn(ComputedPetSkills $p) => $p->getStrength()->getTotal() + $p->getBrawl(false)->getTotal());

        $attackers = count($party->members) === 1 ? ActivityHelpers::PetName($party->leader->getPet()) : 'the pack';

        return new VampirePlanOutcome(
            'With a mighty howl, ' . $attackers . ' charged straight at their ancient enemy! ' .
                ($success ? 'The vampire was caught completely off guard! ' : 'The vampire bared its fangs, and met them head-on! '),
            $success
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function poseAsVampires(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        $bitten = array_find($performers, fn(ComputedPetSkills $p) => $p->getPet()->hasStatusEffect(StatusEffectEnum::BittenByAVampire));

        $success = $bitten || $this->attempt($performers, fn(ComputedPetSkills $p) => $p->getStealth()->getTotal() + $p->getIntelligence()->getTotal());

        $description = $this->describeSetup($party, $performers) . ' strolled right up to the vampire, posing as its kin. ';

        if($bitten)
            $description .= 'Thanks to ' . ActivityHelpers::PetName($bitten->getPet()) . '\'s vampire bite, it was hardly even a lie! ';

        if($success)
            $description .= 'Delighted to have company, the vampire went to pour some wine. ';
        else
            $description .= 'The vampire took one sniff, and wasn\'t fooled for a moment! ';

        return new VampirePlanOutcome(
            $description . $this->describeAttack($party, $performers, $success),
            $success,
            $success ? array_map(fn(ComputedPetSkills $p) => $p->getPet(), $performers) : []
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function beCordial(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        return new VampirePlanOutcome(
            $this->describeSetup($party, $performers) . ' went to greet the vampire. It was completely taken by their cordiality, and went to pour some wine. ' .
                $this->describeAttack($party, $performers, true),
            true
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function singALullaby(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        $success = $this->attempt($performers, fn(ComputedPetSkills $p) => $p->getMusic()->getTotal() + $p->getIntelligence()->getTotal());

        return new VampirePlanOutcome(
            $this->describeSetup($party, $performers) . ' began to sing a soothing melody. ' .
                ($success ? 'The vampire swayed along, lost in the music. ' : 'The vampire, apparently a music critic, was not impressed! ') .
                $this->describeAttack($party, $performers, $success),
            $success
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function poseAsGhosts(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        $success = $this->attempt($performers, fn(ComputedPetSkills $p) => $p->getArcana()->getTotal() + $p->getIntelligence()->getTotal());

        return new VampirePlanOutcome(
            $this->describeSetup($party, $performers) . ' drifted out of the shadows, wailing like the vengeful dead. ' .
                ($success
                    ? 'Certain that one of its victims had finally come for it, the vampire stumbled backward in fright! '
                    : 'But the vampire has seen plenty of real ghosts, and only laughed! '
                ) .
                $this->describeAttack($party, $performers, $success),
            $success
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function sneakUpInvisibly(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        $success = $this->attempt($performers, fn(ComputedPetSkills $p) => $p->getStealth()->getTotal() + $p->getDexterity()->getTotal());

        return new VampirePlanOutcome(
            $this->describeSetup($party, $performers) . ' made the most of being invisible, and snuck up behind the vampire. ' .
                ($success ? 'It didn\'t notice a thing! ' : 'But it heard them coming, and whirled around! ') .
                $this->describeAttack($party, $performers, $success),
            $success
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function dazzleWithLight(ExpeditionParty $party, array $performers): VampirePlanOutcome
    {
        $success = $this->attempt($performers, fn(ComputedPetSkills $p) => $p->getDexterity()->getTotal() + $p->getPerception()->getTotal());

        return new VampirePlanOutcome(
            $this->describeSetup($party, $performers) . ' burst into the room, shining a brilliant light. ' .
                ($success ? 'The vampire hissed, and shielded its eyes! ' : 'The vampire hissed, but slipped away into the shadows before it could be dazzled! ') .
                $this->describeAttack($party, $performers, $success),
            $success
        );
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     * @param callable(ComputedPetSkills): int $getBonus
     */
    private function attempt(array $performers, callable $getBonus): bool
    {
        return $this->expeditionPartyService->skillRollFor($performers, $getBonus)->roll >= self::Difficulty;
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function describeSetup(ExpeditionParty $party, array $performers): string
    {
        $hiding = self::getOthers($party, $performers);
        $performerNames = self::getNames($performers);

        if(count($hiding) === 0)
            return $performerNames;

        return 'While ' . self::getNames($hiding) . ' hid nearby, ' . $performerNames;
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $performers
     */
    private function describeAttack(ExpeditionParty $party, array $performers, bool $success): string
    {
        $hiding = self::getOthers($party, $performers);

        if(!$success)
            return count($hiding) === 0 ? 'A fight broke out! ' : self::getNames($hiding) . ' rushed in to help! ';

        if(count($hiding) > 0)
            return 'Seizing the moment, ' . self::getNames($hiding) . ' sprang out of hiding! ';

        return count($performers) === 1
            ? 'Seizing the moment, ' . self::getNames($performers) . ' attacked! '
            : 'Seizing the moment, they all attacked at once! ';
    }

    /**
     * @param callable(Pet): bool $filter
     * @return list<ComputedPetSkills>
     */
    private static function findPets(ExpeditionParty $party, callable $filter): array
    {
        return array_values(array_filter($party->members, fn(ComputedPetSkills $p) => $filter($p->getPet())));
    }

    /**
     * @param list<ComputedPetSkills> $performers
     * @return list<ComputedPetSkills>
     */
    private static function getOthers(ExpeditionParty $party, array $performers): array
    {
        return self::findPets($party, fn(Pet $pet) => !array_any($performers, fn(ComputedPetSkills $p) => $p->getPet() === $pet));
    }

    /**
     * @param list<ComputedPetSkills> $members
     */
    private static function getNames(array $members): string
    {
        return ActivityHelpers::PetNames(array_map(fn(ComputedPetSkills $p) => $p->getPet(), $members));
    }

    private static function couldPassForAVampire(Pet $pet): bool
    {
        return
            $pet->hasStatusEffect(StatusEffectEnum::BittenByAVampire) ||
            $pet->hasMerit(MeritEnum::NO_SHADOW_OR_REFLECTION) ||
            $pet->getTool()?->isGrayscaling() === true
        ;
    }
}
