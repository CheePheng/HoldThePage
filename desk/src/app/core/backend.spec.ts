import { HttpBackend, HttpClient, type HttpErrorResponse, provideHttpClient, withInterceptors } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { firstValueFrom } from 'rxjs';
import type { Answer, Calls } from '../../../../engine/src/messages';
import { EngineBackend, signRequests } from './backend';
import { Engine } from './engine';
import { Session } from './session';

type Asked = Parameters<Calls['request']>[0];

/** The engine with one answer for everything, or one that depends on what is asked. */
function setUp(answer: Partial<Answer> | ((asked: Asked) => Partial<Answer>)) {
  const asked: Asked[] = [];
  const lines: unknown[] = [];
  const engine = {
    call: (_: string, options: Asked) => {
      asked.push(options);
      return Promise.resolve({ status: 200, headers: { 'content-type': 'application/json' }, body: '{}', ms: 7, ...(typeof answer === 'function' ? answer(options) : answer) });
    },
    log: (line: unknown) => lines.push(line),
  };
  TestBed.configureTestingModule({
    providers: [{ provide: Engine, useValue: engine }, provideHttpClient(withInterceptors([signRequests])), { provide: HttpBackend, useClass: EngineBackend }],
  });
  TestBed.inject(Session).person.set({ token: 'abc', name: 'Tan', role: 'editor' });
  return { http: TestBed.inject(HttpClient), asked, lines };
}

describe('EngineBackend', () => {
  it('sends Angular’s requests to the PHP in this tab, signed', async () => {
    const { http, asked, lines } = setUp({ body: '{"started":48}', headers: { 'content-type': 'application/json', 'x-queries': '5' } });
    expect(await firstValueFrom(http.post('/api/desk/start', { prompt: 1 }, { params: { again: 1 } }))).toEqual({ started: 48 });
    expect(asked[0]).toMatchObject({ method: 'POST', url: '/api/desk/start?again=1', body: '{"prompt":1}', headers: { authorization: 'Bearer abc', 'content-type': 'application/json' } });
    expect(lines).toEqual([{ method: 'POST', url: '/api/desk/start?again=1', status: 200, ms: 7, queries: 5 }]);
  });

  it('leaves a request alone that says itself who is asking', async () => {
    const { http, asked } = setUp({});
    await firstValueFrom(http.get('/api/desk', { headers: { authorization: '' } }));
    expect(asked[0]?.headers['authorization']).toBe('');
  });

  describe('when the login has run out, for example in a tab that stayed open overnight', () => {
    const refused = { status: 401, body: '{"message":"Unauthenticated."}' };
    const login = { status: 201, body: '{"token":"def","name":"Tan","role":"editor"}' };

    it('signs in again and sends the request once more', async () => {
      const { http, asked } = setUp(({ url, headers }) => (url === '/api/login' ? login : headers['authorization'] === 'Bearer def' ? { body: '{"id":9}' } : refused));
      expect(await firstValueFrom(http.get('/api/pages/9'))).toEqual({ id: 9 });
      expect(asked.map(({ url }) => url)).toEqual(['/api/pages/9', '/api/login', '/api/pages/9']);
      await firstValueFrom(http.get('/api/pages/10'));
      expect(asked.at(-1)?.headers['authorization']).toBe('Bearer def');
      expect(asked).toHaveLength(4);
    });

    it('gives up when that doesn’t help', async () => {
      const { http, asked } = setUp(({ url }) => (url === '/api/login' ? login : refused));
      await expect(firstValueFrom(http.get('/api/pages/9'))).rejects.toMatchObject({ status: 401 });
      expect(asked).toHaveLength(3);
    });

    it('doesn’t sign in for a request that says itself who is asking', async () => {
      const { http, asked } = setUp(refused);
      await expect(firstValueFrom(http.get('/api/desk', { headers: { authorization: '' } }))).rejects.toMatchObject({ status: 401 });
      expect(asked).toHaveLength(1);
    });
  });

  it('turns a refusal into an error with what the server said', async () => {
    const { http } = setUp({ status: 409, body: '{"message":"This page changed since you opened it."}' });
    const error = await firstValueFrom(http.post('/api/pages/9/approval', {})).then(() => null, (reason: HttpErrorResponse) => reason);
    expect(error).toMatchObject({ status: 409, error: { message: 'This page changed since you opened it.' } });
  });
});
