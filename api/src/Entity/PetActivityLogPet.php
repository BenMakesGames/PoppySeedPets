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

use App\Model\PetChangesSummary;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Bridge between a PetActivityLog and one of the pets that took part in it.
 *
 * Holds the per-pet details of the activity: the pet's stat changes, and the tool the pet had equipped.
 *
 * Create these via PetActivityLog::addPet(), never directly.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'log_pet_idx', columns: ['log_id', 'pet_id'])]
#[ORM\Index(name: 'pet_log_idx', columns: ['pet_id', 'log_id'])]
class PetActivityLogPet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    /** @phpstan-ignore property.unusedType */
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: PetActivityLog::class, inversedBy: 'pets')]
    #[ORM\JoinColumn(nullable: false)]
    private PetActivityLog $log;

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\ManyToOne(targetEntity: Pet::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Pet $pet;

    #[Groups(["petActivityLogAndPublicPet"])]
    #[ORM\ManyToOne(targetEntity: Item::class)]
    private ?Item $equippedItem;

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\Column(type: 'pet_changes_summary', nullable: true)]
    private ?PetChangesSummary $changes = null;

    /**
     * @internal use PetActivityLog::addPet()
     */
    public function __construct(PetActivityLog $log, Pet $pet)
    {
        $this->log = $log;
        $this->pet = $pet;
        $this->equippedItem = $pet->getTool()?->getItem();
    }

    public function getId(): int
    {
        return $this->id ?? throw new \LogicException('This entity has not been persisted.');
    }

    public function getLog(): PetActivityLog
    {
        return $this->log;
    }

    public function getPet(): Pet
    {
        return $this->pet;
    }

    public function getEquippedItem(): ?Item
    {
        return $this->equippedItem;
    }

    public function getChanges(): ?PetChangesSummary
    {
        return $this->changes;
    }

    /**
     * @internal use PetActivityLog::setChanges(), which also keeps the log's interestingness up to date
     */
    public function setChanges(?PetChangesSummary $changes): void
    {
        $this->changes = $changes;
    }
}
