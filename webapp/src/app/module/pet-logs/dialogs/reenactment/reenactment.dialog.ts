/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { Component, ElementRef, Inject, OnInit, ViewChild } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialog, MatDialogRef } from "@angular/material/dialog";
import { MyPetSerializationGroup } from "../../../../model/my-pet/my-pet.serialization-group";
import { PetAppearanceComponent } from "../../../shared/component/pet-appearance/pet-appearance.component";
import { ActivityLogTagSerializationGroup } from "../../../../model/activity-log-tag.serialization-group";
import { ToolItemSerializationGroup } from "../../../../model/public-profile/tool-item.serialization-group";
import { RouterLink } from "@angular/router";
import { MarkdownComponent } from "ngx-markdown";

@Component({
    imports: [
        PetAppearanceComponent,
        MarkdownComponent,
        RouterLink,
    ],
    templateUrl: './reenactment.dialog.html',
    styleUrl: './reenactment.dialog.scss'
})
export class ReenactmentDialog implements OnInit
{
  /**
   * petPositions: where pets stand in the picture. the first position is the "main" one (the player's own pet,
   * when the activity was just delivered); the created item, if any, floats above it. activities with more pets
   * than positions get extra positions generated (see getPetPositions), but it's better to define enough by hand!
   */
  public static readonly locationPictures: { [key: string]: LocationPicture } = {
    'Location: Neighborhood': {
      image: 'neighborhood',
      petPositions: [
        { x: 36, y: 76, scale: 12 },
        { x: 25, y: 74, scale: 10 },
        { x: 47, y: 74, scale: 10 },
        { x: 14, y: 72, scale: 9 },
      ],
      interestingness: 0,
    },
    'Location: Abandoned Quarry': {
      image: 'abandoned-quarry',
      petPositions: [
        { x: 48, y: 34, scale: 8 },
        { x: 40, y: 32, scale: 7 },
        { x: 56, y: 32, scale: 7 },
        { x: 32, y: 30, scale: 6 },
      ],
      interestingness: 0,
    },
    'Location: Micro-jungle': {
      image: 'micro-jungle',
      petPositions: [
        { x: 60, y: 88, scale: 15 },
        { x: 46, y: 86, scale: 13 },
        { x: 74, y: 86, scale: 13 },
        { x: 32, y: 84, scale: 11 },
      ],
      interestingness: 0,
    },
    'Location: Stream': {
      image: 'stream',
      petPositions: [
        { x: 52, y: 65, scale: 20 },
        { x: 34, y: 63, scale: 17 },
        { x: 70, y: 63, scale: 17 },
        { x: 16, y: 61, scale: 15 },
      ],
      interestingness: 0,
    },
    'Location: Noetala\'s Cocoon': {
      image: 'noetala',
      petPositions: [
        { x: 30, y: 95, scale: 13 },
        { x: 18, y: 93, scale: 11 },
        { x: 42, y: 93, scale: 11 },
        { x: 6, y: 91, scale: 10 },
      ],
      interestingness: 1000
    },
    'Location: Small Lake': {
      image: 'lake',
      petPositions: [
        { x: 68, y: 71, scale: 11 },
        { x: 58, y: 69, scale: 9 },
        { x: 78, y: 69, scale: 9 },
        { x: 48, y: 67, scale: 8 },
      ],
      interestingness: 0,
    },
    'Location: Hollow Log': {
      image: 'hollow-log',
      petPositions: [
        { x: 31, y: 29, scale: 22 },
        { x: 11, y: 27, scale: 19 },
        { x: 51, y: 27, scale: 19 },
        { x: 71, y: 25, scale: 16 },
      ],
      interestingness: 0,
    },
    'Location: Beach': {
      image: 'beach',
      petPositions: [
        { x: 54, y: 89, scale: 24 },
        { x: 32, y: 87, scale: 20 },
        { x: 76, y: 87, scale: 20 },
        { x: 10, y: 85, scale: 18 },
      ],
      interestingness: 0,
    },
    'Location: At Home': {
      image: 'living-room',
      petPositions: [
        { x: 46, y: 89, scale: 24 },
        { x: 24, y: 87, scale: 20 },
        { x: 68, y: 87, scale: 20 },
        { x: 90, y: 85, scale: 18 },
      ],
      interestingness: 0,
    },
    'Location: Icy Moon': {
      image: 'icy-moon',
      petPositions: [
        { x: 30, y: 86, scale: 20 },
        { x: 12, y: 84, scale: 17 },
        { x: 48, y: 84, scale: 17 },
        { x: 66, y: 82, scale: 15 },
      ],
      interestingness: 0,
    },
    'Location: Escaping Icy Moon': {
      image: 'escaping-icy-moon-explosion',
      petPositions: [
        { x: 99, y: 104, scale: 30 },
        { x: 72, y: 102, scale: 26 },
        { x: 72, y: 102, scale: 26 },
        { x: 45, y: 100, scale: 22 },
      ],
      interestingness: 9999,
    },
    'Location: Hedge Maze': {
      image: 'hedge-maze',
      petPositions: [
        { x: 17, y: 67, scale: 15 },
        { x: 31, y: 65, scale: 13 },
        { x: 31, y: 65, scale: 13 },
        { x: 45, y: 63, scale: 11 },
      ],
      interestingness: 0,
    },
    'Location: Hedge Maze Sphinx': {
      image: 'hedge-maze-sphinx',
      petPositions: [
        { x: 19, y: 56, scale: 12 },
        { x: 8, y: 54, scale: 10 },
        { x: 30, y: 54, scale: 10 },
        { x: 41, y: 52, scale: 9 },
      ],
      interestingness: 1000,
    },
    'Location: Hedge Maze Light Puzzle': {
      image: 'hedge-maze-light-puzzle',
      petPositions: [
        { x: 74, y: 64, scale: 14, flipped: true },
        { x: 61, y: 62, scale: 12, flipped: true },
        { x: 87, y: 62, scale: 12, flipped: true },
        { x: 48, y: 60, scale: 10, flipped: true },
      ],
      interestingness: 1000,
    },
    'Isekai Location: Bug Army': {
      image: 'bug-army',
      petPositions: [
        { x: 85, y: 103, scale: 35 },
        { x: 53, y: 101, scale: 30 },
        { x: 53, y: 101, scale: 30 },
        { x: 21, y: 99, scale: 26 },
      ],
      interestingness: 1000,
    },
    'Isekai Location: Celestial Temple': {
      image: 'celestial-temple',
      petPositions: [
        { x: 61, y: 89, scale: 4 },
        { x: 53, y: 87, scale: 3 },
        { x: 69, y: 87, scale: 3 },
        { x: 45, y: 85, scale: 3 },
      ],
      interestingness: 1000,
    },
  };

