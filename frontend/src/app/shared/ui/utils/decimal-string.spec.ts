import { normalizeDecimalString } from './decimal-string';

describe('normalizeDecimalString', () => {
  it('pads whole numbers and short decimals with string zeros', () => {
    expect(normalizeDecimalString('1250', 2)).toBe('1250.00');
    expect(normalizeDecimalString('12.5', 3)).toBe('12.500');
    expect(normalizeDecimalString('0', 3)).toBe('0.000');
    expect(normalizeDecimalString('.5', 2)).toBe('0.50');
  });

  it('rounds half up without floating point drift', () => {
    expect(normalizeDecimalString('12.345', 2)).toBe('12.35');
    expect(normalizeDecimalString('12.344', 2)).toBe('12.34');
    expect(normalizeDecimalString('99.999', 2)).toBe('100.00');
    expect(normalizeDecimalString('10.9915', 3)).toBe('10.992');
  });

  it('strips commas and preserves invalid raw text for validators', () => {
    expect(normalizeDecimalString('1,20,000.5', 2)).toBe('120000.50');
    expect(normalizeDecimalString('', 2)).toBe('');
    expect(normalizeDecimalString('abc', 2)).toBe('abc');
  });
});
