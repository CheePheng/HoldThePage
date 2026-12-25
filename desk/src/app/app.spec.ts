import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App, isLostDownload } from './app';
import { said, setUp, show } from './testing';

@Component({ template: '<a href="#">A link of this screen</a>' })
class Screen {}

async function open(address = '/') {
  const { engine } = await setUp([], [{ path: '', component: Screen }, { path: 'how', component: Screen }, { path: 'website/:slug', component: Screen }]);
  const { element, fixture } = await show(App);
  const go = async (to: string) => {
    await TestBed.inject(Router).navigateByUrl(to);
    await fixture.whenStable();
  };
  const fail = async (problem: string) => {
    engine.problem.set(problem);
    engine.state.set('failed');
    await fixture.whenStable();
  };
  await go(address);
  return { element, go, fail, alert: () => [...(element.querySelector('main [role=alert]')?.children ?? [])].map(said) };
}

describe('isLostDownload', () => {
  it.each([
    // Chrome and Edge, Firefox, Safari
    'Failed to fetch',
    'network error',
    'Failed to fetch dynamically imported module: https://desk.test/engine/assets/php_8_5.js',
    "Failed to execute 'compile' on 'WebAssembly': HTTP status code is not ok",
    'NetworkError when attempting to fetch resource.',
    'error loading dynamically imported module: https://desk.test/engine/assets/php_8_5.js',
    'Load failed',
    'The network connection was lost.',
    'Importing a module script failed.',
    "Unexpected response MIME type. Expected 'application/wasm'",
    'Incomplete compressed input.',
    // our own engine
    'The engine could not be loaded.',
    "The app didn't load (404).",
    'window is not defined',
  ])('knows a download that didn’t arrive: %s', (problem) => {
    expect(isLostDownload(problem)).toBe(true);
  });

  it.each([
    'WebAssembly is not defined',
    'DecompressionStream is not defined',
    'WebAssembly.instantiate(): Out of memory: Cannot allocate Wasm memory for new instance',
    "The app didn't start: PHP Fatal error: Allowed memory size of 134217728 bytes exhausted",
  ])('leaves everything else to the browser: %s', (problem) => {
    expect(isLostDownload(problem)).toBe(false);
  });
});

describe('App', () => {
  it('says on every screen that PHP didn’t start, and why', async () => {
    const { go, fail, alert } = await open('/how');
    expect(alert()).toEqual([]);
    await fail('WebAssembly is not defined');
    expect(alert()).toEqual(['PHP didn’t start in this browser', expect.stringContaining('this one can’t do that'), 'WebAssembly is not defined', 'Try again']);
    await go('/website/muar');
    expect(alert()[0]).toBe('PHP didn’t start in this browser');
  });

  it('doesn’t blame the browser for a bad connection', async () => {
    const { fail, alert } = await open();
    await fail('Failed to fetch');
    expect(alert()).toEqual(['The demo didn’t load completely', 'Check your connection and try again.', 'Failed to fetch', 'Try again']);
  });

  it('puts the keyboard at the start of a new screen, but not of the first one', async () => {
    const { element, go } = await open();
    expect(document.activeElement).toBe(document.body);
    await go('/how');
    expect(document.activeElement).toBe(element.querySelector('main'));
  });

  it('leaves it on a link that is still there', async () => {
    const { element, go } = await open('/website/muar');
    const link = element.querySelector<HTMLElement>('main a')!;
    link.focus();
    await go('/website/skudai');
    expect(document.activeElement).toBe(link);
  });
});