  reenactments: NormalizedReenactment[];
  slideCount = 0;
  howManyMore: number;

  constructor(
    @Inject(MAT_DIALOG_DATA) private data: any,
    private dialogRef: MatDialogRef<ReenactmentDialog>
  )
  {
    this.reenactments = data.reenactments.map((r: Reenactment) => {
      const tagNames = r.tags.map(t => t.title);

      const locationKey = Object.keys(ReenactmentDialog.locationPictures)
        .sort((k1, k2) => ReenactmentDialog.locationPictures[k2].interestingness - ReenactmentDialog.locationPictures[k1].interestingness)
        .find(key => tagNames.includes(key));

      let image: string|null = null;
      let positions: PetPosition[] = [];

      if(locationKey)
      {
        const location = ReenactmentDialog.locationPictures[locationKey];

        image = '/assets/images/camera/backgrounds/' + location.image + '.svg';
        positions = ReenactmentDialog.getPetPositions(location.petPositions, r.pets.length);
      }
      else
        positions = r.pets.map(() => ({ x: -9999, y: 0, scale: 0 }));

      const pets: PositionedPet[] = r.pets.map((p, i) => {
        // copy, so we don't alter the log's pet data
        const pet: MyPetSerializationGroup = { ...p.pet };

        if(p.tool)
        {
          pet.tool = {
            id: 0,
            item: p.tool,
            illusion: null,
            enchantment: null,
          };
        }

        // pets lower in the picture are closer to the camera, so are drawn in front
        return { pet: pet, position: positions[i], zIndex: 1 + Math.round(positions[i].y * 10) };
      });

      return {
        pets: pets,
        mainPosition: positions[0] ?? { x: -9999, y: 0, scale: 0 },
        item: r.createdItems.length > 0 ? r.createdItems[0].item : null,
        caption: r.caption,
        image: image,
      };
    });

    this.howManyMore = data.howManyMore;

    this.slideCount = this.reenactments.length + (this.howManyMore > 0 ? 1 : 0);
  }

