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

use App\Enum\PetActivityLogInterestingness;
use App\Model\PetChangesSummary;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Table]
#[ORM\Index(name: 'created_on_idx', columns: ['created_on'])]
#[ORM\Entity]
class PetActivityLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    /** @phpstan-ignore property.unusedType */
    private ?int $id = null;

    /**
     * The pets that took part in this activity, along with their per-pet details (stat changes, equipped tool).
     * Always contains at least one pet.
     *
     * @var Collection<int, PetActivityLogPet>
     */
    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\OneToMany(mappedBy: 'log', targetEntity: PetActivityLogPet::class, cascade: ['persist'])]
    private Collection $pets;

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\Column(type: 'text')]
    private string $entry;

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdOn;

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\Column(type: 'string', length: 100)]
    private string $icon = '';

    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\Column(type: 'integer')]
    private int $interestingness = 0;

    /**
     * @var Collection<int, PetActivityLogTag>
     */
    #[Groups(["petActivityLogs", "petActivityLogAndPublicPet"])]
    #[ORM\ManyToMany(targetEntity: PetActivityLogTag::class)]
    private Collection $tags;

    /**
     * @var Collection<int, PetActivityLogItem>
     */
    #[Groups(["petActivityLogAndPublicPet"])]
    #[ORM\OneToMany(mappedBy: 'log', targetEntity: PetActivityLogItem::class, orphanRemoval: true, cascade: ['persist'])]
    private Collection $createdItems;

    /**
     * Prefer PetActivityLogFactory, which also takes care of marking the log as unread.
     *
     * @param Pet[] $pets must not be empty (throws if it is)
     */
    public function __construct(array $pets, string $entry)
    {
        $this->entry = $entry;
        $this->createdOn = new \DateTimeImmutable();
        $this->pets = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $this->createdItems = new ArrayCollection();

        if(count($pets) === 0)
            throw new \InvalidArgumentException('A pet activity log must be about at least one pet.');

        foreach($pets as $pet)
            $this->addPet($pet);
    }

    public function getId(): int
    {
        return $this->id ?? throw new \LogicException('This entity has not been persisted.');
    }

    /**
     * @return Collection<int, PetActivityLogPet>
     */
    public function getPets(): Collection
    {
        return $this->pets;
    }

    /**
     * Adds a pet to this log, snapshotting its currently-equipped tool. Adding a pet that's already on the log
     * does nothing.
     *
     * If you want the pet's owner to be notified about the log, use PetActivityLogFactory::addUnreadPet() instead.
     */
    public function addPet(Pet $pet): PetActivityLogPet
    {
        $existing = $this->findPetEntry($pet);

        if($existing)
            return $existing;

        $logPet = new PetActivityLogPet($this, $pet);

        $this->pets->add($logPet);

        return $logPet;
    }

    public function hasPet(Pet $pet): bool
    {
        return $this->findPetEntry($pet) !== null;
    }

    private function findPetEntry(Pet $pet): ?PetActivityLogPet
    {
        foreach($this->pets as $logPet)
        {
            if($logPet->getPet() === $pet)
                return $logPet;
        }

        return null;
    }

    public function getPetEntry(Pet $pet): PetActivityLogPet
    {
        return $this->findPetEntry($pet)
            ?? throw new \LogicException('Pet #' . $pet->getId() . ' (' . $pet->getName() . ') is not part of this activity log.');
    }

    public function getEntry(): string
    {
        return $this->entry;
    }

    public function setEntry(string $entry): self
    {
        $this->entry = $entry;

        return $this;
    }

    public function appendEntry(string $entry): self
    {
        if($this->entry)
            $this->entry .= ' ' . $entry;
        else
            $this->entry = $entry;

        return $this;
    }

    public function getCreatedOn(): \DateTimeImmutable
    {
        return $this->createdOn;
    }

    public function getChanges(Pet $pet): ?PetChangesSummary
    {
        return $this->getPetEntry($pet)->getChanges();
    }

    /**
     * Record how this activity changed the given pet (which must be part of this log).
     * Call this last, after everything that changes the pet (gaining exp, collecting items, ...).
     */
    public function setChanges(Pet $pet, ?PetChangesSummary $changes): self
    {
        $this->getPetEntry($pet)->setChanges($changes);

        if($changes !== null && (!!$changes->level || !!$changes->affectionLevel))
            $this->addInterestingness(PetActivityLogInterestingness::LevelUp);

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function setIcon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getInterestingness(): int
    {
        return $this->interestingness;
    }

    public function addInterestingness(int $interestingness): self
    {
        if($interestingness > $this->interestingness)
            $this->interestingness = $interestingness;

        return $this;
    }

    /**
     * @return Collection<int, PetActivityLogTag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * @param PetActivityLogTag[] $tags
     */
    public function addTags(array $tags): self
    {
        foreach($tags as $tag)
            $this->addTag($tag);

        return $this;
    }

    public function addTag(PetActivityLogTag $tag): self
    {
        if (!$this->tags->contains($tag)) {
            $this->tags[] = $tag;
        }

        return $this;
    }

    /**
     * @return Collection<int, PetActivityLogItem>
     */
    public function getCreatedItems(): Collection
    {
        return $this->createdItems;
    }

    public function addCreatedItem(Item $item): static
    {
        if ($this->createdItems->exists(fn(int $key, PetActivityLogItem $createdItem) => $createdItem->getItem()->getId() === $item->getId()))
            return $this;

        $createdItem = new PetActivityLogItem($this, $item);

        $this->createdItems->add($createdItem);

        return $this;
    }
}
