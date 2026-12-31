/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { Pipe, PipeTransform, Type } from '@angular/core';
import { BeehiveIconComponent } from "../component/icons/beehive-icon/beehive-icon.component";
import { DragonDenIconComponent } from "../component/icons/dragon-den-icon/dragon-den-icon.component";
import { FireplaceIconComponent } from "../component/icons/fireplace-icon/fireplace-icon.component";
import { GreenhouseIconComponent } from "../component/icons/greenhouse-icon/greenhouse-icon.component";
import { HomeIconComponent } from "../component/icons/home-icon/home-icon.component";
import { PetShelterIconComponent } from "../component/icons/pet-shelter-icon/pet-shelter-icon.component";

@Pipe({
  standalone: true,
  name: 'locationIcon'
})
export class LocationIconPipe implements PipeTransform {

  // keys are the API's PetLocationEnum values
  private static readonly LocationIcons: Record<string, Type<unknown>> = {
    'home': HomeIconComponent,
    'daycare': PetShelterIconComponent,
    'beehive': BeehiveIconComponent,
    'fireplace': FireplaceIconComponent,
    'greenhouse': GreenhouseIconComponent,
    'dragon den': DragonDenIconComponent,
  };

  transform(location: string): Type<unknown>|null {
    return LocationIconPipe.LocationIcons[location] ?? null;
  }

}
