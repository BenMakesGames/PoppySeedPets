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

namespace App\Service;

use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\PetRelationship;
use App\Enum\EnumInvalidValueException;
use App\Enum\MeritEnum;
use App\Enum\PetActivityLogInterestingness;
use App\Enum\RelationshipEnum;
use App\Enum\StatusEffectEnum;
use App\Functions\PetActivityLogFactory;
use App\Functions\PetActivityLogTagHelpers;
use App\Service\PetActivity\PregnancyService;
use App\Service\PetActivity\Relationship\FriendlyRivalsService;
use App\Service\PetActivity\Relationship\LoveService;
use App\Service\PetActivity\Relationship\RelationshipChangeService;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;

class PetRelationshipService
{
    /**
     * @var array<string, int>
     */
    public const array RelationshipCommitments = [
        RelationshipEnum::BrokeUp->value => -1,
        RelationshipEnum::Dislike->value => 0,
        RelationshipEnum::FriendlyRival->value => 1,
        RelationshipEnum::Friend->value => 2,
        RelationshipEnum::BFF->value => 3,
        RelationshipEnum::FWB->value => 4,
        RelationshipEnum::Mate->value => 5,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PregnancyService $pregnancyService,
        private readonly FriendlyRivalsService $friendlyRivalsService,
        private readonly LoveService $loveService,
        private readonly RelationshipChangeService $relationshipChangeService,
        private readonly IRandom $rng
    )
    {
    }

    public static function min(RelationshipEnum $relationship1, RelationshipEnum $relationship2): RelationshipEnum
    {
        $r1Commitment = self::RelationshipCommitments[$relationship1->value];
        $r2Commitment = self::RelationshipCommitments[$relationship2->value];

        $min = min($r1Commitment, $r2Commitment);

        return $min === $r1Commitment ? $relationship1 : $relationship2;
    }

    public static function max(RelationshipEnum $relationship1, RelationshipEnum $relationship2): RelationshipEnum
    {
        $r1Commitment = self::RelationshipCommitments[$relationship1->value];
        $r2Commitment = self::RelationshipCommitments[$relationship2->value];

        $max = max($r1Commitment, $r2Commitment);

        return $max === $r1Commitment ? $relationship1 : $relationship2;
    }

    /**
     * @return RelationshipEnum[]
     */
    public static function getRelationshipsBetween(RelationshipEnum $relationship1, RelationshipEnum $relationship2): array
    {
        $r1Commitment = self::RelationshipCommitments[$relationship1->value];
        $r2Commitment = self::RelationshipCommitments[$relationship2->value];

        $minCommitment = min($r1Commitment, $r2Commitment);
        $maxCommitment = max($r1Commitment, $r2Commitment);

        $between = [];

        foreach(self::RelationshipCommitments as $relationship=>$commitment)
        {
            if($commitment >= $minCommitment && $commitment <= $maxCommitment)
                $between[] = RelationshipEnum::from($relationship);
        }

        return $between;
    }

    /**
     * @param Collection<int, Pet>|Pet[] $pets
     * @param string[] $groupTags
     */
    public function groupGathering(
        Collection|array $pets,
        string $hangOutDescription,
        string $enemyDescription,
        string $meetProfileText,
        string $meetActivityLogTemplate,
        array $groupTags,
        int $meetChance = 2
    ): void
    {
        // array_values, because keys might not be sequential (members can leave), but we need to use array indices.
        // ->toArray, because we might have received a stupid ArrayCollection from Doctrine
        if(is_array($pets))
            $members = array_values($pets);
        else
            $members = array_values($pets->toArray());

        for($i = 0; $i < count($members) - 1; $i++)
        {
            // $i + 1 prevents duplicate hang-outs
            for($j = $i + 1; $j < count($members); $j++)
                $this->seeAtGroupGathering($members[$i], $members[$j], $hangOutDescription, $enemyDescription, $meetProfileText, $meetActivityLogTemplate, $groupTags, $meetChance);
        }
    }

    /**
     * @param string[] $groupTags
     */
    public function seeAtGroupGathering(
        Pet $p1, Pet $p2, string $hangOutDescription, string $enemyDescription, string $meetSummary, string $meetActivityLogTemplate, array $groupTags, int $meetChance = 5
    ): void
    {
        if($p1->getId() === $p2->getId()) return;

        if($p1->hasMerit(MeritEnum::AFFECTIONLESS) || $p2->hasMerit(MeritEnum::AFFECTIONLESS))
            return;

        $p1Relationships = $p1->getRelationshipWith($p2);

        if($p1Relationships)
            $this->hangOutPublicly($p1Relationships, $p2->getRelationshipWithOrThrow($p1), $hangOutDescription, $enemyDescription, $groupTags);
        else if($this->rng->rngNextInt(1, 100) <= $meetChance)
            $this->introducePets($p1, $p2, $meetSummary, $meetActivityLogTemplate, $groupTags);
    }

