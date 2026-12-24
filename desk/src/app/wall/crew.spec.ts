import { provideHttpClient } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { Engine } from '../core/engine';
import { Crew } from './crew';

function open() {
  TestBed.configureTestingModule({ providers: [provideHttpClient()] });
  const fixture = TestBed.createComponent(Crew);
  const element = fixture.nativeElement as HTMLElement;
  const boxes = () => {
    fixture.detectChanges();
    return [...element.querySelectorAll('li p')].map((box) => box.textContent!.trim());
  };
  return { engine: TestBed.inject(Engine), boxes, line: () => element.querySelector('p')!.textContent!.trim() };
}

describe('Crew', () => {
  it('shows all workers before PHP is up, and says what they are', () => {
    const { boxes, line } = open();
    expect(boxes()).toEqual(['Worker 1Starting', 'Worker 2Starting', 'Worker 3Starting', 'Worker 4Starting']);
    expect(line()).toBe('Four copies of the program share the work. Stop one in the middle of a page, and another takes over.');
  });

  it('counts right on a phone', () => {
    const { engine, boxes, line } = open();
    engine.workers.update((all) => all.slice(0, 2));
    expect(boxes()).toHaveLength(2);
    expect(line()).toMatch(/^Two copies of the program/);
  });

  it('doesn’t promise workers when PHP can’t start', () => {
    const { engine, boxes } = open();
    engine.state.set('failed');
    expect(boxes()[0]).toBe('Worker 1Not running');
  });
});
