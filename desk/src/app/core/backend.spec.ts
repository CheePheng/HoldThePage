import { HttpBackend, HttpClient, type HttpErrorResponse, provideHttpClient, withInterceptors } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { firstValueFrom } from 'rxjs';
import type { Answer, Calls } from '../../../../engine/src/messages';
import { EngineBackend, signRequests } from './backend';
import { Engine } from './engine';
import { Session } from './session';

/** The engine with one answer for everything. */
function setUp(answer: Partial<Answer>) {
  const asked: Parameters<Calls['request']>[0][] = [];
  const lines: unknown[] = [];
  const engine = {
    call: (_: string, options: Parameters<Calls['request']>[0]) => {
      asked.push(options);
      return Promise.resolve({ status: 200, headers: { 'content-type': 'application/json' }, body: '{}', ms: 7, ...answer });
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

  it('turns a refusal into an error with what the server said', async () => {
    const { http } = setUp({ status: 409, body: '{"message":"This page changed since you opened it."}' });
    const error = await firstValueFrom(http.post('/api/pages/9/approval', {})).then(() => null, (reason: HttpErrorResponse) => reason);
    expect(error).toMatchObject({ status: 409, error: { message: 'This page changed since you opened it.' } });
  });
});
