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

namespace App\Controller\Greenhouse;

use App\Entity\GreenhousePlant;
use App\Enum\LocationEnum;
use App\Enum\PollinatorEnum;
use App\Exceptions\PSPInvalidOperationException;
use App\Exceptions\PSPNotFoundException;
use App\Functions\PlayerLogFactory;
use App\Service\InventoryService;
use App\Service\IRandom;
use App\Service\ResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Service\UserAccessor;

#[Route("/greenhouse")]
class PullUpPlantController
{
    #[Route("/{plant}/pullUp", methods: ["POST"])]
    #[IsGranted("IS_AUTHENTICATED_FULLY")]
    public function pullUpPlant(
        GreenhousePlant $plant, ResponseService $responseService, EntityManagerInterface $em, IRandom $rng,
        InventoryService $inventoryService,
        UserAccessor $userAccessor
    ): JsonResponse
    {
        $user = $userAccessor->getUserOrThrow();

        $greenhouse = $user->getGreenhouse()
            ?? throw new PSPInvalidOperationException("You don't have a Greenhouse!");

        if($plant->getOwner()->getId() !== $user->getId())
            throw new PSPNotFoundException('That plant does not exist.');

        $logMessage = 'You pulled up the ' . $plant->getPlant()->getName() . '.';

        if($plant->getPlant()->getName() === 'Magic Beanstalk')
        {
            $message = 'Pulling up the stalk is surprisingly easy, but perhaps more surprising, you find yourself holding Magic Beans, instead of a stalk!';
            $logMessage .= ' ' . $message;

            $magicBeans = $inventoryService->receiveItem('Magic Beans', $user, $user, 'Received by pulling up a Magic Beanstalk, apparently. Magically.', LocationEnum::Home);

            $responseService->addReceivedItems($message, [ $magicBeans ]);
        }
        else if($plant->getPlant()->getName() === 'Midnight Arch')
        {
            $message = 'Pulling up the arch is surprisingly easy, but perhaps more surprising, you find yourself a Mysterious Seed, instead of a stalk!';
            $logMessage .= ' ' . $message;

            $mysteriousSeed = $inventoryService->receiveItem('Mysterious Seed', $user, $user, 'Received by pulling up a Midnight Arch, apparently. Magically.', LocationEnum::Home);

            $responseService->addReceivedItems($message, [ $mysteriousSeed ]);
        }
        else if($plant->getPlant()->getName() === 'Goat' && $plant->getIsAdult())
        {
            $message = 'The goat, startled, runs into the jungle, shedding a bit of Fluff in the process.';
            $logMessage .= ' ' . $message;

            $fluff = [ $inventoryService->receiveItem('Fluff', $user, $user, 'Dropped by a startled goat.', LocationEnum::Home) ];

            if($rng->rngNextInt(1, 2) === 1)
                $fluff[] = $inventoryService->receiveItem('Fluff', $user, $user, 'Dropped by a startled goat.', LocationEnum::Home);

            $responseService->addReceivedItems($message, $fluff);
        }

        PlayerLogFactory::create($em, $user, $logMessage, [ 'Greenhouse' ]);

        $pollinators = $plant->getPollinators();

        if($pollinators === PollinatorEnum::Butterflies)
            $greenhouse->setButterfliesDismissedOn(new \DateTimeImmutable());
        if($pollinators === PollinatorEnum::Bees1)
            $greenhouse->setBeesDismissedOn(new \DateTimeImmutable());
        if($pollinators === PollinatorEnum::Bees2)
            $greenhouse->setBees2DismissedOn(new \DateTimeImmutable());

        $em->remove($plant);
        $em->flush();

        return $responseService->success();
    }
}
