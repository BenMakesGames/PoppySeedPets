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
use App\Entity\User;
use App\Entity\UserExpeditionLocation;
use App\Enum\ExpeditionLocationEnum;
use App\Enum\IExpeditionStage;
use App\Enum\UnlockableFeatureEnum;
use App\Functions\UserUnlockedFeatureHelpers;
use App\Service\Clock;
use Doctrine\ORM\EntityManagerInterface;

class ExpeditionLocationService
{
    /**
     * Several pets can adventure before anything is saved to the database, so we can't rely on finding new records there.
     *
     * @var array<string, UserExpeditionLocation>
     */
    private array $progress = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Clock $clock
    )
    {
    }

    public function findOrCreateProgress(User $user, ExpeditionLocationEnum $location): UserExpeditionLocation
    {
        return $this->progress[$user->getId() . '-' . $location->value] ??=
            $this->em->getRepository(UserExpeditionLocation::class)->findOneBy([ 'user' => $user, 'location' => $location ])
            ?? $this->createProgress($user, $location);
    }

    /**
     * Call this once each time a party sets out. (The $user is the owner of the pet leading the party.)
     */
    public function beginExpedition(User $user, ExpeditionLocationEnum $location): UserExpeditionLocation
    {
        $progress = $this->findOrCreateProgress($user, $location);

        $progress->recordExpedition();

        return $progress;
    }

    private function createProgress(User $user, ExpeditionLocationEnum $location): UserExpeditionLocation
    {
        $progress = new UserExpeditionLocation($user, $location, $this->clock->now);

        $this->em->persist($progress);

        return $progress;
    }

    /**
     * The first time a player makes progress anywhere, this also unlocks the Expeditions page.
     */
    public function advance(UserExpeditionLocation $progress, IExpeditionStage $stage): void
    {
        $progress->advanceTo($stage);

        if(!$progress->getUser()->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions))
            UserUnlockedFeatureHelpers::create($this->em, $progress->getUser(), UnlockableFeatureEnum::Expeditions);
    }

    /**
     * Like advance(), but for a location's finale.
     */
    public function complete(UserExpeditionLocation $progress, IExpeditionStage $stage, Pet $leader): void
    {
        $this->advance($progress, $stage);
        $progress->setCompletedBy($leader);
    }
}