  /**
   * Returns exactly `count` positions: the location's hand-placed positions first, then (if there are more pets
   * than hand-placed positions) generated positions which fan out behind the last hand-placed one.
   */
  public static getPetPositions(defined: PetPosition[], count: number): PetPosition[]
  {
    const positions = defined.slice(0, count);
    const last = defined[defined.length - 1];

    for(let i = positions.length; i < count; i++)
    {
      const extra = i - defined.length + 1;
      const side = extra % 2 === 1 ? -1 : 1;
      const distance = Math.ceil(extra / 2);
      const x = last.x + side * distance * Math.max(6, last.scale * 0.8);

      positions.push({
        // wrap back into the picture, if we've wandered off the side
        x: Math.min(95, Math.max(5, x)),
        y: last.y - distance * 2,
        scale: Math.max(2, last.scale * Math.pow(0.9, distance)),
        flipped: last.flipped,
      });
    }

    return positions;
  }

  ngOnInit()
  {
    setTimeout(() => this.reenactmentsContainer.nativeElement.scrollLeft = 0, 0);
  }

  @ViewChild('reenactmentsContainer') reenactmentsContainer: ElementRef;

  doPrevious()
  {
    let scrollPosition = Math.ceil(this.reenactmentsContainer.nativeElement.scrollLeft / this.reenactmentsContainer.nativeElement.clientWidth);

    document.getElementById('reenactment' + Math.max(0, scrollPosition - 1)).scrollIntoView();
  }

  doNext()
  {
    let scrollPosition = Math.floor(this.reenactmentsContainer.nativeElement.scrollLeft / this.reenactmentsContainer.nativeElement.clientWidth);

    document.getElementById('reenactment' + Math.min(this.slideCount - 1, scrollPosition + 1)).scrollIntoView();
  }

  doCloseDialog()
  {
    this.dialogRef.close();
  }

  public static open(matDialog: MatDialog, reenactments: Reenactment[], howManyMore: number)
  {
    return matDialog.open(ReenactmentDialog, {
      data: {
        reenactments: reenactments,
        howManyMore: howManyMore
      },
      panelClass: 'reenactment-dialog',
      width: 'min(480px, 80vw, calc(80vh - 4rem))'
    });
  }
}

export interface Reenactment
{
  pets: { pet: MyPetSerializationGroup, tool: ToolItemSerializationGroup|null|undefined }[];
  tags: ActivityLogTagSerializationGroup[];
  createdItems: { item: { name: string, image: string } }[];
  caption: string;
}

interface LocationPicture
{
  image: string;
  petPositions: PetPosition[];
  interestingness: number;
}

interface PositionedPet
{
  pet: MyPetSerializationGroup;
  position: PetPosition;
  zIndex: number;
}

interface NormalizedReenactment
{
  pets: PositionedPet[];
  mainPosition: PetPosition;
  item: { name: string, image: string }|null;
  caption: string;
  image: string|null;
}

interface PetPosition {
  x: number;
  y: number;
  scale: number;
  flipped?: boolean;
}
