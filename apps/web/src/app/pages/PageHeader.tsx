import type { ReactNode } from 'react'

export function PageHeader({
  title,
  description,
  eyebrow,
  actions,
}: {
  title: string
  description?: string
  eyebrow?: string
  actions?: ReactNode
}) {
  return (
    <div className="mb-7 flex flex-wrap items-end justify-between gap-4 border-b border-border/70 pb-5 empty:hidden">
      {title !== '' && (
        <div className="flex flex-col gap-1.5">
          {eyebrow && (
            <span className="inline-flex items-center gap-1.5 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
              <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
              {eyebrow}
            </span>
          )}
          <h1 className="text-[26px] leading-tight font-semibold tracking-[-0.025em] text-fg">
            {title}
          </h1>
          {description && (
            <p className="max-w-2xl text-sm leading-relaxed text-fg-muted">{description}</p>
          )}
        </div>
      )}
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}
