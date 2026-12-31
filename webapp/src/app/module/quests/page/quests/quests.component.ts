/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { Component, OnDestroy, OnInit } from '@angular/core';
import { Subscription } from "rxjs";
import { ApiService } from "../../../shared/service/api.service";
import { HelperPetSerializationGroup } from "../../../../model/helper-pet.serialization-group";

@Component({
    templateUrl: './quests.component.html',
    styleUrls: ['./quests.component.scss'],
    standalone: false
})
export class QuestsComponent implements OnInit, OnDestroy {
  pageMeta = { title: 'Quests' };

  questsSubscription = Subscription.EMPTY;
  quests: QuestDto[]|null = null;

  constructor(private readonly api: ApiService)
  {
  }

  ngOnInit() {
    this.questsSubscription = this.api.get<QuestDto[]>('/quest').subscribe({
      next: r => {
        this.quests = r.data;
      }
    });
  }

  ngOnDestroy() {
    this.questsSubscription.unsubscribe();
  }
}

interface QuestDto
{
  location: string;
  name: string;
  image: string;
  status: string;
  expeditions: number;
  activityLogTag: string;
  completedBy: HelperPetSerializationGroup|null;
}
