import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { useTheme } from '../../app/theme/useTheme.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'

interface AuthLayoutProps {
  title: string
  description?: string
  children: ReactNode
  footer?: ReactNode
}

/**
 * Sign-in, sign-up and account recovery (DESIGN_CONTRACT §9): one calm centred column with the
 * logo, the form and the way back. No showcase panel, no decorative motion.
 */
export function AuthLayout({ title, description, children, footer }: AuthLayoutProps) {
  const { t } = useTranslation()
  const { resolved } = useTheme()
  useDocumentTitle(title)

  return (
    <div className="flex min-h-dvh flex-col bg-canvas text-fg">
      <header className="px-5 py-5 sm:px-8">
        <Link to="/" className="inline-flex items-center" aria-label={t('app.name')}>
          <img
            src={`/brand/logo-horizontal-${resolved === 'dark' ? 'dark' : 'light'}.svg`}
            alt=""
            className="h-7 w-auto select-none"
            width={154}
            height={28}
          />
        </Link>
      </header>

      <main id="main" className="flex flex-1 items-start justify-center px-5 pt-6 pb-16 sm:pt-14">
        <div className="w-full max-w-[400px]">
          <div className="mb-6 text-center">
            <h1 className="text-[22px] leading-8 font-semibold tracking-[-0.015em] text-fg">
              {title}
            </h1>
            {description && <p className="mt-1 text-[13px] text-fg-muted">{description}</p>}
          </div>

          <div className="rounded-card border border-border bg-surface p-6">{children}</div>

          {footer && <div className="mt-5 text-center text-[13px] text-fg-muted">{footer}</div>}
        </div>
      </main>

      <footer className="flex justify-center gap-5 px-5 pb-6 text-xs text-fg-subtle">
        <Link to="/privacy" className="hover:text-fg">
          {t('public.nav.privacy')}
        </Link>
        <Link to="/terms" className="hover:text-fg">
          {t('public.nav.terms')}
        </Link>
      </footer>
    </div>
  )
}
