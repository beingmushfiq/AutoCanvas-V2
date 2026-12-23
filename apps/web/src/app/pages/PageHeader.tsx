import type { ReactNode } from 'react'

/**
 * The one page header (DESIGN_CONTRACT §4): title, optional one-line description, actions on the
 * right. No eyebrow; tabs, when a page has them, sit directly below as the page's own navigation.
 */
export function PageHeader({
  title,
  description,
  actions,
}: {
  title: string
  description?: string
  actions?: ReactNode
}) {
  return (
    <div className="mb-6 flex flex-wrap items-start justify-between gap-x-6 gap-y-3 empty:hidden">
      {title !== '' && (
        <div className="flex min-w-0 flex-col gap-1">
          <h1 className="text-xl leading-7 font-semibold tracking-[-0.01em] text-fg">{title}</h1>
          {description && (
            <p className="max-w-2xl text-[13px] leading-5 text-fg-muted">{description}</p>
          )}
        </div>
      )}
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}
