import { MotionConfig, useMotionValueEvent, useScroll } from 'motion/react'
import { useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { ThemeToggle } from '../../app/theme/ThemeToggle.tsx'
import { useTheme } from '../../app/theme/useTheme.ts'
import { LAST_UPDATED_ISO, SITE_GITHUB_URL } from '../../app/seo/seoConfig.ts'
import { Button } from '../../components/ui/Button.tsx'
import { LanguageSwitch } from './LanguageSwitch.tsx'

/**
 * Shared chrome for public, indexable Editorial Studio pages (/, /faq, /privacy, /terms).
 * Clean semantic landmarks: header, main, footer.
 *
 * `overlay` (the cinematic landing page): the header floats over the full-bleed dark hero and stays
 * dark until the dark stage ends (the element with id `stage-end`), then turns to glass.
 */
export function PublicLayout({
  children,
  overlay = false,
}: {
  children: ReactNode
  overlay?: boolean
}) {
  const { t } = useTranslation()
  const { resolved } = useTheme()
  const { scrollY } = useScroll()
  const [overDark, setOverDark] = useState(overlay)
  useMotionValueEvent(scrollY, 'change', (y) => {
    if (!overlay) return
    // Dark until the page's dark stage ends (marked by #stage-end), less the header's own height.
    const end = document.getElementById('stage-end')
    const stageEnd = end ? end.getBoundingClientRect().top + y : window.innerHeight
    setOverDark(y < stageEnd - 64)
  })
  const darkHeader = overlay && overDark
  const logoSrc = `/brand/logo-horizontal-${resolved === 'dark' || darkHeader ? 'dark' : 'light'}.svg`
  const footerLogoSrc = `/brand/logo-horizontal-${resolved === 'dark' || overlay ? 'dark' : 'light'}.svg`

  return (
    <MotionConfig reducedMotion="user">
      <div className="flex min-h-dvh flex-col bg-canvas text-fg">
        <a
          href="#main"
          className="sr-only z-50 rounded-control bg-ink-btn px-3 py-2 text-ink-btn-fg focus:not-sr-only focus:fixed focus:start-3 focus:top-3"
        >
          {t('app.skipToContent')}
        </a>

        <header
          data-theme={darkHeader ? 'dark' : undefined}
          className={
            overlay
              ? `fixed inset-x-0 top-0 z-30 border-b transition-colors duration-500 ${
                  darkHeader
                    ? 'border-white/[0.06] bg-[#030308]/55 text-fg backdrop-blur-md'
                    : 'surface-glass border-border/80'
                }`
              : 'surface-glass sticky top-0 z-20 border-b border-border/80'
          }
        >
          <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5 md:px-8">
            <div className="flex items-center gap-7">
              <Link to="/" className="inline-flex shrink-0 items-center" aria-label={t('app.name')}>
                {/* Full wordmark from tablet up; the compact symbol keeps phone headers uncluttered. */}
                <img
                  src={logoSrc}
                  alt=""
                  className="hidden h-7 w-auto select-none sm:block"
                  width={154}
                  height={28}
                />
                <img
                  src={logoSrc.replace('logo-horizontal', 'symbol')}
                  alt=""
                  className="h-7 w-7 select-none sm:hidden"
                  width={28}
                  height={28}
                />
              </Link>
              <nav aria-label="Primary" className="hidden items-center gap-5 text-sm sm:flex">
                <Link to="/faq" className="text-fg-muted transition-colors hover:text-fg">
                  {t('public.nav.faq')}
                </Link>
                <Link to="/privacy" className="text-fg-muted transition-colors hover:text-fg">
                  {t('public.nav.privacy')}
                </Link>
                <Link to="/terms" className="text-fg-muted transition-colors hover:text-fg">
                  {t('public.nav.terms')}
                </Link>
              </nav>
            </div>

            <div className="flex items-center gap-2">
              <LanguageSwitch />
              <div className="hidden sm:block">
                <ThemeToggle />
              </div>
              <Button asChild variant="ghost" size="sm">
                <Link to="/sign-in">{t('public.nav.signIn')}</Link>
              </Button>
              <Button asChild variant="primary" size="sm">
                <Link to="/sign-up">{t('public.nav.getStarted')}</Link>
              </Button>
            </div>
          </div>
        </header>

        <main id="main" className="flex-1">
          {children}
        </main>

        <footer
          data-theme={overlay ? 'dark' : undefined}
          className={
            overlay
              ? 'border-t border-white/[0.06] bg-[#030308]'
              : 'border-t border-border bg-surface'
          }
        >
          <div className="mx-auto grid max-w-6xl gap-8 px-5 py-12 md:grid-cols-[1.5fr_1fr_1fr] md:px-8">
            <div className="flex flex-col gap-3">
              <img
                src={footerLogoSrc}
                alt={t('app.name')}
                className="h-6.5 w-auto self-start select-none"
                width={143}
                height={26}
              />
              <p className="max-w-sm text-sm leading-relaxed text-fg-muted">
                {t('public.footer.tagline')}
              </p>
              <p className="font-mono text-[11px] text-fg-muted">
                {t('public.footer.updated', { date: LAST_UPDATED_ISO })}
              </p>
            </div>

            <div className="flex flex-col gap-2 text-sm">
              <h2 className="font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
                {t('public.footer.product')}
              </h2>
              <Link to="/faq" className="text-fg-muted hover:text-fg">
                {t('public.nav.faq')}
              </Link>
              <Link to="/sign-in" className="text-fg-muted hover:text-fg">
                {t('public.nav.signIn')}
              </Link>
              <Link to="/sign-up" className="text-fg-muted hover:text-fg">
                {t('public.nav.getStarted')}
              </Link>
            </div>

            <div className="flex flex-col gap-2 text-sm">
              <h2 className="font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
                {t('public.footer.resources')}
              </h2>
              <Link to="/privacy" className="text-fg-muted hover:text-fg">
                {t('public.nav.privacy')}
              </Link>
              <Link to="/terms" className="text-fg-muted hover:text-fg">
                {t('public.nav.terms')}
              </Link>
              <a
                href={SITE_GITHUB_URL}
                target="_blank"
                rel="noopener noreferrer"
                className="text-fg-muted hover:text-fg"
              >
                {t('public.footer.github')}
              </a>
              <a href="/llms.txt" className="text-fg-muted hover:text-fg">
                {t('public.footer.llms')}
              </a>
              <a href="/sitemap.xml" className="text-fg-muted hover:text-fg">
                {t('public.footer.sitemap')}
              </a>
            </div>
          </div>
        </footer>
      </div>
    </MotionConfig>
  )
}
