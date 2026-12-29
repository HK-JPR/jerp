import { EN_MESSAGES } from './en';
import { TranslatePipe } from './translate.pipe';

describe('TranslatePipe', () => {
  it('returns the English string for a translation key', () => {
    const pipe = new TranslatePipe();
    expect(pipe.transform('home.title')).toBe(EN_MESSAGES['home.title']);
    expect(pipe.transform('home.statusReady')).toBe(EN_MESSAGES['home.statusReady']);
  });
});
