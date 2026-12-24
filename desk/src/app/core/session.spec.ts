import { HttpBackend, type HttpRequest, HttpResponse, provideHttpClient } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { from, map } from 'rxjs';
import { CutOff } from './engine';
import { Session } from './session';
import type { Person } from './types';

/** A server that answers each login when the test says so. */
function setUp() {
  const logins: Record<string, { answer: () => void; cutOff: () => void }> = {};
  const backend = {
    handle: ({ body }: HttpRequest<{ email: string }>) => {
      const role = body!.email.split('@')[0]!;
      const person = new Promise<Person>((resolve, reject) => {
        logins[role] = { answer: () => resolve({ token: role, name: role, role: role as Person['role'] }), cutOff: () => reject(new CutOff()) };
      });
      return from(person).pipe(map((body) => new HttpResponse({ body })));
    },
  };
  TestBed.configureTestingModule({ providers: [provideHttpClient(), { provide: HttpBackend, useValue: backend }] });
  return { session: TestBed.inject(Session), logins };
}

describe('Session', () => {
  it('ends with the person who was chosen last, whoever is signed in first', async () => {
    const { session, logins } = setUp();
    const tan = session.signIn('editor');
    logins['editor']!.answer();
    await tan;
    const mira = session.signIn('writer');
    const tanAgain = session.signIn('editor');
    logins['writer']!.answer();
    await Promise.all([mira, tanAgain]);
    expect(session.person()?.role).toBe('editor');
    await session.signIn('writer');
    expect(session.person()?.role).toBe('writer');
  });

  it('says nothing when a restart cuts it off', async () => {
    const { session, logins } = setUp();
    const mira = session.signIn('writer');
    logins['writer']!.cutOff();
    await mira;
    expect(session.person()).toBeNull();
  });
});
