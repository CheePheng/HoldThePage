import { plantable } from '../../../../engine/src/plants';
import { find, forTheBrowser, missing, type Recording } from '../../../../engine/src/recordings';

/** The engine runs in a Web Worker and is built on its own. What is only logic is tested here, with the dashboard. */
const draft = (body = 'The 12 kg washer is RM 6.50 a load.', more: Partial<Recording> = {}): Recording => ({ model: 'Gemma', ms: 9000, answer: { title: 'Muar', sections: [{ heading: 'Prices', body }] }, ...more });
const corrected = draft(undefined, { corrects: 'RM 6.50 became RM 8.50' });
const picture: Recording = { model: 'Flux', ms: 2000 };

describe('plantable', () => {
  it('names a first draft and a second version whose correction was recorded', () => {
    expect(plantable({
      'muar/v4/1': draft(), 'muar/v4/2': corrected,
      'kluang/v4/1': draft(), 'kluang/v4/2/new': draft(), 'kluang/v4/3': corrected,
      'labis/v4/1': draft(), 'labis/v4/2': draft(), 'labis/v4/3': corrected,
    })).toEqual(['muar/v4/1', 'kluang/v4/2/new', 'labis/v4/2']);
  });

  it('leaves out a draft whose next one corrects something else, or wasn’t recorded', () => {
    expect(plantable({ 'muar/v4/1': draft(), 'muar/v4/2': draft(), 'kluang/v4/1': draft(), 'labis/v3/1': draft(), 'labis/v4/2': corrected })).toEqual([]);
  });

  it('leaves out a draft without a price, an answer that is no page, and pictures', () => {
    expect(plantable({
      'muar/v4/1': draft('Bring your blankets.'), 'muar/v4/2': corrected,
      'kluang/v4/1': { ...draft(), answer: 'Sorry, I can’t' }, 'kluang/v4/2': corrected,
      'labis/cat/1': picture, 'labis/cat/1/look': { ...picture, answer: { cats: 1 } }, 'labis/cat/2': picture,
    })).toEqual([]);
  });
});

describe('find', () => {
  const recordings = {
    'muar/v4/1': draft('first'), 'muar/v4/2': draft('second'), 'kluang/v4/1': draft('first'), 'kluang/v4/2/new': draft('new'),
    'muar/cat/1': picture, 'muar/cat/1/look': { ...picture, answer: { cats: 2 } },
  };
  const found = (key: string) => {
    const kept = find(recordings, key);
    return kept && [(kept.answer as { sections: { body: string }[] }).sections[0]?.body, kept.model];
  };

  it('plays what was recorded for exactly this request, as it is', () => {
    for (const key of Object.keys(recordings)) expect(find(recordings, key)).toBe(recordings[key as keyof typeof recordings]);
  });

  it('plays an earlier draft again when no further one was recorded, and says so', () => {
    expect(found('muar/v4/3')).toEqual(['second', 'Gemma (played again)']);
    expect(found('muar/v4/2/new')).toEqual(['first', 'Gemma (played again)']);
    expect(found('kluang/v4/3/new')).toEqual(['new', 'Gemma (played again)']);
    expect(found('kluang/v4/2')).toEqual(['first', 'Gemma (played again)']);
    expect(recordings['muar/v4/2'].model).toBe('Gemma');
  });

  it('has nothing for a shop that was never recorded, and doesn’t show a refused picture again', () => {
    for (const key of ['labis/v4/1', 'labis/v4/2/new', 'labis/cat/1', 'muar/cat/2', 'muar/cat/2/look']) expect(find(recordings, key)).toBeUndefined();
  });
});

describe('forTheBrowser', () => {
  it('leaves out the hidden mistakes, and what only the recorder needs', () => {
    const kept = { hash: '354aa1b972d71e0e', at: '2026-12-25T07:36Z' };
    const hidden = { ...draft(), ...kept, answer: { mistakes: [] } };
    expect(forTheBrowser({
      'muar/v4/1': { ...draft(), ...kept }, 'muar/v4/1/wrong': hidden, 'muar/v4/1/wrong/2': hidden, 'muar/v4/2': { ...corrected, ...kept }, 'muar/cat/1': { ...picture, ...kept },
    })).toEqual({ 'muar/v4/1': draft(), 'muar/v4/2': corrected, 'muar/cat/1': picture });
  });
});

describe('missing', () => {
  it('says what wasn’t recorded, in the form of the AI service', () => {
    expect(missing('labis/v4/1')).toEqual({ error: { message: 'no draft was recorded for this shop' } });
    expect(missing('labis/cat/1')).toEqual({ error: { message: 'no picture was recorded for this shop' } });
    expect(missing('labis/cat/1/look')).toEqual({ error: { message: 'no picture was recorded for this shop' } });
  });
});
