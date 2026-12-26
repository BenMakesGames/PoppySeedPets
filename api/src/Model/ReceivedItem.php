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

use App\Entity\Enchantment;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Spice;

/**
 * An item to show the player in the "got stuff" dialog. See ResponseService::addReceivedItems().
 */
final class ReceivedItem
{
    /**
     * @param bool $lost the item was received, but immediately lost (eaten by the pet that found it, for example)
     */
    public function __construct(
        public readonly Item $item,
        public readonly ?Spice $spice = null,
        public readonly ?Enchantment $enchantment = null,
        public readonly bool $lost = false,
    )
    {
    }

    public static function fromInventory(Inventory $inventory): self
    {
        return new self($inventory->getItem(), $inventory->getSpice(), $inventory->getEnchantment());
    }

    /**
     * Combines identical items, keeping the order in which each first appears.
     *
     * @param self[] $receivedItems
     * @return list<array{
     *     item: array{name: string, image: string},
     *     spice: array{name: string, isSuffix: bool}|null,
     *     enchantment: array{name: string, isSuffix: bool}|null,
     *     lost: bool,
     *     quantity: int,
     * }>
     */
    public static function toGroupedResponse(array $receivedItems): array
    {
        $groups = [];

        foreach($receivedItems as $received)
        {
            $key = json_encode([
                $received->item->getName(),
                $received->spice?->getName(),
                $received->enchantment?->getName(),
                $received->lost
            ], JSON_THROW_ON_ERROR);

            if(array_key_exists($key, $groups))
            {
                $groups[$key]['quantity']++;
                continue;
            }

            $groups[$key] = [
                'item' => [
                    'name' => $received->item->getName(),
                    'image' => $received->item->getImage(),
                ],
                'spice' => $received->spice === null ? null : [
                    'name' => $received->spice->getName(),
                    'isSuffix' => $received->spice->getIsSuffix(),
                ],
                'enchantment' => $received->enchantment === null ? null : [
                    'name' => $received->enchantment->getName(),
                    'isSuffix' => $received->enchantment->getIsSuffix(),
                ],
                'lost' => $received->lost,
                'quantity' => 1,
            ];
        }

        return array_values($groups);
    }
}
