/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import {Component, ElementRef, OnDestroy, OnInit, Type, ViewChild} from '@angular/core';
import {UserSessionService} from "../../service/user-session.service";
import { MyAccountSerializationGroup, UserMenuItem } from "../../model/my-account/my-account.serialization-group";
import {Subscription} from "rxjs";
import {UserDataService} from "../../service/user-data.service";
import { WeatherService } from "../../module/shared/service/weather.service";
import { ApiService } from "../../module/shared/service/api.service";
import { AchievementsIconComponent } from "../../module/shared/component/icons/achievements-icon/achievements-icon.component";
import { BasementIconComponent } from "../../module/shared/component/icons/basement-icon/basement-icon.component";
import { BeehiveIconComponent } from "../../module/shared/component/icons/beehive-icon/beehive-icon.component";
import { BookstoreIconComponent } from "../../module/shared/component/icons/bookstore-icon/bookstore-icon.component";
import { CookingBuddyIconComponent } from "../../module/shared/component/icons/cooking-buddy-icon/cooking-buddy-icon.component";
import { DragonDenIconComponent } from "../../module/shared/component/icons/dragon-den-icon/dragon-den-icon.component";
import { ExpeditionsIconComponent } from "../../module/shared/component/icons/expeditions-icon/expeditions-icon.component";
import { FieldGuideIconComponent } from "../../module/shared/component/icons/field-guide-icon/field-guide-icon.component";
import { FireplaceIconComponent } from "../../module/shared/component/icons/fireplace-icon/fireplace-icon.component";
import { FloristIconComponent } from "../../module/shared/component/icons/florist-icon/florist-icon.component";
import { GreenhouseIconComponent } from "../../module/shared/component/icons/greenhouse-icon/greenhouse-icon.component";
import { GrocerIconComponent } from "../../module/shared/component/icons/grocer-icon/grocer-icon.component";
import { HattierIconComponent } from "../../module/shared/component/icons/hattier-icon/hattier-icon.component";
import { HomeIconComponent } from "../../module/shared/component/icons/home-icon/home-icon.component";
import { InfinityVaultIconComponent } from "../../module/shared/component/icons/infinity-vault-icon/infinity-vault-icon.component";
import { LibraryIconComponent } from "../../module/shared/component/icons/library-icon/library-icon.component";
import { MailboxIconComponent } from "../../module/shared/component/icons/mailbox-icon/mailbox-icon.component";
import { MarketIconComponent } from "../../module/shared/component/icons/market-icon/market-icon.component";
import { MuseumIconComponent } from "../../module/shared/component/icons/museum-icon/museum-icon.component";
import { PainterIconComponent } from "../../module/shared/component/icons/painter-icon/painter-icon.component";
import { ParkIconComponent } from "../../module/shared/component/icons/park-icon/park-icon.component";
import { PetLogsIconComponent } from "../../module/shared/component/icons/pet-logs-icon/pet-logs-icon.component";
import { PetShelterIconComponent } from "../../module/shared/component/icons/pet-shelter-icon/pet-shelter-icon.component";
import { PlazaIconComponent } from "../../module/shared/component/icons/plaza-icon/plaza-icon.component";
import { TraderIconComponent } from "../../module/shared/component/icons/trader-icon/trader-icon.component";
import { ZoologistIconComponent } from "../../module/shared/component/icons/zoologist-icon/zoologist-icon.component";

@Component({
    selector: 'app-menu',
    templateUrl: './menu.component.html',
    styleUrls: ['./menu.component.scss'],
    standalone: false
})
export class MenuComponent implements OnInit, OnDestroy {

  @ViewChild('skipTarget') skipTarget: ElementRef;

  private userSubscription = Subscription.EMPTY;
  public user: MyAccountSerializationGroup;

  private weatherSubscription = Subscription.EMPTY;
  public isHalloween = false;

  editing = false;
  savingMenuOrder = false;
  skipTargetTabIndex = null;
  revertOrder: UserMenuItem[] = [];
  menu: UserMenuItem[]|null = null;
  showKeyboardShortcuts = false;

  constructor(
    private userSession: UserSessionService, private userData: UserDataService, private weatherService: WeatherService,
    private api: ApiService
  ) { }

  ngOnInit()
  {
    this.userSubscription = this.userData.user.subscribe(u => {
      this.user = u;

      if(this.user)
      {
        if(this.user.menu && (!this.editing || this.savingMenuOrder))
          this.menu = this.user.menu.items.sort((a, b) => a.sortOrder - b.sortOrder);
      }
      else
      {
        this.menu = [];
      }
    });

    this.weatherSubscription = this.weatherService.weather.subscribe(e => {
      this.isHalloween = e && e.length > 0 && e[0].holidays.indexOf('Halloween') >= 0;
    });
  }

  doSkipMenu()
  {
    this.skipTargetTabIndex = 0;
    setTimeout(() => {
      this.skipTarget.nativeElement.focus();
    })
  }

  doSkipTargetBlur()
  {
    this.skipTargetTabIndex = null;
  }

  ngOnDestroy()
  {
    this.userSubscription.unsubscribe();
    this.weatherSubscription.unsubscribe();
  }

  doLogOut() {
    this.userSession.logOut();
  }

  doEditMenu()
  {
    this.revertOrder = [ ...this.menu ];
    this.editing = true;
  }

