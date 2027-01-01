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

namespace App\Entity;

use App\Enum\ExpeditionLocationEnum;
use App\Enum\IExpeditionStage;
use Doctrine\ORM\Mapping as ORM;

/**
 * A player's progress through an expedition location.
 *
 * Get these from ExpeditionLocationService, which also takes care of unlocking the Expeditions page.
 */
#[ORM\Table(name: 'user_quest_location')]
#[ORM\UniqueConstraint(name: 'user_id_location_idx', columns: ['user_id', 'location'])]
#[ORM\Entity]
class UserExpeditionLocation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    /** @phpstan-ignore property.unusedType */
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(type: 'string', length: 40, enumType: ExpeditionLocationEnum::class)]
    private ExpeditionLocationEnum $location;

    /** Each location has its own stages; see ExpeditionLocationEnum::getStage(). */
    #[ORM\Column(type: 'string', length: 40)]
    private string $stage;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $discoveredOn;

    /** How many times one of the player's pets has led a party here. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $expeditions = 0;

    /** The pet that led the party that completed the location's finale. */
    #[ORM\ManyToOne(targetEntity: Pet::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Pet $completedBy = null;

    /** @noinspection PhpUnusedPrivateFieldInspection */
    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    /** @phpstan-ignore property.unused */
    private int $version;

    public function __construct(User $user, ExpeditionLocationEnum $location, \DateTimeImmutable $discoveredOn)
    {
        $this->user = $user;
        $this->location = $location;
        $this->stage = (string)$location->getFirstStage()->value;
        $this->discoveredOn = $discoveredOn;
    }

    public function getId(): int
    {
        return $this->id ?? throw new \LogicException('This entity has not been persisted.');
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getLocation(): ExpeditionLocationEnum
    {
        return $this->location;
    }

    public function getStage(): IExpeditionStage
    {
        return $this->location->getStage($this->stage);
    }

    /**
     * @internal use ExpeditionLocationService::advance()
     */
    public function advanceTo(IExpeditionStage $stage): void
    {
        if(!in_array($stage, $this->getStage()->leadsTo(), true))
            throw new \InvalidArgumentException($this->location->getName() . ' cannot advance from stage "' . $this->stage . '" to stage "' . $stage->value . '".');

        $this->stage = (string)$stage->value;
    }

    public function getDiscoveredOn(): \DateTimeImmutable
    {
        return $this->discoveredOn;
    }

    public function getExpeditions(): int
    {
        return $this->expeditions;
    }

    /**
     * @internal use ExpeditionLocationService::beginExpedition()
     */
    public function recordExpedition(): void
    {
        $this->expeditions++;
    }

    public function getCompletedBy(): ?Pet
    {
        return $this->completedBy;
    }

    /**
     * @internal use ExpeditionLocationService::complete()
     */
    public function setCompletedBy(Pet $completedBy): void
    {
        $this->completedBy = $completedBy;
    }
}
