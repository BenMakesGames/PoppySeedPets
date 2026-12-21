/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { Pipe, PipeTransform } from '@angular/core';
import { PetActivitySerializationGroup } from "../../../model/pet-activity-logs/pet-activity.serialization-group";
import { PetChangesSerializationGroup } from "../../../model/pet-activity-logs/pet-changes.serialization-group";

/**
 * An activity log can involve several pets; this picks out how the log changed one specific pet.
 */
@Pipe({
  standalone: true,
  name: 'petChangesInLog'
})
export class PetChangesInLogPipe implements PipeTransform {

  transform(log: PetActivitySerializationGroup, petId: number): PetChangesSerializationGroup|null {
    return log.pets?.find(p => p.pet.id === petId)?.changes ?? null;
  }

}
