import { motion, useReducedMotion } from 'motion/react'
import { Check } from 'lucide-react'
import type { CSSProperties, ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { CanvasGridBackdrop } from '../../components/motion/motion.tsx'
import { studioEase } from '../../components/motion/motionTokens.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { ThemeToggle } from '../../app/theme/ThemeToggle.tsx'
import { useTheme } from '../../app/theme/useTheme.ts'

interface AuthLayoutProps {
  title: string
  description?: string
  children: ReactNode
  footer?: ReactNode
}

/**
 * Split Editorial Studio layout for sign-in, sign-up and account recovery pages.
 * Left: architectural drafting-grid showcase in deep obsidian with Instrument Serif headline.
 * Right: calm, crisp form surface on Warm Studio Paper / Obsidian Slate.
 */
export function AuthLayout({ title, description, children, footer }: AuthLayoutProps) {
  const { t } = useTranslation()
  const { resolved } = useTheme()
  const reduced = useReducedMotion()
  useDocumentTitle(title)

  const showcaseItems = [
    t('auth.showcase.items.organic'),
    t('auth.showcase.items.paid'),
    t('auth.showcase.items.crm'),
    t('auth.showcase.items.ai'),
  ]

  return (
    <div className="grid min-h-dvh bg-canvas text-fg lg:grid-cols-[1.08fr_1fr]">
      {/* Left Editorial Showcase (desktop) */}
      <aside
        aria-label={t('auth.showcase.eyebrow')}
        style={{ '--grid-dot': 'rgb(248 250 252 / 0.08)' } as CSSProperties}
        className="relative hidden flex-col justify-between bg-[#0b0f17] p-10 text-[#f8fafc] lg:flex lg:border-e lg:border-white/10 xl:p-14"
      >
        <CanvasGridBackdrop className="absolute inset-0">
          <div className="h-full w-full" />
        </CanvasGridBackdrop>

        <div className="relative z-10 flex items-center justify-between">
          <Link to="/" className="inline-flex items-center">
            <img
              src="/brand/logo-horizontal-dark.svg"
              alt={t('app.name')}
              className="h-7.5 w-auto select-none"
              width={165}
              height={30}
            />
          </Link>
          <span className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-3 py-1 font-mono text-[10px] tracking-[0.08em] text-[#cbd5e1] uppercase">
            <span aria-hidden className="size-1.5 rounded-full bg-[#f59e0b]" />
            {t('auth.showcase.eyebrow')}
          </span>
        </div>

        <motion.div
          initial={reduced ? false : { opacity: 0, y: 14 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.45, ease: studioEase }}
          className="relative z-10 my-auto max-w-lg py-12"
        >
          <h2 className="font-semibold tracking-[-0.025em] text-[clamp(2.5rem,4vw,3.5rem)] leading-[1.05] text-[#f8fafc]">
            {t('auth.showcase.headline')}
          </h2>
          <p className="mt-5 text-[15px] leading-relaxed text-[#94a3b8]">
            {t('auth.showcase.subhead')}
          </p>

          <ul className="mt-8 flex flex-col gap-3 border-t border-white/10 pt-7">
            {showcaseItems.map((item) => (
              <li key={item} className="flex items-center gap-3 text-sm text-[#e2e8f0]">
                <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-[#f59e0b]/15 text-[#f59e0b]">
                  <Check aria-hidden className="size-3" strokeWidth={2.5} />
                </span>
                {item}
              </li>
            ))}
          </ul>
        </motion.div>

        <div className="relative z-10 flex items-center justify-between border-t border-white/10 pt-5 font-mono text-[11px] text-[#94a3b8]">
          <span>{t('auth.showcase.footer')}</span>
        </div>
      </aside>

      {/* Right Form Column */}
      <div className="flex min-h-dvh flex-col">
        <header className="flex items-center justify-between px-5 py-4 lg:justify-end lg:px-8">
          <Link to="/" className="inline-flex items-center lg:hidden">
            <img
              src={`/brand/logo-horizontal-${resolved === 'dark' ? 'dark' : 'light'}.svg`}
              alt={t('app.name')}
              className="h-7 w-auto select-none"
              width={154}
              height={28}
            />
          </Link>
          <ThemeToggle />
        </header>

        <main
          id="main"
          className="flex flex-1 items-start justify-center px-5 py-8 sm:items-center sm:px-8"
        >
          <motion.div
            initial={reduced ? false : { opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.3, ease: studioEase }}
            className="w-full max-w-[420px]"
          >
            <div className="mb-7">
              <h1 className="font-semibold tracking-[-0.025em] text-[34px] leading-tight text-fg">
                {title}
              </h1>
              {description && <p className="mt-1.5 text-sm text-fg-muted">{description}</p>}
            </div>

            <div className="rounded-dialog border border-border bg-surface p-6 shadow-lift sm:p-7">
              {children}
            </div>

            {footer && <div className="mt-6 text-center text-sm text-fg-muted">{footer}</div>}
          </motion.div>
        </main>
      </div>
    </div>
  )
}
