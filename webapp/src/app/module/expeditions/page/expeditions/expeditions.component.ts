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
    templateUrl: './expeditions.component.html',
    styleUrls: ['./expeditions.component.scss'],
    standalone: false
})
export class ExpeditionsComponent implements OnInit, OnDestroy {
  pageMeta = { title: 'Expeditions' };

  expeditionsSubscription = Subscription.EMPTY;
  expeditions: ExpeditionDto[]|null = null;

  constructor(private readonly api: ApiService)
  {
  }

  ngOnInit() {
    this.expeditionsSubscription = this.api.get<ExpeditionDto[]>('/expedition').subscribe({
      next: r => {
        this.expeditions = r.data;
      }
    });
  }

  ngOnDestroy() {
    this.expeditionsSubscription.unsubscribe();
  }
}

interface ExpeditionDto
{
  location: string;
  name: string;
  image: string;
  status: string;
  timesLed: number;
  activityLogTag: string;
  completedBy: HelperPetSerializationGroup|null;
}
