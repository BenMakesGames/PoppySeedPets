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

use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\UnreadPetActivityLog;
use Doctrine\ORM\EntityManagerInterface;

final class PetActivityLogFactory
{
    /**
     * Create a log about a single pet, which the pet's owner will be shown the next time they load a page.
     */
    public static function createUnreadLog(EntityManagerInterface $em, Pet $pet, string $message): PetActivityLog
    {
        return self::createUnreadGroupLog($em, [ $pet ], $message);
    }

    /**
     * Create a log which is already marked as having been read.
     */
    public static function createReadLog(EntityManagerInterface $em, Pet $pet, string $message): PetActivityLog
    {
        return self::createReadGroupLog($em, [ $pet ], $message);
    }

    /**
     * Create ONE log shared by several pets (a hangout, a group activity, a park event...), which every
     * participating pet's owner will be shown. A player who owns several of the participants sees the log once.
     *
     * Use $log->setChanges($pet, ...) to record each pet's stat changes.
     *
     * @param Pet[] $pets must not be empty (throws if it is)
     */
    public static function createUnreadGroupLog(EntityManagerInterface $em, array $pets, string $message): PetActivityLog
    {
        $log = self::createReadGroupLog($em, $pets, $message);

        foreach($log->getPets() as $logPet)
            self::markUnreadForPet($em, $log, $logPet->getPet());

        return $log;
    }

    /**
     * Create ONE log shared by several pets, already marked as having been read.
     *
     * @param Pet[] $pets must not be empty (throws if it is)
     */
    public static function createReadGroupLog(EntityManagerInterface $em, array $pets, string $message): PetActivityLog
    {
        $log = new PetActivityLog(pets: $pets, entry: $message);

        $em->persist($log);

        return $log;
    }

    /**
     * Add another pet to an existing log, and mark it as unread for that pet's owner.
     */
    public static function addUnreadPet(EntityManagerInterface $em, PetActivityLog $log, Pet $pet): PetActivityLog
    {
        if($log->hasPet($pet))
            return $log;

        $log->addPet($pet);

        self::markUnreadForPet($em, $log, $pet);

        return $log;
    }

    private static function markUnreadForPet(EntityManagerInterface $em, PetActivityLog $log, Pet $pet): void
    {
        $em->persist(new UnreadPetActivityLog(pet: $pet, petActivityLog: $log));
    }
}