  doMoveUp(m: UserMenuItem)
  {
    this.doMoveMenuItem(m, -1);
  }

  doMoveDown(m: UserMenuItem)
  {
    this.doMoveMenuItem(m, 1);
  }

  private doMoveMenuItem(m: UserMenuItem, delta: number)
  {
    let i = this.menu.findIndex(um => um.location === m.location);

    const t = this.menu[i];
    this.menu[i] = this.menu[i + delta];
    this.menu[i + delta] = t;
  }

  doSaveEdit()
  {
    this.savingMenuOrder = true;

    const data = {
      order: this.menu.map(um => um.location)
    };

    this.api.patch('/account/menuOrder', data).subscribe({
      next: () => {
        this.editing = false;
        this.savingMenuOrder = false;
      },
      error: () => {
        this.savingMenuOrder = false;
      }
    })
  }

  doCancelEdit()
  {
    this.menu = this.revertOrder;
    this.editing = false;
  }

  readonly MENU_ITEMS: Record<string, MenuItemInfo> = {
    home: {
      icon: HomeIconComponent,
      name: 'Home',
      url: '/home',
      shortcutKey: 'shift.h',
    },
    cookingBuddy: {
      icon: CookingBuddyIconComponent,
      name: 'Cooking Buddy',
      url: '/cookingBuddy',
      shortcutKey: 'code:shift.Comma',
      shortcutDisplay: 'shift+,',
    },
    basement: {
      icon: BasementIconComponent,
      name: 'Basement',
      url: '/basement',
      shortcutKey: 'shift.a',
    },
    infinityVault: {
      icon: InfinityVaultIconComponent,
      name: 'Infinity Vault',
      url: '/infinityVault',
      shortcutKey: 'shift.v',
    },
    greenhouse: {
      icon: GreenhouseIconComponent,
      name: 'Greenhouse',
      url: '/greenhouse',
      shortcutKey: 'shift.e',
    },
    beehive: {
      icon: BeehiveIconComponent,
      name: 'Beehive',
      url: '/beehive',
      shortcutKey: 'shift.b',
    },
    dragonDen: {
      icon: DragonDenIconComponent,
      name: 'Dragon Den',
      url: '/dragon',
      shortcutKey: 'shift.d',
    },
    library: {
      icon: LibraryIconComponent,
      name: 'Library',
      url: '/library',
      shortcutKey: 'shift.y',
    },
    fireplace: {
      icon: FireplaceIconComponent,
      name: 'Fireplace',
      url: '/fireplace',
      shortcutKey: 'shift.f',
    },
    park: {
      icon: ParkIconComponent,
      name: 'Park',
      url: '/park',
      shortcutKey: 'shift.k',
    },
    plaza: {
      icon: PlazaIconComponent,
      name: 'Plaza',
      url: '/plaza',
      shortcutKey: 'shift.z',
    },
    museum: {
      icon: MuseumIconComponent,
      name: 'Museum',
      url: '/museum',
      shortcutKey: 'shift.u',
    },
    market: {
      icon: MarketIconComponent,
      name: 'Market',
      url: '/market',
      shortcutKey: 'shift.m',
    },
    grocer: {
      icon: GrocerIconComponent,
      name: 'Grocer',
      url: '/grocer',
      shortcutKey: 'shift.g',
    },
    petShelter: {
      icon: PetShelterIconComponent,
      name: 'Pet Shelter',
      url: '/petShelter',
      shortcutKey: 'shift.p',
    },
    bookstore: {
      icon: BookstoreIconComponent,
      name: 'Bookstore',
      url: '/bookstore',
      shortcutKey: 'shift.o',
    },
    trader: {
      icon: TraderIconComponent,
      name: 'Trader',
      url: '/trader',
      shortcutKey: 'shift.r',
    },
    hattier: {
      icon: HattierIconComponent,
      name: 'Hattier',
      url: '/hattier',
      shortcutKey: 'shift.t',
    },
    fieldGuide: {
      icon: FieldGuideIconComponent,
      name: 'Field Guide',
      url: '/fieldGuide',
      shortcutKey: 'shift.i',
    },
    mailbox: {
      icon: MailboxIconComponent,
      name: 'Mailbox',
      url: '/mailbox',
      shortcutKey: 'code:shift.Period',
      shortcutDisplay: 'shift+.',
    },
    painter: {
      icon: PainterIconComponent,
      name: 'Painter',
      url: '/painter',
      shortcutKey: 'shift.n',
    },
    florist: {
      icon: FloristIconComponent,
      name: 'Florist',
      url: '/florist',
      shortcutKey: 'shift.l',
    },
    journal: {
      icon: PetLogsIconComponent,
      name: 'Journal',
      url: '/journal/pet',
      shortcutKey: 'shift.j',
    },
    expeditions: {
      icon: ExpeditionsIconComponent,
      name: 'Expeditions',
      url: '/expeditions',
      shortcutKey: 'shift.x',
    },
    achievements: {
      icon: AchievementsIconComponent,
      name: 'Achievements',
      url: '/achievements',
      shortcutKey: 'shift.c',
    },
    zoologist: {
      icon: ZoologistIconComponent,
      name: 'Zoologist',
      url: '/zoologist',
      shortcutKey: 'shift.s',
    }
  };
}

interface MenuItemInfo
{
  icon: Type<unknown>;
  name: string;
  url: string;
  shortcutKey: string;
  shortcutDisplay?: string;
}
