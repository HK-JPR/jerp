/**
 * Normalizes a decimal string to fixed scale using pure digit-string operations
 * (no JS floating-point conversion). Invalid inputs are returned trimmed as-is
 * so form validators can flag them.
 */
export function normalizeDecimalString(raw: string, decimals: number): string {
  const cleaned = raw.replace(/,/g, '').trim();
  if (cleaned === '') {
    return '';
  }

  if (!/^\d+(?:\.\d*)?$|^\.\d+$/.test(cleaned)) {
    return cleaned;
  }

  const [rawInt = '0', rawFrac = ''] = cleaned.split('.');
  const intDigits = (rawInt === '' ? '0' : rawInt).replace(/^0+(?=\d)/, '');

  if (decimals <= 0) {
    if (rawFrac.length > 0 && rawFrac[0] >= '5') {
      return incrementIntegerDigits(intDigits);
    }
    return intDigits;
  }

  if (rawFrac.length <= decimals) {
    return `${intDigits}.${rawFrac.padEnd(decimals, '0')}`;
  }

  const keptFrac = rawFrac.slice(0, decimals);
  const nextDigit = rawFrac[decimals] ?? '0';

  if (nextDigit < '5') {
    return `${intDigits}.${keptFrac}`;
  }

  const combined = `${intDigits}${keptFrac}`;
  const incremented = incrementIntegerDigits(combined).padStart(decimals + 1, '0');
  const splitAt = incremented.length - decimals;

  return `${incremented.slice(0, splitAt)}.${incremented.slice(splitAt)}`;
}

function incrementIntegerDigits(digits: string): string {
  const chars = digits.split('');
  let carry = 1;

  for (let i = chars.length - 1; i >= 0 && carry > 0; i -= 1) {
    const sum = Number(chars[i]) + carry;
    if (sum >= 10) {
      chars[i] = '0';
      carry = 1;
    } else {
      chars[i] = String(sum);
      carry = 0;
    }
  }

  if (carry > 0) {
    chars.unshift('1');
  }

  return chars.join('');
}
