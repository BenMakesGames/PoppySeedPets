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

namespace App\Controller\Expedition;

use App\Entity\Pet;
use App\Entity\UserExpeditionLocation;
use App\Enum\SerializationGroupEnum;
use App\Enum\UnlockableFeatureEnum;
use App\Exceptions\PSPNotUnlockedException;
use App\Service\ResponseService;
use App\Service\UserAccessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Attribute\Groups;

#[Route("/expedition")]
class GetExpeditionsController
{
    #[Route("", methods: ["GET"])]
    #[IsGranted("IS_AUTHENTICATED_FULLY")]
    public function getExpeditions(
        ResponseService $responseService, EntityManagerInterface $em, UserAccessor $userAccessor
    ): JsonResponse
    {
        $user = $userAccessor->getUserOrThrow();

        if(!$user->hasUnlockedFeature(UnlockableFeatureEnum::Expeditions))
            throw new PSPNotUnlockedException('Expeditions');

        $expeditions = $em->getRepository(UserExpeditionLocation::class)->findBy([ 'user' => $user ], [ 'discoveredOn' => 'ASC', 'id' => 'ASC' ]);

        return $responseService->success(
            array_map(ExpeditionResponse::fromProgress(...), $expeditions),
            [ SerializationGroupEnum::EXPEDITIONS, SerializationGroupEnum::HELPER_PET ]
        );
    }
}

final readonly class ExpeditionResponse
{
    public function __construct(
        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public string $location,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public string $name,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public string $image,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public string $status,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public int $timesLed,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public string $activityLogTag,

        #[Groups([ SerializationGroupEnum::EXPEDITIONS ])]
        public ?Pet $completedBy,
    )
    {
    }

    public static function fromProgress(UserExpeditionLocation $progress): self
    {
        $location = $progress->getLocation();

        return new self(
            location: $location->value,
            name: $location->getName(),
            image: $location->getImage(),
            status: $location->describeStage($progress->getStage()),
            timesLed: $progress->getExpeditions(),
            activityLogTag: $location->getActivityLogTag(),
            completedBy: $progress->getCompletedBy(),
        );
    }
}
