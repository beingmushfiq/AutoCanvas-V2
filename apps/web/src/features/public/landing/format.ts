/** Money in the visitor's language: ৳১,৯০০ in Bangla, ৳1,900 in English. Minor units in, whole units out. */
export function formatMoney(minor: number, currency: 'BDT' | 'USD', language: string) {
  return new Intl.NumberFormat(language === 'bn' ? 'bn-BD' : 'en-US', {
    style: 'currency',
    currency,
    currencyDisplay: 'narrowSymbol',
    maximumFractionDigits: 0,
  }).format(minor / 100)
}

export function formatNumber(value: number, language: string) {
  return new Intl.NumberFormat(language === 'bn' ? 'bn-BD' : 'en-US').format(value)
}
