/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { DecimalPipe } from "@angular/common";
import { Component, inject } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialog, MatDialogRef } from "@angular/material/dialog";
import { MarkdownComponent } from "ngx-markdown";
import { GotStuffSerializationGroup } from "../../model/got-stuff.serialization-group";
import { ItemNameWithBonusComponent } from "../../module/shared/component/item-name-with-bonus/item-name-with-bonus.component";
import { PetAppearanceComponent } from "../../module/shared/component/pet-appearance/pet-appearance.component";

const CLOSE_LABELS = [
  'Woo!',
  'Noice!',
  'Hey - alright!',
  'Dope.',
  'Yus!',
  'Merci beaucoup!',
  'Nicenicenice.',
  'Awww yeah!',
  'Don\'t mind if I do!',
  '*makes grabby motions with hands*',
];

const NO_TREASURE_CLOSE_LABELS = [
  'Darn.',
  'Aw, heck.',
  'Noooo...',
  'Fiiiiiine.',
  'So be it.',
];

/**
 * Opened automatically for any API response which contains "gotStuff"; see MessagesService.
 */
@Component({
  templateUrl: './got-stuff.dialog.html',
  imports: [
    DecimalPipe,
    MarkdownComponent,
    ItemNameWithBonusComponent,
    PetAppearanceComponent,
  ],
  styleUrls: ['./got-stuff.dialog.scss']
})
export class GotStuffDialog {
  readonly gotStuff = inject<GotStuffSerializationGroup>(MAT_DIALOG_DATA);

  readonly title = this.gotStuff.title ?? 'You Got Stuff!';

  readonly hasTreasure =
    this.gotStuff.items.some(i => !i.lost) ||
    this.gotStuff.pets.length > 0 ||
    this.gotStuff.moneys > 0 ||
    this.gotStuff.recyclingPoints > 0 ||
    this.gotStuff.greenhousePlots > 0 ||
    this.gotStuff.basementSpace > 0 ||
    this.gotStuff.styles.length > 0
  ;

  readonly closeLabel = GotStuffDialog.pickRandom(this.hasTreasure ? CLOSE_LABELS : NO_TREASURE_CLOSE_LABELS);

  private readonly dialogRef = inject(MatDialogRef<GotStuffDialog>);

  doClose()
  {
    this.dialogRef.close();
  }

  private static pickRandom(labels: string[]): string
  {
    return labels[Math.floor(Math.random() * labels.length)];
  }

  public static open(matDialog: MatDialog, gotStuff: GotStuffSerializationGroup): MatDialogRef<GotStuffDialog>
  {
    return matDialog.open(GotStuffDialog, {
      data: gotStuff,
      autoFocus: 'dialog', // focusing the button would scroll long messages out of view
    });
  }
}
