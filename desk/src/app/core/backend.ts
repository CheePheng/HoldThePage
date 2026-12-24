import { HttpBackend, HttpErrorResponse, HttpHeaders, type HttpEvent, type HttpRequest, HttpResponse, type HttpInterceptorFn } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { from, map, type Observable } from 'rxjs';
import { Engine } from './engine';
import { Session } from './session';

/**
 * Angular's HttpClient, but the server is in this tab: each request goes to the PHP in the Web Worker. The rest of the
 * dashboard doesn't know, so it works the same against a real server (see app.config.ts).
 */
@Injectable()
export class EngineBackend implements HttpBackend {
  private readonly engine = inject(Engine);

  handle(request: HttpRequest<unknown>): Observable<HttpEvent<unknown>> {
    const body = request.serializeBody();
    const headers: Record<string, string> = {};
    for (const name of request.headers.keys()) headers[name.toLowerCase()] = request.headers.get(name) ?? '';
    if (typeof body === 'string') headers['content-type'] ??= 'application/json';

    return from(this.engine.call('request', { method: request.method, url: request.urlWithParams, headers, ...(typeof body === 'string' ? { body } : {}) })).pipe(
      map((answer) => {
        const about = { status: answer.status, url: request.urlWithParams, headers: new HttpHeaders(answer.headers) };
        this.engine.log({
          method: request.method, url: request.urlWithParams, status: answer.status, ms: answer.ms,
          queries: answer.headers['x-queries'] === undefined ? null : Number(answer.headers['x-queries']),
        });
        const content = this.read(request, answer.body, answer.headers['content-type'] ?? '');
        if (answer.status >= 400) throw new HttpErrorResponse({ ...about, error: content });
        return new HttpResponse({ ...about, body: content });
      }),
    );
  }

  private read(request: HttpRequest<unknown>, body: string | Uint8Array<ArrayBuffer>, type: string): unknown {
    if (request.responseType === 'blob') return new Blob([body], { type });
    if (typeof body !== 'string' || request.responseType === 'text') return body;
    return body === '' ? null : JSON.parse(body);
  }
}

export const signRequests: HttpInterceptorFn = (request, next) => {
  const token = inject(Session).person()?.token;
  // A request that says itself who is asking keeps its own token.
  return next(token === undefined || request.headers.has('authorization') ? request : request.clone({ setHeaders: { authorization: `Bearer ${token}` } }));
};
