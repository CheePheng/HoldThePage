import { HttpClient } from '@angular/common/http';
import { Injectable, Injector, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { ignoreCutOff } from './engine';
import type { Person } from './types';

/** The two people of the demo. Their password is no secret. */
const LOGINS = {
  writer: { email: 'writer@wetcat.test', password: 'wet-cat' },
  editor: { email: 'editor@wetcat.test', password: 'wet-cat' },
};

@Injectable({ providedIn: 'root' })
export class Session {
  /** HttpClient asks this service for the token, so it can't be created together with it. */
  private readonly injector = inject(Injector);
  private readonly known = new Map<Person['role'], Person>();
  readonly person = signal<Person | null>(null);
  /** Goes up with every choice: a login that answers late doesn't undo a newer one. */
  private choice = 0;

  forget(): void {
    this.known.clear();
    this.person.set(null);
  }

  async signIn(role: Person['role']): Promise<void> {
    const choice = ++this.choice;
    const person = await this.meet(role).catch(ignoreCutOff);
    if (person !== undefined && choice === this.choice) this.person.set(person);
  }

  /** The same person with a new token. */
  async renew(): Promise<void> {
    const role = this.person()?.role;
    this.known.clear();
    if (role !== undefined) await this.signIn(role);
  }

  /** Signs somebody in on the server, without making them the person at the screen. */
  async meet(role: Person['role']): Promise<Person> {
    let person = this.known.get(role);
    if (person === undefined) {
      person = await firstValueFrom(this.injector.get(HttpClient).post<Person>('/api/login', LOGINS[role]));
      this.known.set(role, person);
    }
    return person;
  }
}
