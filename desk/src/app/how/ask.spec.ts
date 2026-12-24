import { CutOff } from '../core/engine';
import { row, setUp, show } from '../testing';
import { Ask } from './ask';

describe('Ask', () => {
  it('is quiet when “Start over” cuts its question off, and takes the next one', async () => {
    const { engine } = await setUp([row(1, 'live')]);
    const { element, fixture } = await show(Ask);
    const button = () => [...element.querySelectorAll('button')].find((one) => one.textContent.includes('All 48 pages'))!;
    const answer = engine.call.bind(engine);
    engine.call = (name, options) => ((options as { url: string }).url === '/api/login' ? answer(name, options) : Promise.reject(new CutOff()));
    button().click();
    await fixture.whenStable();
    expect(element.querySelector('.numbers')).toBeNull();
    engine.call = answer;
    button().click();
    await fixture.whenStable();
    expect(element.querySelector('.numbers')?.textContent).toContain('200');
  });
});
