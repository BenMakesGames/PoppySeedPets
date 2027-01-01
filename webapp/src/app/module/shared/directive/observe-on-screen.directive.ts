/*
 * This file is part of the Poppy Seed Pets Webapp.
 *
 * The Poppy Seed Pets Webapp is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets Webapp is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets Webapp. If not, see <https://www.gnu.org/licenses/>.
 */
import { AfterViewInit, Directive, ElementRef, EventEmitter, OnDestroy, Output } from '@angular/core';

@Directive({
  standalone: true,
  selector: '[appObserveOnScreen]'
})
export class ObserveOnScreenDirective implements OnDestroy, AfterViewInit {

  /** True once the element has left through the top of the screen; false while it's on, or still below, the screen. */
  @Output() isScrolledPast = new EventEmitter<boolean>();

  private observer: IntersectionObserver|undefined;

  constructor(private element: ElementRef) {
  }

  ngAfterViewInit() {
    // the huge bottom margin makes everything below the screen count as intersecting, so the only
    // way to stop intersecting is to leave through the top (even when jumping straight past)
    this.observer = new IntersectionObserver(entries => {
      this.isScrolledPast.emit(!entries[entries.length - 1].isIntersecting);
    }, {
      rootMargin: '0px 0px 1000000px 0px'
    });

    this.observer.observe(this.element.nativeElement);
  }

  ngOnDestroy() {
    this.observer?.disconnect();
  }
}
