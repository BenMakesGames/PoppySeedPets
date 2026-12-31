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
use App\Entity\PetActivityLog;
use App\Functions\ActivityHelpers;
use App\Functions\ArrayFunctions;
use App\Functions\ItemRepository;
use App\Model\ExpeditionParty;
use App\Service\InventoryService;
use App\Service\IRandom;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Every pet in a party gets ONE item, so "loot" here is always a list of item names: one for each pet, in party order.
 */
class ExpeditionLootService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IRandom $rng,
        private readonly InventoryService $inventoryService
    )
    {
    }

    /**
     * @return list<string>
     */
    public function sameForEveryone(ExpeditionParty $party, string $itemName): array
    {
        return array_map(fn() => $itemName, $party->members);
    }

    /**
     * @param non-empty-list<string> $itemNames
     * @return list<string>
     */
    public function randomForEveryone(ExpeditionParty $party, array $itemNames): array
    {
        return array_map(fn() => $this->rng->rngNextFromArray($itemNames), $party->members);
    }

    /**
     * For really good stuff, which only the leader gets; the other pets get something more modest.
     *
     * @param non-empty-list<string> $itemNamesForOthers
     * @return list<string>
     */
    public function specialForLeader(ExpeditionParty $party, string $itemName, array $itemNamesForOthers): array
    {
        return [ $itemName, ...array_slice($this->randomForEveryone($party, $itemNamesForOthers), 1) ];
    }

    /**
     * @param list<string> $loot
     */
    public function describe(ExpeditionParty $party, array $loot): string
    {
        return ArrayFunctions::list_nice(array_map(
            fn(Pet $pet, string $itemName) => ActivityHelpers::PetName($pet) . ' got ' . ItemRepository::findOneByName($this->em, $itemName)->getNameWithArticle(),
            $party->getPets(),
            $loot
        )) . '!';
    }

    /**
     * @param list<string> $loot
     * @param string $comment "%pet%" is replaced with the name of the pet that got the item
     */
    public function collect(ExpeditionParty $party, array $loot, string $comment, PetActivityLog $activityLog): void
    {
        foreach($party->getPets() as $i => $pet)
            $this->inventoryService->petCollectsItem($loot[$i], $pet, str_replace('%pet%', $pet->getName(), $comment), $activityLog);
    }
}
