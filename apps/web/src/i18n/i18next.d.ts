import 'i18next'
import type { defaultNS, resources } from './index.ts'

// Type-checks translation keys: t('nav.modules.home.label') compiles, typos do not.
declare module 'i18next' {
  interface CustomTypeOptions {
    defaultNS: typeof defaultNS
    resources: (typeof resources)['en']
    returnNull: false
  }
}
