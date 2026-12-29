import { Pipe, PipeTransform } from '@angular/core';

import { translate, TranslationKey } from './en';

@Pipe({
  name: 't',
  standalone: true,
  pure: true,
})
export class TranslatePipe implements PipeTransform {
  transform(key: TranslationKey, params?: Record<string, string>): string {
    return translate(key, params);
  }
}
