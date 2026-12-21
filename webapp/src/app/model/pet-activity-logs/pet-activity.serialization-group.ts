/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import {PetChangesSerializationGroup} from "./pet-changes.serialization-group";
import { ActivityLogTagSerializationGroup } from "../activity-log-tag.serialization-group";
import { MyPetSerializationGroup } from "../my-pet/my-pet.serialization-group";
import { ToolItemSerializationGroup } from "../public-profile/tool-item.serialization-group";

export interface PetActivitySerializationGroup
{
  entry: string;
  icon: string;
  createdOn: string;
  interestingness: number;
  tags: ActivityLogTagSerializationGroup[];
  /**
   * every pet that took part in the activity (absent for generic, non-pet messages). when delivered as unread
   * activity, the player's own pets come first.
   */
  pets?: PetActivityLogPetSerializationGroup[];
  createdItems: { item: { name: string, image: string } }[];
}

export interface PetActivityLogPetSerializationGroup
{
  pet: MyPetSerializationGroup;
  changes?: PetChangesSerializationGroup|null;
  equippedItem?: ToolItemSerializationGroup|null;
}
