/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
export interface GotStuffSerializationGroup
{
  title: string|null; // may contain markdown
  messages: string[];
  items: ReceivedItemSerializationGroup[];
  moneys: number;
  recyclingPoints: number;
  greenhousePlots: number;
  basementSpace: number;
  styles: { name: string, image: string }[]; // Hattier styles
  pets: ReceivedPetSerializationGroup[];
}

export interface ReceivedPetSerializationGroup
{
  name: string;
  colorA: string;
  colorB: string;
  scale: number;
  species: { name: string, image: string };
}

export interface ReceivedItemSerializationGroup
{
  item: { name: string, image: string };
  spice: { name: string, isSuffix: boolean }|null;
  enchantment: { name: string, isSuffix: boolean }|null;
  lost: boolean; // received, but immediately lost (eaten by the pet that found it, for example)
  quantity: number;
}
