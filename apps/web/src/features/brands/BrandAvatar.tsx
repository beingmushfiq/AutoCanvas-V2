import type { Brand } from './brandsApi.ts'
import { cn } from '../../lib/cn.ts'

/** Brand logo thumbnail, or its initial when no logo is set. Decorative next to the name. */
export function BrandAvatar({ brand, size = 'md' }: { brand: Brand; size?: 'sm' | 'md' | 'lg' }) {
  const dims = { sm: 'size-8 text-sm', md: 'size-11 text-base', lg: 'size-16 text-xl' }[size]
  const src = brand.logo?.urls.thumbnail
  return src ? (
    <img
      src={src}
      alt=""
      className={cn('shrink-0 rounded-card border border-border bg-surface object-cover', dims)}
    />
  ) : (
    <span
      aria-hidden
      className={cn(
        'flex shrink-0 items-center justify-center rounded-card bg-accent/12 font-semibold text-accent',
        dims,
      )}
    >
      {brand.name.slice(0, 1).toUpperCase()}
    </span>
  )
}
