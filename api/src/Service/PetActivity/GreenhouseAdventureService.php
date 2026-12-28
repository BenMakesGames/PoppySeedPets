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

namespace App\Service\PetActivity;

use App\Entity\GreenhousePlant;
use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Enum\StatusEffectEnum;
use App\Functions\ActivityHelpers;
use App\Functions\NumberFunctions;
use App\Functions\PetActivityLogFactory;
use App\Functions\PetActivityLogTagHelpers;
use App\Model\ComputedPetSkills;
use App\Model\PetChanges;
use App\Model\ReceivedItem;
use App\Service\HattierService;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\PetExperienceService;
use Doctrine\ORM\EntityManagerInterface;

class GreenhouseAdventureService
{
    function __construct(
        private readonly InventoryService $inventoryService,
        private readonly IRandom $rng,
        private readonly PetExperienceService $petExperienceService,
        private readonly HattierService $hattierService,
        private readonly EntityManagerInterface $em
    )
    {
    }

    /**
     * The log is created as already read; it's up to the caller to show the player its text, and the items.
     *
     * @return array{log: PetActivityLog, receivedItems: ReceivedItem[]}
     */
    public function adventure(ComputedPetSkills $petWithSkills, GreenhousePlant $plant): array
    {
        $pet = $petWithSkills->getPet();

        $skill = 10 + $petWithSkills->getNature()->getTotal() + $petWithSkills->getDexterity()->getTotal();
        $skill = NumberFunctions::clamp($skill, 10, 15);

        $roll = $this->rng->rngNextInt(1, $skill);

        $changes = new PetChanges($pet);

        $this->petExperienceService->gainAffection($pet, 1);

        $harvestOrReplant = $plant->getPlant()->getName() === 'Earth Tree' ? 'replant' : 'harvest';

        $cordial = $pet->hasStatusEffect(StatusEffectEnum::Cordial);
        $fun = $cordial ? 'a simply _wonderful_ time' : 'fun';

        $pet->increaseLove(3)->increaseSafety(3)->increaseEsteem(3);

        $receivedItems = [];

        if($roll <= 8)
        {
            $activityLog = PetActivityLogFactory::createReadLog($this->em, $pet, '%pet:' . $pet->getId() . '.name% had ' . $fun . ' helping %user:' . $pet->getOwner()->getId() . '.name% ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . '.');
        }
        else if($roll <= 10)
        {
            $activityLog = PetActivityLogFactory::createReadLog($this->em, $pet, '%pet:' . $pet->getId() . '.name% had ' . $fun . ' helping %user:' . $pet->getOwner()->getId() . '.name% ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . ', and found a Crooked Stick!');
            $receivedItems = $this->inventoryService->petCollectsItemWithDetails('Crooked Stick', $pet, $pet->getName() . ' found this while helping ' . $pet->getOwner()->getName() . ' ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . '.', $activityLog)->receivedItems;
        }
        else if($roll <= 12)
        {
            $activityLog = PetActivityLogFactory::createReadLog($this->em, $pet, '%pet:' . $pet->getId() . '.name% had ' . $fun . ' helping %user:' . $pet->getOwner()->getId() . '.name% ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . ', and found a Chanterelle!');
            $receivedItems = $this->inventoryService->petCollectsItemWithDetails('Chanterelle', $pet, $pet->getName() . ' found this while helping ' . $pet->getOwner()->getName() . ' ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . '.', $activityLog)->receivedItems;
        }
        else if($roll <= 13)
        {
            $activityLog = PetActivityLogFactory::createReadLog($this->em, $pet, '%pet:' . $pet->getId() . '.name% had ' . $fun . ' helping %user:' . $pet->getOwner()->getId() . '.name% ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . ', and found some Witch-hazel!');
            $receivedItems = $this->inventoryService->petCollectsItemWithDetails('Witch-hazel', $pet, $pet->getName() . ' found this while helping ' . $pet->getOwner()->getName() . ' ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . '.', $activityLog)->receivedItems;
        }
        else //if($roll <= 15)
        {
            $activityLog = PetActivityLogFactory::createReadLog($this->em, $pet, '%pet:' . $pet->getId() . '.name% had ' . $fun . ' helping %user:' . $pet->getOwner()->getId() . '.name% ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . ', and found a Weird Beetle!');
            $receivedItems = $this->inventoryService->petCollectsItemWithDetails('Weird Beetle', $pet, $pet->getName() . ' found this while helping ' . $pet->getOwner()->getName() . ' ' . $harvestOrReplant . ' the ' . $plant->getPlant()->getName() . '.', $activityLog)->receivedItems;
        }

        $activityLog
            ->setIcon('ui/affection')
            ->addTags(PetActivityLogTagHelpers::findByNames($this->em, [ 'Greenhouse' ]))
            ->setChanges($pet, $changes->compare($pet))
        ;

        return [ 'log' => $activityLog, 'receivedItems' => $receivedItems ];
    }

    public function maybeUnlockBeeAura(Pet $pet): void
    {
        $this->hattierService->petMaybeUnlockAura(
            $pet,
            'for the Bees',
            'On the way back home from the Greenhouse, ' . ActivityHelpers::PetName($pet) . ' noticed that a worker bee had made a new home in their hat!',
            'On the way back home from the Greenhouse, ' . ActivityHelpers::PetName($pet) . ' noticed that a worker bee had followed them home!',
            ActivityHelpers::PetName($pet) . ' was followed home by a worker bee...'
        );
    }
}
