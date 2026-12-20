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

use App\Entity\User;
use App\Enum\GreenhouseEventEnum;
use App\Enum\LocationEnum;
use App\Exceptions\PSPInvalidOperationException;
use App\Exceptions\PSPNotUnlockedException;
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
        private readonly InventoryService $inventoryService
    )
    {
    }

    #[Route("/resolveEvent", methods: ["POST"])]
    #[IsGranted("IS_AUTHENTICATED_FULLY")]
    public function resolveEvent(
        ResponseService $responseService, EntityManagerInterface $em, GreenhouseService $greenhouseService,
        UserAccessor $userAccessor
    ): JsonResponse
    {
        $user = $userAccessor->getUserOrThrow();

        $greenhouse = $user->getGreenhouse()
            ?? throw new PSPNotUnlockedException('Greenhouse');

        $event = $greenhouseService->getCurrentEvent($greenhouse)
            ?? throw new PSPInvalidOperationException('There\'s nothing unusual going on in your Greenhouse right now.');

        $message = match($event)
        {
            GreenhouseEventEnum::Goat => $this->shooGoat($user),
        };

        $greenhouseService->restartWeedTimer($greenhouse);

        PlayerLogFactory::create($em, $user, $message, [ 'Greenhouse' ]);

        $em->flush();

        return $responseService->success($message);
    }

    private function shooGoat(User $user): string
    {
        foreach([ 'Creamy Milk', 'Plain Yogurt', 'Fluff', 'Talon' ] as $itemName)
            $this->inventoryService->receiveItem($itemName, $user, $user, 'Left behind by a goat that visited ' . $user->getName() . '\'s Greenhouse.', LocationEnum::Home);

        return 'You shoo away the goat. It bounds off into the jungle, leaving behind some Creamy Milk, Plain Yogurt, Fluff, and a Talon!';
    }
}
