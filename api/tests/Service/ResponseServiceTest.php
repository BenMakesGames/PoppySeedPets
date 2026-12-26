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

namespace Service;

use App\Entity\Aura;
use App\Entity\Enchantment;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\ItemFood;
use App\Entity\ItemTool;
use App\Entity\Spice;
use App\Entity\User;
use App\Functions\ActivityHelpers;
use App\Functions\PetActivityLogFactory;
use App\Model\ReceivedItem;
use App\Service\ResponseService;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: Nearly every endpoint responds through ResponseService. When it stopped saving changes for players
 * with no unread logs, some actions appeared to work, but were silently lost.
 *
 * @requires extension pdo_sqlite
 */
class ResponseServiceTest extends InMemoryDatabaseTestCase
{
    public function testSavesChangesEvenWhenThereAreNoUnreadLogs(): void
    {
        $alice = $this->createUser('Alice');
        $this->em->flush();

        $alice->setName('Alicia');

        self::assertSame([], $this->getActivityShownTo($alice));

        $this->em->clear();

        self::assertSame('Alicia', $this->em->find(User::class, $alice->getId())?->getName());
    }

    public function testSharedLogIsShownOnceToEachOwner(): void
    {
        $alice = $this->createUser('Alice');
        $bob = $this->createUser('Bob');

        $pets = [ $this->createPet('Apple', $alice), $this->createPet('Apricot', $alice), $this->createPet('Berry', $bob) ];

        PetActivityLogFactory::createUnreadGroupLog($this->em, $pets, 'They all hung out.');

        $this->em->flush();

        // Alice has two pets on the log, but should only see it once. her seeing it must not mark it as read for Bob.
        self::assertSame([ 'They all hung out.' ], $this->getActivityShownTo($alice));
        self::assertSame([ 'They all hung out.' ], $this->getActivityShownTo($bob));

        self::assertSame([], $this->getActivityShownTo($alice));
        self::assertSame([], $this->getActivityShownTo($bob));
    }

    public function testReceivedItemsAreGroupedAndTheirMessagesFormatted(): void
    {
        $alice = $this->createUser('Alice');
        $pet = $this->createPet('Apple', $alice);
        $this->em->flush();

        $this->logIn($alice);

        $rock = new Item()->setName('Rock')->setImage('rock');
        $spicyRock = new Inventory(owner: $alice, item: $rock)->setSpice(new Spice('Spicy', new ItemFood()));
        $leafy = new Enchantment('Leafy', new ItemTool())->setAura(new Aura('Leaves', 'leaves'));

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);

        $responseService->addReceivedItems(ActivityHelpers::PetName($pet) . ' found rocks.', [
            new Inventory(owner: $alice, item: $rock),
            $spicyRock,
            new Inventory(owner: $alice, item: $rock),
            new ReceivedItem($rock, lost: true),
        ]);
        $responseService->addReceivedItems('Nice!', [], 'Rocks!', moneys: 10, recyclingPoints: 25);
        $responseService->addReceivedItems('Wow!', [], 'This title is too late.', recyclingPoints: 100, greenhousePlots: 3, basementSpace: 60, newStyle: $leafy, newPet: $pet);

        /** @var array<string, mixed> $data */
        $data = json_decode((string)$responseService->success()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        $rockData = [ 'name' => 'Rock', 'image' => 'rock' ];

        self::assertArrayNotHasKey('activity', $data);
        self::assertSame([
            'title' => 'Rocks!',
            'messages' => [ 'Apple found rocks.', 'Nice!', 'Wow!' ],
            'items' => [
                [ 'item' => $rockData, 'spice' => null, 'enchantment' => null, 'lost' => false, 'quantity' => 2 ],
                [ 'item' => $rockData, 'spice' => [ 'name' => 'Spicy', 'isSuffix' => false ], 'enchantment' => null, 'lost' => false, 'quantity' => 1 ],
                [ 'item' => $rockData, 'spice' => null, 'enchantment' => null, 'lost' => true, 'quantity' => 1 ],
            ],
            'moneys' => 10,
            'recyclingPoints' => 125,
            'greenhousePlots' => 3,
            'basementSpace' => 60,
            'styles' => [ [ 'name' => 'Leaves', 'image' => 'leaves' ] ],
            'pets' => [
                [
                    'name' => 'Apple',
                    'colorA' => $pet->getColorA(),
                    'colorB' => $pet->getColorB(),
                    'scale' => $pet->getScale(),
                    'species' => [ 'name' => $pet->getSpecies()->getName(), 'image' => $pet->getSpecies()->getImage() ],
                ],
            ],
        ], $data['gotStuff']);
    }

    /**
     * @return string[] the text of each activity log in the response
     */
    private function getActivityShownTo(User $user): array
    {
        $this->logIn($user);

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);

        /** @var array{activity?: array{entry: string}[]} $data */
        $data = json_decode((string)$responseService->success()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return array_column($data['activity'] ?? [], 'entry');
    }
}