    public function meetRoommate(Pet $pet, Pet $otherPet): ?PetRelationship
    {
        $relationship = $pet->getRelationshipWith($otherPet);

        if($relationship === null)
        {
            $this->introducePets(
                $pet,
                $otherPet,
                'Met at ' . $pet->getOwner()->getName() . '\'s house as roomies!',
                '%p1% met their new roommate, %p2%.',
                []
            );
        }
        else
        {
            $whatASurprise = $this->rng->rngNextInt(1, 10) === 1 ? 'Quelle surprise!' : 'What a surprise!';

            PetActivityLogFactory::createUnreadGroupLog($this->em, [ $pet, $otherPet ], '%pet:' . $pet->getId() . '.name% and %pet:' . $otherPet->getId() . '.name% are living together, now! ' . $whatASurprise)
                ->addInterestingness(PetActivityLogInterestingness::NewRelationship)
                ->setIcon('icons/activity-logs/friend')
            ;
        }

        return $relationship;
    }

    /**
     * @param string[] $groupTags
     * @return PetRelationship[]
     */
    public function introducePets(Pet $pet, Pet $otherPet, string $howMetSummary, string $metActivityLogTemplate, array $groupTags): array
    {
        if($this->loveService->isTooCloselyRelatedForSex($pet, $otherPet))
        {
            $initialRelationship = RelationshipEnum::Friend;

            $possibleRelationships = [
                RelationshipEnum::Friend,
                RelationshipEnum::Friend,
                RelationshipEnum::BFF,
                RelationshipEnum::BFF,
                RelationshipEnum::BFF,
                RelationshipEnum::BFF,
                RelationshipEnum::FriendlyRival,
                RelationshipEnum::Dislike,
            ];
        }
        else
        {
            $totalSexDrive = $pet->getComputedSkills()->getSexDrive()->getTotal() + $otherPet->getComputedSkills()->getSexDrive()->getTotal();
            $r = $this->rng->rngNextInt(1, 100);

            if($r <= $totalSexDrive)
            {
                $initialRelationship = RelationshipEnum::FWB;
                $possibleRelationships = [
                    RelationshipEnum::Friend,
                    RelationshipEnum::BFF,
                    RelationshipEnum::FWB,
                    RelationshipEnum::FWB,
                    RelationshipEnum::FWB,
                    RelationshipEnum::FWB,
                    RelationshipEnum::Mate,
                    RelationshipEnum::Mate,
                    RelationshipEnum::Mate,
                ];
            }
            else if($r <= 5)
            {
                $initialRelationship = RelationshipEnum::BFF;
                $possibleRelationships = [
                    RelationshipEnum::BFF,
                    RelationshipEnum::BFF,
                    RelationshipEnum::BFF,
                    RelationshipEnum::BFF,
                    RelationshipEnum::BFF,
                    RelationshipEnum::Mate,
                    RelationshipEnum::Mate
                ];

                if($totalSexDrive >= 1)
                    $possibleRelationships[] = RelationshipEnum::FWB;

            }
            else if($r <= 15 && !($pet->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD) || $otherPet->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD)))
            {
                $initialRelationship = RelationshipEnum::Dislike;
                $possibleRelationships = [ RelationshipEnum::Dislike, RelationshipEnum::Dislike, RelationshipEnum::Dislike, RelationshipEnum::FriendlyRival ];
            }
            else
            {
                $initialRelationship = RelationshipEnum::Friend;
                $possibleRelationships = [
                    RelationshipEnum::Friend,
                    RelationshipEnum::Friend,
                    RelationshipEnum::BFF,
                    RelationshipEnum::BFF,
                    RelationshipEnum::FriendlyRival,
                    RelationshipEnum::Mate,
                    RelationshipEnum::Mate,
                    RelationshipEnum::Mate,
                ];

                if($totalSexDrive >= 1)
                    $possibleRelationships[] = RelationshipEnum::FWB;
            }
        }

        [ $petRelationship, $otherPetRelationship ] = $this->createRelationship($pet, $howMetSummary, $otherPet, $howMetSummary, $initialRelationship, $possibleRelationships);

        $meetDescription = str_replace([ '%p1%', '%p2%' ], [ '%pet:' . $pet->getId() . '.name%', '%pet:' . $otherPet->getId() . '.name%' ], $metActivityLogTemplate);

        $petThinksOtherIsCute = self::thinksOtherIsCute($petRelationship);
        $otherPetThinksPetIsCute = self::thinksOtherIsCute($otherPetRelationship);

        if($petRelationship->getCurrentRelationship() === RelationshipEnum::Dislike)
        {
            $meetDescription .= ' They didn\'t really get along, though...';
            $icon = 'icons/activity-logs/enemy';
        }
        else if($petThinksOtherIsCute && $otherPetThinksPetIsCute)
        {
            $meetDescription .= ' (They each thought the other was a cutie!)';
            $icon = 'icons/activity-logs/friend-cute';
        }
        else if($petThinksOtherIsCute || $otherPetThinksPetIsCute)
        {
            [ $admirer, $admired ] = $petThinksOtherIsCute ? [ $pet, $otherPet ] : [ $otherPet, $pet ];
            $meetDescription .= ' (%pet:' . $admirer->getId() . '.name% thought %pet:' . $admired->getId() . '.name% was a cutie!)';
            $icon = 'icons/activity-logs/friend-cute';
        }
        else
        {
            $icon = 'icons/activity-logs/friend';
        }

        PetActivityLogFactory::createUnreadGroupLog($this->em, [ $pet, $otherPet ], $meetDescription)
            ->setIcon($icon)
            ->addInterestingness(PetActivityLogInterestingness::NewRelationship)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, $groupTags))
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ 'Group Hangout' ]))
        ;

        return [ $petRelationship, $otherPetRelationship ];
    }

    private static function thinksOtherIsCute(PetRelationship $relationship): bool
    {
        return
            $relationship->getCurrentRelationship() === RelationshipEnum::FWB ||
            $relationship->getRelationshipGoal() === RelationshipEnum::FWB ||
            $relationship->getRelationshipGoal() === RelationshipEnum::Mate
        ;
    }

    public static function generateInitialCommitment(IRandom $rng, RelationshipEnum $startingRelationship, RelationshipEnum $relationshipGoal): int
    {
        $commitment = $rng->rngNextInt(0, 30);

        $commitment += match($relationshipGoal)
        {
            RelationshipEnum::Mate => 100,
            RelationshipEnum::FWB => 80,
            RelationshipEnum::BFF => 70,
            RelationshipEnum::Friend => 50,
            RelationshipEnum::FriendlyRival => 20,
            default => 0,
        };

        $commitment += match($startingRelationship)
        {
            RelationshipEnum::Mate => 30,
            RelationshipEnum::FWB => 20,
            RelationshipEnum::BFF => 18,
            RelationshipEnum::Friend => 12,
            RelationshipEnum::FriendlyRival => 5,
            default => 0,
        };

        return $commitment;
    }

    public static function calculateRelationshipDistance(RelationshipEnum $initialRelationship, RelationshipEnum $targetRelationship): int
    {
        $values = [
            RelationshipEnum::BrokeUp->value => -2,
            RelationshipEnum::Dislike->value => 0,
            RelationshipEnum::FriendlyRival->value => 2,
            RelationshipEnum::Friend->value => 3,
            RelationshipEnum::BFF->value => 6,
            RelationshipEnum::FWB->value => 8,
            RelationshipEnum::Mate->value => 10,
        ];

        return $values[$targetRelationship->value] - $values[$initialRelationship->value];
    }

    /**
     * @param string[] $groupTags
     */
    public function hangOutPublicly(
        PetRelationship $p1,
        PetRelationship $p2,
        string $hangOutDescription,
        string $enemyDescription,
        array $groupTags
    ): void
    {
        $p1->decrementTimeUntilChange(0.5);
        $p2->decrementTimeUntilChange(0.5);

        $p1->setLastMet();
        $p2->setLastMet();

        if($p1->getCurrentRelationship() === RelationshipEnum::Dislike)
        {
            if($p1->getPet()->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD))
                $p1Description = null;
            else
                $p1Description = str_replace([ '%p1%', '%p2%' ], [ $p1->getPet()->getName(), $p2->getPet()->getName() ], $enemyDescription);

            if($p2->getPet()->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD))
                $p2Description = null;
            else
                $p2Description = str_replace([ '%p1%', '%p2%' ], [ $p2->getPet()->getName(), $p1->getPet()->getName() ], $enemyDescription);

            $icon = '';
        }
        else if($p1->getCurrentRelationship() === RelationshipEnum::BrokeUp)
        {
            $p1Description = str_replace([ '%p1%', '%p2%' ], [ $p1->getPet()->getName(), $p2->getPet()->getName() ], $enemyDescription);
            $p2Description = str_replace([ '%p1%', '%p2%' ], [ $p2->getPet()->getName(), $p1->getPet()->getName() ], $enemyDescription);

            $icon = '';
        }
        else
        {
            $p1Description = str_replace([ '%p1%', '%p2%' ], [ $p1->getPet()->getName(), $p2->getPet()->getName() ], $hangOutDescription);
            $p2Description = str_replace([ '%p1%', '%p2%' ], [ $p2->getPet()->getName(), $p1->getPet()->getName() ], $hangOutDescription);

            $icon = 'icons/activity-logs/friend';
        }

        // a pet with no description (ex: a Friend of the World ignoring an enemy) doesn't get the log
        $petsInvolved = [];

        if($p1Description) $petsInvolved[] = $p1->getPet();
        if($p2Description) $petsInvolved[] = $p2->getPet();

        $description = $p1Description ?: $p2Description;

        if(!$description)
            return;

        PetActivityLogFactory::createUnreadGroupLog($this->em, $petsInvolved, $description)
            ->setIcon($icon)
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, $groupTags))
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ 'Group Hangout' ]))
        ;
    }

    /**
     * @return PetActivityLog a single log, shared by both pets
     * @throws EnumInvalidValueException
     */
    public function hangOutPrivately(PetRelationship $p1, PetRelationship $p2): PetActivityLog
    {
        $p1->setLastMet();
        $p2->setLastMet();

        if($p1->wantsDifferentRelationship() && $p1->getTimeUntilChange() <= 1)
            return $this->relationshipChangeService->hangOutPrivatelySuggestingRelationshipChange($p1, $p2);
        else if($p2->wantsDifferentRelationship() && $p2->getTimeUntilChange() <= 1)
            return $this->relationshipChangeService->hangOutPrivatelySuggestingRelationshipChange($p2, $p1);
        else
        {
            $p1->decrementTimeUntilChange();
            $p2->decrementTimeUntilChange();

            switch($p1->getCurrentRelationship())
            {
                case RelationshipEnum::BrokeUp:
                case RelationshipEnum::Dislike:
                    throw new \Exception('Pets which do not like each other (#' . $p1->getPet()->getId() . ' & #' . $p2->getPet()->getId() . ') should not be hanging out privately! Some kind of bug has occurred!');

                case RelationshipEnum::FriendlyRival:
                    return $this->friendlyRivalsService->hangOutPrivatelyAsFriendlyRivals($p1, $p2);

                case RelationshipEnum::Friend:
                    return $this->hangOutPrivatelyAsFriends($p1, $p2);

                case RelationshipEnum::BFF:
                    return $this->hangOutPrivatelyAsBFFs($p1, $p2);

                case RelationshipEnum::FWB:
                    return $this->hangOutPrivatelyAsFWBs($p1, $p2);

                case RelationshipEnum::Mate:
                    return $this->hangOutPrivatelyAsMates($p1, $p2);

                default:
                    throw new \InvalidArgumentException('p1 relationship goal is of an unexpected type, "' . $p1->getRelationshipGoal()->value . '"');
            }
        }
    }

    private static function EitherPetIsCordial(Pet $p1, Pet $p2): bool
    {
        return $p1->hasStatusEffect(StatusEffectEnum::Cordial) || $p2->hasStatusEffect(StatusEffectEnum::Cordial);
    }

    private function hangOutPrivatelyAsFriends(PetRelationship $p1, PetRelationship $p2): PetActivityLog
    {
        if($this->rng->rngNextInt(1, 20) === 1)
            return $this->friendlyRivalsService->hangOutPrivatelyAsFriendlyRivals($p1, $p2);

        $pet = $p1->getPet();
        $friend = $p2->getPet();

        $extraTags = [];

        $petLowestNeed = $pet->getLowestNeed();
        $friendLowestNeed = $friend->getLowestNeed();

        if($petLowestNeed === '')
        {
            if($friendLowestNeed === '')
            {
                if($this->rng->rngNextInt(1, 100) <= $this->loveService->sexyTimeChances($pet, $friend, $p1->getCurrentRelationship()))
                {
                    $cordial = self::EitherPetIsCordial($pet, $friend);
                    $fun = $cordial ? 'a simply _wonderful_ time' : 'fun';

                    if($cordial)
                    {
                        $pet->increaseLove(4)->increaseSafety(4)->increaseEsteem(4);
                        $friend->increaseLove(4)->increaseSafety(4)->increaseEsteem(4);
                    }

                    $message = $pet->getName() . ' hung out with ' . $friend->getName() . '. They had ' . $fun . '! ' . $this->loveService->sexyTimesEmoji($pet, $friend);

                    $pet
                        ->increaseLove($this->rng->rngNextInt(3, 5))
                        ->increaseSafety($this->rng->rngNextInt(3, 5))
                        ->increaseEsteem($this->rng->rngNextInt(3, 5))
                    ;

                    $friend
                        ->increaseLove($this->rng->rngNextInt(3, 5))
                        ->increaseSafety($this->rng->rngNextInt(3, 5))
                        ->increaseEsteem($this->rng->rngNextInt(3, 5))
                    ;

                    $extraTags[] = 'Romance';

                    if($this->rng->rngNextInt(1, 20) === 1)
                        $this->pregnancyService->getPregnant($pet, $friend);
                }
                else if($p1->getCurrentRelationship() === RelationshipEnum::Mate && $this->rng->rngNextInt(1, 5) === 1)
                {
                    $message = $this->loveService->expressLove($p1, $p2);

                    $extraTags[] = 'Romance';
                }
                else
                {
                    $cordial = self::EitherPetIsCordial($pet, $friend);
                    $fun = $cordial ? 'a simply _wonderful_ time' : 'fun';

                    if($cordial)
                    {
                        $pet->increaseLove(4)->increaseSafety(4)->increaseEsteem(4);
                        $friend->increaseLove(4)->increaseSafety(4)->increaseEsteem(4);
                    }

                    $message = $pet->getName() . ' hung out with ' . $friend->getName() . '. They had ' . $fun . '! :)';

                    $pet
                        ->increaseLove($this->rng->rngNextInt(3, 5))
                        ->increaseSafety($this->rng->rngNextInt(3, 5))
                        ->increaseEsteem($this->rng->rngNextInt(3, 5))
                    ;

                    $friend
                        ->increaseLove($this->rng->rngNextInt(3, 5))
                        ->increaseSafety($this->rng->rngNextInt(3, 5))
                        ->increaseEsteem($this->rng->rngNextInt(3, 5))
                    ;
                }
            }
            else
            {
                $message = $pet->getName() . ' hung out with ' . $friend->getName() . ' who wasn\'t actually feeling that great :| ' . $pet->getName() . ' comforted them for a while.';

                $pet
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                    ->increaseEsteem($this->rng->rngNextInt(4, 8))
                ;

                $friend
                    ->increaseSafety($this->rng->rngNextInt(2, 4))
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                    ->increaseEsteem($this->rng->rngNextInt(2, 4))
                ;
            }
        }
        else if($petLowestNeed === 'safety')
        {
            if($friendLowestNeed === 'safety')
            {
                $message = $pet->getName() . ' was feeling nervous, so came to hang out with ' . $friend->getName() . '... who was also feeling a little nervous! They huddled up together, and kept each other safe.';

                $pet
                    ->increaseSafety($this->rng->rngNextInt(2, 4))
                    ->increaseLove($this->rng->rngNextInt(4, 8))
                ;

                $friend
                    ->increaseSafety($this->rng->rngNextInt(2, 4))
                    ->increaseLove($this->rng->rngNextInt(4, 8))
                ;
            }
            else
            {
                $message = $pet->getName() . ' was feeling nervous, so hung out with ' . $friend->getName() . '. They huddled up together, and kept each other safe.';

                $pet
                    ->increaseSafety($this->rng->rngNextInt(4, 8))
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                ;

                $friend
                    ->increaseEsteem($this->rng->rngNextInt(4, 8))
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                ;
            }
        }
        else if($petLowestNeed === 'love')
        {
            $cordial = self::EitherPetIsCordial($pet, $friend);
            $fun = $cordial ? 'a simply _wonderful_ time' : 'fun';

            if($cordial)
            {
                $pet->increaseLove(3)->increaseSafety(3);
                $friend->increaseLove(3)->increaseSafety(3)->increaseEsteem(3);
            }

            $message = $pet->getName() . ' was feeling lonely, so hung out with ' . $friend->getName() . '. They had ' . $fun . ' :)';
            $pet
                ->increaseSafety($this->rng->rngNextInt(2, 4))
                ->increaseLove($this->rng->rngNextInt(2, 4))
            ;

            if($friendLowestNeed !== 'esteem')
                $friend->increaseSafety($this->rng->rngNextInt(2, 4));

            $friend->increaseLove($this->rng->rngNextInt(2, 4));

            if($friendLowestNeed === 'esteem')
                $friend->increaseEsteem($this->rng->rngNextInt(2, 4));
        }
        else //if($petLowestNeed === 'esteem')
        {
            if($friendLowestNeed === '' || $friendLowestNeed === 'safety')
            {
                $message = $pet->getName() . ' was feeling down, and talked to ' . $friend->getName() . ' about it. ' . $friend->getName() . ' listened patiently, which made ' . $pet->getName() . ' feel a little better.';

                $pet
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                    ->increaseEsteem($this->rng->rngNextInt(2, 4))
                ;

                if($friendLowestNeed === 'safety')
                    $friend->increaseSafety($this->rng->rngNextInt(2, 4));
            }
            else
            {
                $message = $pet->getName() . ' and ' . $friend->getName() . ' were both feeling down. They vented about other people, and the world. Sharing their feelings made them both feel a little better.';

                $pet
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                    ->increaseEsteem($this->rng->rngNextInt(2, 4))
                ;

                $friend
                    ->increaseLove($this->rng->rngNextInt(2, 4))
                    ->increaseEsteem($this->rng->rngNextInt(2, 4))
                ;
            }
        }

        return PetActivityLogFactory::createUnreadGroupLog($this->em, [ $pet, $friend ], $message)
            ->setIcon('icons/activity-logs/friend')
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, $extraTags))
        ;
    }

    private function hangOutPrivatelyAsBFFs(PetRelationship $p1, PetRelationship $p2): PetActivityLog
    {
        return $this->hangOutPrivatelyAsFriends($p1, $p2);
    }

    private function hangOutPrivatelyAsFWBs(PetRelationship $p1, PetRelationship $p2): PetActivityLog
    {
        return $this->hangOutPrivatelyAsFriends($p1, $p2);
    }

    private function hangOutPrivatelyAsMates(PetRelationship $p1, PetRelationship $p2): PetActivityLog
    {
        return $this->hangOutPrivatelyAsFriends($p1, $p2);
    }

    /**
     * @param RelationshipEnum[] $possibleRelationships
     * @return PetRelationship[]
     */
    public function createRelationship(Pet $pet, string $howPetMetSummary, Pet $otherPet, string $howOtherPetMetSummary, RelationshipEnum $initialRelationship, array $possibleRelationships): array
    {
        if($pet->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD))
            $petPossibleRelationships = array_filter($possibleRelationships, fn(RelationshipEnum $r) => $r !== RelationshipEnum::Dislike);
        else
            $petPossibleRelationships = $possibleRelationships;

        $relationshipGoal = $this->rng->rngNextFromArray($petPossibleRelationships);

        $petRelationship = new PetRelationship($pet, $otherPet, $initialRelationship, $relationshipGoal)
            ->setMetDescription($howPetMetSummary)
            ->setCommitment(self::generateInitialCommitment($this->rng, $initialRelationship, $relationshipGoal))
        ;

        $pet->addPetRelationship($petRelationship);

        $this->em->persist($petRelationship);

        // other pet
        if($otherPet->hasMerit(MeritEnum::FRIEND_OF_THE_WORLD))
            $otherPetPossibleRelationships = array_filter($possibleRelationships, fn(RelationshipEnum $r) => $r !== RelationshipEnum::Dislike);
        else
            $otherPetPossibleRelationships = $possibleRelationships;

        $relationshipGoal = $this->rng->rngNextFromArray($otherPetPossibleRelationships);

        $otherPetRelationship = new PetRelationship($otherPet, $pet, $initialRelationship, $relationshipGoal)
            ->setMetDescription($howOtherPetMetSummary)
            ->setCommitment(self::generateInitialCommitment($this->rng, $initialRelationship, $relationshipGoal))
        ;

        $otherPet->addPetRelationship($otherPetRelationship);

        $this->em->persist($otherPetRelationship);

        return [ $petRelationship, $otherPetRelationship ];
    }
}
