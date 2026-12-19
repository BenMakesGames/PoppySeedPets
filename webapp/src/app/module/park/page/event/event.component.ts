/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import {Component, OnDestroy, OnInit} from '@angular/core';
import {ActivatedRoute} from "@angular/router";
import {Subscription} from "rxjs";
import {ApiService} from "../../../shared/service/api.service";
import {ApiResponseModel} from "../../../../model/api-response.model";
import {ParkEventSerializationGroup} from "../../../../model/park/park-event.serialization-group";

@Component({
    templateUrl: './event.component.html',
    styleUrls: ['./event.component.scss'],
    standalone: false
})
export class EventComponent implements OnInit, OnDestroy {
  pageMeta = { title: 'Park - Event', song: 'the-ocean' };

  loading = true;
  event: ParkEventSerializationGroup|null = null;

  private eventAjax = Subscription.EMPTY;

  constructor(private api: ApiService, private activatedRoute: ActivatedRoute) { }

  ngOnInit() {
    this.activatedRoute.paramMap.subscribe(params => {
      this.eventAjax.unsubscribe();

      this.loading = true;
      this.event = null;

      this.eventAjax = this.api.get<ParkEventSerializationGroup>('/park/history/' + encodeURIComponent(params.get('id'))).subscribe({
        next: (r: ApiResponseModel<ParkEventSerializationGroup>) => {
          this.event = r.data;
          this.loading = false;
        },
        error: () => {
          this.loading = false;
        }
      });
    });
  }

  ngOnDestroy(): void {
    this.eventAjax.unsubscribe();
  }
}
