import { change } from './change';

describe('change', () => {
  const parts = (before: string, after: string) => Object.values(change(before, after));

  it('keeps what both sentences begin and end with, and shows only the words in between', () => {
    expect(parts('We accept coins, cards, and e-wallet payments.', 'We accept coins, cards, and cash payments.')).toEqual(['We accept coins, cards, and', 'e-wallet', 'cash', ' payments.']);
  });

  it('shows words that were slipped in, with nothing gone', () => {
    expect(parts('We also provide shoe wash for RM 12.50 a pair.', 'We also provide shoe wash and detergent sales for RM 12.50 a pair.')).toEqual(['We also provide shoe wash', '', 'and detergent sales', ' for RM 12.50 a pair.']);
  });

  it('counts a word only once when it stands on both sides of the change', () => {
    expect(parts('There is Wi-Fi.', 'There is free free Wi-Fi.')).toEqual(['There is', '', 'free free', ' Wi-Fi.']);
    expect(parts('Open daily daily.', 'Open daily.')).toEqual(['Open daily', 'daily', '', '.']);
    expect(parts('dry dry', 'dry')).toEqual(['dry', 'dry', '', '']);
  });

  it('takes a full stop or a comma for a word of its own, but not the point in a price', () => {
    expect(parts('Yes, there is free Wi-Fi.', 'Yes, there is free Wi-Fi and coffee.')).toEqual(['Yes, there is free Wi-Fi', '', 'and coffee', '.']);
    expect(parts('It is RM 12.50.', 'It is RM 12.')).toEqual(['It is RM', '12.50', '12', '.']);
  });
});
