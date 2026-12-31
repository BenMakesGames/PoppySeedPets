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

namespace App\Controller\Quest;

use App\Entity\Pet;
use App\Entity\UserQuestLocation;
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

#[Route("/quest")]
class GetQuestsController
{
    #[Route("", methods: ["GET"])]
    #[IsGranted("IS_AUTHENTICATED_FULLY")]
    public function getQuests(
        ResponseService $responseService, EntityManagerInterface $em, UserAccessor $userAccessor
    ): JsonResponse
    {
        $user = $userAccessor->getUserOrThrow();

        if(!$user->hasUnlockedFeature(UnlockableFeatureEnum::Quests))
            throw new PSPNotUnlockedException('Quests');

        $quests = $em->getRepository(UserQuestLocation::class)->findBy([ 'user' => $user ], [ 'discoveredOn' => 'ASC', 'id' => 'ASC' ]);

        return $responseService->success(
            array_map(QuestResponse::fromProgress(...), $quests),
            [ SerializationGroupEnum::QUESTS, SerializationGroupEnum::HELPER_PET ]
        );
    }
}

final readonly class QuestResponse
{
    public function __construct(
        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public string $location,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public string $name,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public string $image,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public string $status,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public int $expeditions,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public string $activityLogTag,

        #[Groups([ SerializationGroupEnum::QUESTS ])]
        public ?Pet $completedBy,
    )
    {
    }

    public static function fromProgress(UserQuestLocation $progress): self
    {
        $location = $progress->getLocation();

        return new self(
            location: $location->value,
            name: $location->getName(),
            image: $location->getImage(),
            status: $location->describeStage($progress->getStage()),
            expeditions: $progress->getExpeditions(),
            activityLogTag: $location->getActivityLogTag(),
            completedBy: $progress->getCompletedBy(),
        );
    }
}
