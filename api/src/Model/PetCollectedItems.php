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

/**
 * Everything that happened when a pet collected an item. See InventoryService::petCollectsItemWithDetails().
 */
final class PetCollectedItems
{
    /**
     * @param Inventory|null $inventory the item itself; null if it was lost (eaten, transformed, or melted)
     * @param ReceivedItem[] $receivedItems the item - even if it was lost - followed by any extra items the pet got
     */
    public function __construct(
        public readonly ?Inventory $inventory,
        public readonly array $receivedItems,
    )
    {
    }
}
