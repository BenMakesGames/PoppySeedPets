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

namespace App\Enum;
namespace App\Controller\Greenhouse;

use App\Entity\Inventory;
use App\Entity\User;
use App\Enum\GreenhouseEventEnum;
use App\Enum\LocationEnum;
use App\Exceptions\PSPInvalidOperationException;
use App\Exceptions\PSPNotUnlockedException;
use App\Functions\EnchantmentRepository;
use App\Functions\PlayerLogFactory;
use App\Service\GreenhouseService;
use App\Service\InventoryService;
use App\Service\ResponseService;
use App\Service\UserAccessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route("/greenhouse")]
class ResolveEventController
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly EntityManagerInterface $em
    )
    {
    }

    #[Route("/resolveEvent", methods: ["POST"])]
    #[IsGranted("IS_AUTHENTICATED_FULLY")]
    public function resolveEvent(
        ResponseService $responseService, GreenhouseService $greenhouseService, UserAccessor $userAccessor
    ): JsonResponse
    {
        $user = $userAccessor->getUserOrThrow();

        $greenhouse = $user->getGreenhouse()
            ?? throw new PSPNotUnlockedException('Greenhouse');

        $event = $greenhouseService->getCurrentEvent($greenhouse)
            ?? throw new PSPInvalidOperationException('There\'s nothing unusual going on in your Greenhouse right now.');

        [ $message, $itemsReceived ] = match($event)
        {
            GreenhouseEventEnum::Goat => $this->shooGoat($user),
            GreenhouseEventEnum::GravitationalWaves => $this->fixSpaceTime($user),
            GreenhouseEventEnum::OldMechanism => $this->digUpMechanism($user),
            GreenhouseEventEnum::Meteorite => $this->pokeMeteorite($user),
        };

        $title = $event === GreenhouseEventEnum::Meteorite ? '\\*poke, poke\\*' : null;

        $greenhouseService->restartWeedTimer($greenhouse);

        PlayerLogFactory::create($this->em, $user, $message, [ 'Greenhouse' ]);

        $this->em->flush();

        return $responseService
            ->addReceivedItems($message, $itemsReceived, $title)
            ->success()
        ;
    }

    /**
     * @return array{string, Inventory[]}
     */
    private function shooGoat(User $user): array
    {
        $items = [];

        foreach([ 'Creamy Milk', 'Plain Yogurt', 'Fluff', 'Talon' ] as $itemName)
            $items[] = $this->inventoryService->receiveItem($itemName, $user, $user, 'Left behind by a goat that visited ' . $user->getName() . '\'s Greenhouse.', LocationEnum::Home);

        return [ 'You shoo away the goat. It bounds off into the jungle, leaving behind some Creamy Milk, Plain Yogurt, Fluff, and a Talon!', $items ];
    }

    /**
     * @return array{string, Inventory[]}
     */
    private function fixSpaceTime(User $user): array
    {
        $items = [];

        for($i = 0; $i < 2; $i++)
            $items[] = $this->inventoryService->receiveItem('Gravitational Waves', $user, $user, $user->getName() . ' smoothed this out of the space-time continuum in their Greenhouse.', LocationEnum::Home);

        return [ 'You smooth out the space-time continuum, and are left holding two Gravitational Waves!', $items ];
    }

    /**
     * @return array{string, Inventory[]}
     */
    private function digUpMechanism(User $user): array
    {
        $mechanism = $this->inventoryService->receiveItem('Rusted, Busted Mechanism', $user, $user, $user->getName() . ' dug this up outside their Greenhouse.', LocationEnum::Home);

        return [ 'You dig up the contraption. It\'s a Rusted, Busted Mechanism! Who knows how long it\'s been buried out here...', [ $mechanism ] ];
    }

    /**
     * @return array{string, Inventory[]}
     */
    private function pokeMeteorite(User $user): array
    {
        $meteorite = $this->inventoryService->receiveItem('Meteorite', $user, $user, 'This fell out of the sky, and landed outside ' . $user->getName() . '\'s Greenhouse.', LocationEnum::Home);

        $stick = $this->inventoryService->receiveItem('Crooked Stick', $user, $user, $user->getName() . ' poked a smoking Meteorite with this.', LocationEnum::Home)
            ->setEnchantment(EnchantmentRepository::findOneByName($this->em, 'Burnt'));

        return [ 'You poke it with a Crooked Stick, which immediately catches fire! Once everything\'s cooled down, you collect the Meteorite, and your now-Burnt Crooked Stick.', [ $meteorite, $stick ] ];
    }
}
