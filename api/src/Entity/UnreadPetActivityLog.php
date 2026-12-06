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

use Doctrine\ORM\Mapping as ORM;

/**
 * Marks a log as unread for a particular pet (and therefore that pet's owner).
 *
 * A log involving several pets has one of these per pet; when delivering unread logs to a player, logs are
 * de-duplicated (see ResponseService::findUnreadForUser()).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'pet_activity_log_pet_idx', columns: ['pet_activity_log_id', 'pet_id'])]
class UnreadPetActivityLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    /** @phpstan-ignore property.unusedType */
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Pet::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Pet $pet;

    #[ORM\ManyToOne(targetEntity: PetActivityLog::class)]
    #[ORM\JoinColumn(nullable: false)]
    private PetActivityLog $petActivityLog;

    public function __construct(Pet $pet, PetActivityLog $petActivityLog)
    {
        $this->pet = $pet;
        $this->petActivityLog = $petActivityLog;
    }

    public function getId(): int
    {
        return $this->id ?? throw new \LogicException('This entity has not been persisted.');
    }

    public function getPet(): Pet
    {
        return $this->pet;
    }

    public function setPet(Pet $pet): self
    {
        $this->pet = $pet;

        return $this;
    }

    public function getPetActivityLog(): PetActivityLog
    {
        return $this->petActivityLog;
    }

    public function setPetActivityLog(PetActivityLog $petActivityLog): self
    {
        $this->petActivityLog = $petActivityLog;

        return $this;
    }
}
