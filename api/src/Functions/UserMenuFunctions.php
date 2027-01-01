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

namespace App\Functions;

use App\Entity\User;
use App\Entity\UserMenuOrder;
use App\Enum\UnlockableFeatureEnum;
use App\Model\UserMenuItem;
use Doctrine\ORM\EntityManagerInterface;

final class UserMenuFunctions
{
    /** @var array<int, string>  */
    private const array DefaultOrder = [
        'home', 'cookingBuddy', 'basement', 'infinityVault', 'greenhouse', 'beehive', 'dragonDen', 'hollowEarth', 'library',
        'fireplace', 'park', 'plaza', 'museum', 'zoologist', 'market', 'grocer', 'petShelter',
        'bookstore', 'trader', 'hattier', 'fieldGuide', 'mailbox', 'painter', 'florist',
        'journal', 'expeditions', 'achievements'
    ];

    public static function updateUserMenuSortOrder(EntityManagerInterface $em, User $user, array $order): void
    {
        $order = array_filter($order, fn($o) => in_array($o, self::DefaultOrder));

        foreach(self::DefaultOrder as $o)
        {
            if(!in_array($o, $order))
                $order[] = $o;
        }

        $userSortOrderEntity = $em->getRepository(UserMenuOrder::class)->findOneBy([ 'user' => $user ]);

        if(!$userSortOrderEntity)
        {
            $userSortOrderEntity = new UserMenuOrder($user);

            $em->persist($userSortOrderEntity);
        }

        $userSortOrderEntity->setMenuOrder($order);
    }

    /**
     * @param UserMenuItem[] $menuItems
     * @param array<int, string> $userSortOrders
     */
    private static function maybeAddMenuItem(array &$menuItems, string $name, User $user, array $userSortOrders, ?UnlockableFeatureEnum $feature): bool
    {
        if(!$feature)
        {
            $menuItems[] = new UserMenuItem($name, array_search($name, $userSortOrders), null);

            return true;
        }

        $date = $user->getUnlockedFeatureDate($feature);

        if($date == null)
            return false;

        $menuItems[] = new UserMenuItem($name, array_search($name, $userSortOrders), $date);

        return true;
    }

    /**
     * @return array{items: UserMenuItem[], numberLocked: int}
     */
    public static function getUserMenuItems(EntityManagerInterface $em, User $user): array
    {
        $userSortOrderEntity = $em->getRepository(UserMenuOrder::class)->findOneBy([ 'user' => $user ]);

        /** @var array<int, string> $userSortOrder */
        $userSortOrder = $userSortOrderEntity
            ? $userSortOrderEntity->getMenuOrder()
            : self::DefaultOrder
        ;

        $menuItems = [];
        $locked =
            (self::maybeAddMenuItem($menuItems, 'home', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'cookingBuddy', $user, $userSortOrder, UnlockableFeatureEnum::CookingBuddy) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'basement', $user, $userSortOrder, UnlockableFeatureEnum::Basement) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'infinityVault', $user, $userSortOrder, UnlockableFeatureEnum::InfinityVault) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'greenhouse', $user, $userSortOrder, UnlockableFeatureEnum::Greenhouse) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'beehive', $user, $userSortOrder, UnlockableFeatureEnum::Beehive) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'fireplace', $user, $userSortOrder, UnlockableFeatureEnum::Fireplace) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'dragonDen', $user, $userSortOrder, UnlockableFeatureEnum::DragonDen) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'library', $user, $userSortOrder, UnlockableFeatureEnum::Library) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'park', $user, $userSortOrder, UnlockableFeatureEnum::Park) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'plaza', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'museum', $user, $userSortOrder, UnlockableFeatureEnum::Museum) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'zoologist', $user, $userSortOrder, UnlockableFeatureEnum::Zoologist) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'market', $user, $userSortOrder, UnlockableFeatureEnum::Market) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'grocer', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'petShelter', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'bookstore', $user, $userSortOrder, UnlockableFeatureEnum::Bookstore) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'trader', $user, $userSortOrder, UnlockableFeatureEnum::Trader) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'hattier', $user, $userSortOrder, UnlockableFeatureEnum::Hattier) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'fieldGuide', $user, $userSortOrder, UnlockableFeatureEnum::FieldGuide) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'mailbox', $user, $userSortOrder, UnlockableFeatureEnum::Mailbox) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'painter', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'florist', $user, $userSortOrder, UnlockableFeatureEnum::Florist) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'journal', $user, $userSortOrder, null) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'expeditions', $user, $userSortOrder, UnlockableFeatureEnum::Expeditions) ? 0 : 1) +
            (self::maybeAddMenuItem($menuItems, 'achievements', $user, $userSortOrder, null) ? 0 : 1);

        return [
            'items' => $menuItems,
            'numberLocked' => $locked
        ];
    }
}
