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

namespace App\Model;

use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\User;

/**
 * Pets exploring an expedition location together. They may belong to different players.
 *
 * Create one BEFORE anything changes the pets, so that recordChanges() can report what happened to them.
 */
final readonly class ExpeditionParty
{
    /** @var non-empty-list<ComputedPetSkills> the leader is always first */
    public array $members;

    /** @var non-empty-list<PetChanges> in the same order as $members */
    private array $changes;

    /**
     * @param list<Pet> $companions
     */
    public function __construct(public ComputedPetSkills $leader, array $companions)
    {
        $this->members = [ $leader, ...array_map(fn(Pet $pet) => $pet->getComputedSkills(), $companions) ];
        $this->changes = array_map(fn(ComputedPetSkills $member) => new PetChanges($member->getPet()), $this->members);
    }

    /**
     * The player that this adventure makes progress for.
     */
    public function getExpeditionOwner(): User
    {
        return $this->leader->getPet()->getOwner();
    }

    /**
     * @return non-empty-list<Pet> the leader is always first
     */
    public function getPets(): array
    {
        return array_map(fn(ComputedPetSkills $member) => $member->getPet(), $this->members);
    }

    /**
     * Call this last, after everything that changes the pets (gaining exp, collecting items, ...).
     */
    public function recordChanges(PetActivityLog $log): void
    {
        foreach($this->members as $i => $member)
            $log->setChanges($member->getPet(), $this->changes[$i]->compare($member->getPet()));
    }
}
