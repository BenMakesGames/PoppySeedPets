/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import {PetActivitySerializationGroup} from "./pet-activity-logs/pet-activity.serialization-group";
import {GotStuffSerializationGroup} from "./got-stuff.serialization-group";
import {MyAccountSerializationGroup} from "./my-account/my-account.serialization-group";

export interface ApiResponseModel<T>
{
  success: boolean;
  errors?: string[];
  user?: MyAccountSerializationGroup;
  data: T;
  activity?: PetActivitySerializationGroup[];
  gotStuff?: GotStuffSerializationGroup;
  event: any;
  reloadPets?: boolean;
  reloadInventory?: boolean;
}
