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
use App\Entity\PetRelationship;
use App\Entity\User;
use App\Enum\LocationEnum;
use App\Enum\MeritEnum;
use App\Enum\RelationshipEnum;
use App\Enum\StatusEffectEnum;
use App\Functions\ArrayFunctions;
use App\Model\ComputedPetSkills;
use App\Model\ExpeditionParty;
use App\Model\ExpeditionPartyRoll;
use App\Service\IRandom;
use App\Service\PetExperienceService;
use Doctrine\ORM\EntityManagerInterface;

class ExpeditionPartyService
{
    private const int MaxCompanions = 2;
    private const int MinimumActivityTime = 60;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IRandom $rng,
        private readonly PetExperienceService $petExperienceService
    )
    {
    }

    /**
     * The leader invites up to two friends, who may belong to other players. Closer friends are more likely to be picked.
     */
    public function formParty(ComputedPetSkills $leader): ExpeditionParty
    {
        $partySize = $this->rng->rngNextInt(0, self::MaxCompanions);

        if($partySize === 0 || $leader->getPet()->hasMerit(MeritEnum::AFFECTIONLESS))
            return new ExpeditionParty($leader, []);

        $available = $this->findAvailableFriends($leader->getPet());
        $companions = [];

        while(count($companions) < $partySize && count($available) > 0)
        {
            $picked = ArrayFunctions::pick_one_weighted($available, fn(PetRelationship $r) => $r->getCommitment() + 1);

            $companions[] = $picked->getRelationship();
            $available = array_filter($available, fn(PetRelationship $r) => $r !== $picked);
        }

        return new ExpeditionParty($leader, $companions);
    }

    /**
     * The best-suited pet makes the attempt, and gets a small bonus from each pet helping out.
     *
     * @param callable(ComputedPetSkills): int $getBonus
     */
    public function skillRoll(ExpeditionParty $party, callable $getBonus): ExpeditionPartyRoll
    {
        return $this->skillRollFor($party->members, $getBonus);
    }

    /**
     * Like skillRoll(), but for when only some of the party is involved.
     *
     * @param non-empty-list<ComputedPetSkills> $members
     * @param callable(ComputedPetSkills): int $getBonus
     */
    public function skillRollFor(array $members, callable $getBonus): ExpeditionPartyRoll
    {
        [ $pet, $bonus ] = $this->combineBonuses($members, $getBonus);

        return new ExpeditionPartyRoll($pet, $this->rng->rngSkillRoll($bonus));
    }

    /**
     * Like skillRoll(), but the whole bonus always counts (it's added to a d20), so that skilled pets can't fail easy tasks.
     *
     * @param callable(ComputedPetSkills): int $getBonus
     */
    public function reliableSkillRoll(ExpeditionParty $party, callable $getBonus): ExpeditionPartyRoll
    {
        [ $pet, $bonus ] = $this->combineBonuses($party->members, $getBonus);

        return new ExpeditionPartyRoll($pet, $this->rng->rngNextInt(1, 20) + $bonus);
    }

    /**
     * @param non-empty-list<ComputedPetSkills> $members
     * @param callable(ComputedPetSkills): int $getBonus
     * @return array{Pet, int} the best-suited pet, and its bonus (including help from the others)
     */
    private function combineBonuses(array $members, callable $getBonus): array
    {
        $bonuses = array_map($getBonus, $members);
        $best = max($bonuses);
        $bestIndex = (int)array_search($best, $bonuses, true);

        unset($bonuses[$bestIndex]);

        foreach($bonuses as $bonus)
            $best += max(1, intdiv($bonus, 4));

        return [ $members[$bestIndex]->getPet(), $best ];
    }

    public function spendTime(ExpeditionParty $party, int $minutes, string $activityStat, ?bool $success): void
    {
        foreach($party->getPets() as $pet)
            $this->petExperienceService->spendTime($pet, $minutes, $activityStat, $success);
    }

    public function gainExp(ExpeditionParty $party, int $exp, string $skill, PetActivityLog $activityLog): void
    {
        foreach($party->getPets() as $pet)
            $this->petExperienceService->gainExp($pet, $exp, [ $skill ], $activityLog);
    }

    public function increaseEsteem(ExpeditionParty $party, int $amount): void
    {
        foreach($party->getPets() as $pet)
            $pet->increaseEsteem($amount);
    }

    /**
     * @return PetRelationship[]
     */
    private function findAvailableFriends(Pet $leader): array
    {
        /** @var PetRelationship[] $relationships */
        $relationships = $this->em->getRepository(PetRelationship::class)->createQueryBuilder('r')
            ->addSelect('friend', 'houseTime')
            ->join('r.relationship', 'friend')
            ->join('friend.houseTime', 'houseTime')
            ->andWhere('r.pet = :leader')
            ->andWhere('r.currentRelationship NOT IN (:unfriendly)')
            ->addOrderBy('r.commitment', 'DESC')
            ->setMaxResults($leader->getMaximumFriends())
            ->setParameter('leader', $leader)
            ->setParameter('unfriendly', [ RelationshipEnum::Dislike, RelationshipEnum::BrokeUp ])
            ->getQuery()
            ->execute()
        ;

        // these checks must NOT be moved into the query: house hours aren't saved until every pet is done, so the
        // database doesn't know about time that pets have already spent.
        $relationships = array_filter($relationships, fn(PetRelationship $r) => $this->canJoin($leader, $r->getRelationship()));

        return $this->withoutPetsFromFullHouses($leader, $relationships);
    }

    private function canJoin(Pet $leader, Pet $friend): bool
    {
        return
            $friend->isAtHome() &&
            $friend->getHouseTime()->getActivityTime() >= self::MinimumActivityTime &&
            $friend->getFood() + $friend->getAlcohol() + $friend->getJunk() > 0 &&
            !$friend->hasMerit(MeritEnum::AFFECTIONLESS) &&
            // werecreatures only hang out with other werecreatures
            $friend->hasStatusEffect(StatusEffectEnum::Wereform) === $leader->hasStatusEffect(StatusEffectEnum::Wereform)
        ;
    }

    /**
     * @param PetRelationship[] $relationships
     * @return PetRelationship[]
     */
    private function withoutPetsFromFullHouses(Pet $leader, array $relationships): array
    {
        // PetActivityService already made sure there's room in the leader's house
        $otherOwners = array_filter(
            array_map(fn(PetRelationship $r) => $r->getRelationship()->getOwner(), $relationships),
            fn(User $owner) => $owner !== $leader->getOwner()
        );

        if(count($otherOwners) === 0)
            return $relationships;

        /** @var int[] $fullHouseOwnerIds */
        $fullHouseOwnerIds = $this->em->getRepository(Inventory::class)->createQueryBuilder('i')
            ->select('IDENTITY(i.owner)')
            ->andWhere('i.owner IN (:owners)')
            ->andWhere('i.location = :home')
            ->groupBy('i.owner')
            ->having('COUNT(i.id) >= :maxHouseInventory')
            ->setParameter('owners', array_values($otherOwners))
            ->setParameter('home', LocationEnum::Home)
            ->setParameter('maxHouseInventory', User::MaxHouseInventory)
            ->getQuery()
            ->getSingleColumnResult()
        ;

        return array_filter(
            $relationships,
            fn(PetRelationship $r) => !in_array($r->getRelationship()->getOwner()->getId(), $fullHouseOwnerIds)
        );
    }
}
