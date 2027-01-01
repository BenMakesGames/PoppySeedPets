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

use App\Entity\Inventory;
use App\Entity\Item;
use App\Service\IRandom;

interface IHouseSim
{
    public function getInventoryCount(): int;
    public function hasInventory(HouseSimRecipe $recipe): bool;

    public function loseItem(Item|string $item, int $quantity = 1): void;

    /**
     * @param Item[]|string[] $items
     */
    public function loseOneOf(IRandom $rng, array $items): string;

    /**
     * @return bool false if the item was not added to the simulated house, in which case the caller must persist it
     */
    public function addInventory(?Inventory $i): bool;

    /**
     * @return Inventory[]
     */
    public function getInventoryToRemove(): array;

    /**
     * @return Inventory[]
     */
    public function getInventoryToPersist(): array;
}